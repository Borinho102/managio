(function() {
    'use strict';

    // Note: Upload buttons should be visible on invoice/proposal/estimate pages
    // This function is kept for backward compatibility but no longer hides buttons
    function applyCreatePageUploadButtonVisibility() {
        try {
            // Always remove the hide class to ensure buttons are visible
            // on invoice/proposal/estimate pages
            if (typeof jQuery !== 'undefined') {
                jQuery('body').removeClass('idicm-hide-item-image-upload');
            }
        } catch (e) {
            // no-op
        }
    }

    // Feature toggles injected by PHP (defaults to enabled if missing)
    var __features = (typeof window !== 'undefined' && window.Item_wise_image_upload_discount_coupon_manager_features)
        ? window.Item_wise_image_upload_discount_coupon_manager_features
        : {};
    var FEATURES = {
        coupon: __features.coupon !== false,
        discount: __features.discount !== false,
        images: __features.images !== false,
    };

    // Tracks last selected product item id from the preview selector.
    // Used on create forms where Perfex does not include newitems[x][itemid] by default.
    var lastPreviewItemId = 0;
    // Map Perfex-generated newitems[key] => product item id (tblitems.id)
    // Used to link the newly added row to the selected product item reliably (async row insertion).
    var pendingProductItemIdByKey = {};

    // Run on both document ready and window load
    function initializeModule() {
        // Inject image column into items table
        if (FEATURES.images) {
            injectImageColumn();
        }
        
        // Inject discount field into item lines
        if (FEATURES.discount) {
            injectDiscountField();
        }
        
        // Initialize image upload functionality
        if (FEATURES.images) {
            initItemImageUpload();
        }
        
        // Reload images for all existing items after a delay to ensure DOM is ready
        // Use multiple attempts to ensure images load even if DOM takes time to render
        setTimeout(function() {
            if (FEATURES.images) {
                reloadAllItemImages();
            }
        }, 500);
        
        // Second attempt after longer delay in case table loads via AJAX
        setTimeout(function() {
            if (FEATURES.images) {
                reloadAllItemImages();
            }
        }, 1500);
        
        // Third attempt after even longer delay
        setTimeout(function() {
            if (FEATURES.images) {
                reloadAllItemImages();
            }
        }, 3000);
        
    }
    
    // Cache to track loaded images and prevent duplicate requests
    var imageLoadCache = {};
    var IMAGE_CACHE_DURATION = 30000; // 30 seconds cache
    
    // Helper function to update upload button text - always shows "Upload Images"
    function updateUploadButtonText($wrapper) {
        if (!$wrapper || $wrapper.length === 0) {
            return;
        }
        
        var $button = $wrapper.find('.item-image-upload-btn');
        
        if ($button.length === 0) {
            return;
        }
        
        // Always show "Upload Images" regardless of image count
        var buttonText = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_upload') : 'Upload Images';
        $button.html('<i class="fa fa-upload"></i> ' + buttonText);
    }
    
    // Function to reload images for all existing items
    function reloadAllItemImages(forceReload) {
        var reloadedCount = 0;
        
        // Find all item rows (not the main template row)
        var $table = $('.invoice-items-table, .proposal-items-table, .estimate-items-table, .table-main-invoice-edit, .table-main-proposal-edit, .table-main-estimate-edit, table.items');
        if ($table.length === 0) {
            return;
        }
        
        $table.find('tbody tr').each(function() {
            var $row = $(this);
            
            // Don't skip main template row - allow upload button in template row too
            var isMainRow = $row.hasClass('main');
            var hasItemClass = $row.hasClass('item') || $row.hasClass('sortable');
            
            // Skip if not an item row and not main row - but be more lenient for proposals/estimates
            if (!isMainRow && !hasItemClass) {
                // Check if row has itemid input - if so, it's an item row
                var $itemIdInput = $row.find('input[name*="[itemid]"]');
                if ($itemIdInput.length === 0) {
                    // Also check for description/qty/rate fields (for main row or new items)
                    var hasDescriptionField = $row.find('textarea[name*="[description]"], input[name*="[description]"]').length > 0;
                    var hasQtyField = $row.find('input[name*="[qty]"], input[name*="quantity"]').length > 0;
                    var hasRateField = $row.find('input[name*="[rate]"]').length > 0;
                    if (!(hasDescriptionField && (hasQtyField || hasRateField))) {
                        return;
                    }
                }
            }
            
            // Try multiple methods to get item ID
            var itemId = 0;
            var $itemIdInput = $row.find('input[name*="[itemid]"], input[name*="itemid"], input[type="hidden"][name*="itemid"]');
            
            if ($itemIdInput.length > 0) {
                itemId = parseInt($itemIdInput.val()) || 0;
                var inputName = $itemIdInput.attr('name');
                var inputValue = $itemIdInput.val();
            }
            
            // If still 0, try to get from row data
            if (itemId === 0) {
                itemId = parseInt($row.data('item-id') || $row.attr('data-item-id') || 0);
            }
            
            // Try to get from file input data attribute
            if (itemId === 0) {
                var $fileInput = $row.find('.item-image-upload[data-item-id]');
                if ($fileInput.length > 0) {
                    itemId = parseInt($fileInput.attr('data-item-id')) || 0;
                }
            }

            // Try to get item ID from delete_item onclick (Perfex embeds item id there)
            // Example: delete_item(this,3); return false;
            if (itemId === 0) {
                var $del = $row.find('[onclick*="delete_item"]').first();
                if ($del.length > 0) {
                    var onclick = $del.attr('onclick') || '';
                    // Capture the first numeric argument after the first comma
                    var m = onclick.match(/delete_item\([^,]*,\s*'?(\d+)'?/);
                    if (m && m[1]) {
                        itemId = parseInt(m[1]) || 0;
                    }
                }
            }
            
            if (itemId > 0) {
                // First ensure the image column/wrapper exists
                // Ensure only one wrapper exists per row (avoid duplicates).
                var $wrappers = $row.find('.item-image-upload-wrapper');
                if ($wrappers.length > 1) {
                    $wrappers.slice(1).remove();
                }
                var $wrapper = $wrappers.first();
                if ($wrapper.length === 0) {
                    // Wrapper doesn't exist - need to inject it first
                    // Find description cell to add upload button
                    var $descCell = $row.find('td.description, td:has(textarea[name*="[description]"]), td:has(input[name*="[description]"])').first();
                    
                    // If description cell not found, try to find by position (usually second column)
                    if ($descCell.length === 0) {
                        var $cells = $row.find('td');
                        if ($cells.length > 1) {
                            $descCell = $cells.eq(1); // Second column is usually description
                        }
                    }
                    
                    if ($descCell.length > 0) {
                        // Get item name and index from the itemid input
                        var itemName = 'items';
                        var itemIndex = '0';
                        if ($itemIdInput.length > 0) {
                            try {
                                var inputName = $itemIdInput.attr('name');
                                var nameMatch = inputName.match(/(items|newitems)/);
                                var indexMatch = inputName.match(/\[(\d+)\]/);
                                if (nameMatch) itemName = nameMatch[0];
                                if (indexMatch) itemIndex = indexMatch[1];
                            } catch (e) {
                                // If regex fails, use defaults
                            }
                        }
                        
                        // Create upload wrapper
                        var uploadWrapper = '<div class="item-image-upload-wrapper" style="margin-top: 5px;">';
                        uploadWrapper += '<input type="file" name="' + itemName + '[' + itemIndex + '][item_images][]" class="item-image-upload" accept="image/*" multiple data-item-id="' + itemId + '" style="display: none;">';
                        uploadWrapper += '<div class="item-images-preview-container" style="margin-bottom: 5px;">';
                        uploadWrapper += '<div class="item-images-list"></div>';
                        uploadWrapper += '</div>';
                        var uploadText = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_upload') : 'Upload Images';
                        uploadWrapper += '<button type="button" class="btn btn-xs btn-default item-image-upload-btn" data-item-id="' + itemId + '" style="display: inline-block !important; visibility: visible !important;">';
                        uploadWrapper += '<i class="fa fa-upload"></i> ' + uploadText;
                        uploadWrapper += '</button>';
                        uploadWrapper += '</div>';
                        
                        // Append to description cell
                        $descCell.append(uploadWrapper);
                        // If multiple wrappers were added due to timing, keep the first.
                        var $newWrappers = $row.find('.item-image-upload-wrapper');
                        if ($newWrappers.length > 1) {
                            $newWrappers.slice(1).remove();
                        }
                        $wrapper = $newWrappers.first();
                        
                        // Update button text initially
                        updateUploadButtonText($wrapper);
                    }
                }
                
                // Now find or create the image container
                // There should be only 1 container per row; if multiple exist, keep the first.
                var $containers = $wrapper.find('.item-images-list');
                if ($containers.length > 1) {
                    $containers.slice(1).remove();
                }
                var $container = $containers.first();
                if ($container.length === 0) {
                    // Create the preview container structure if it doesn't exist
                    var $previewContainer = $wrapper.find('.item-images-preview-container');
                    if ($previewContainer.length === 0) {
                        $wrapper.find('.item-image-upload-btn').before('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                        $previewContainer = $wrapper.find('.item-images-preview-container');
                    }
                    $container = $previewContainer.find('.item-images-list').first();
                }
                
                if ($container.length > 0) {
                    var hasImages = $container.find('.item-image-item').length > 0;
                    // Check if images were recently uploaded - if so, skip reload to avoid clearing them
                    var lastUploadTime = $container.data('last-upload-time');
                    var shouldReload = true;
                    if (lastUploadTime && (Date.now() - lastUploadTime) < 5000) {
                        shouldReload = false; // Skip reload if upload happened in last 5 seconds
                    }
                    
                    // Check cache to avoid duplicate requests
                    if (shouldReload && !forceReload) {
                        var cacheType = 'item'; // Will be determined in loadItemImages
                        var $row = $container.closest('tr');
                        var $itemIdInput = $row.find('input[name*="[itemid]"]');
                        if ($itemIdInput.length > 0) {
                            var inputName = $itemIdInput.attr('name') || '';
                            if (inputName.indexOf('items[') === 0 && inputName.indexOf('newitems[') === -1) {
                                var currentPath = window.location.pathname || '';
                                if (currentPath.indexOf('/invoices/') !== -1 || currentPath.indexOf('/admin/invoices/') !== -1) {
                                    cacheType = 'invoice';
                                } else if (currentPath.indexOf('/proposals/') !== -1 || currentPath.indexOf('/admin/proposals/') !== -1) {
                                    cacheType = 'proposal';
                                } else if (currentPath.indexOf('/estimates/') !== -1 || currentPath.indexOf('/admin/estimates/') !== -1) {
                                    cacheType = 'estimate';
                                }
                            }
                        }
                        var cacheKey = itemId + '_' + cacheType + '_' + ($itemIdInput.attr('name') || '');
                        var cached = imageLoadCache[cacheKey];
                        if (cached && (Date.now() - cached.timestamp) < IMAGE_CACHE_DURATION) {
                            shouldReload = false; // Use cached data
                        }
                    }
                    
                    // Only reload if not recently uploaded and not cached
                    if (shouldReload) {
                        loadItemImages(itemId, $container, forceReload);
                        reloadedCount++;
                    } else {
                        // Update button text even if not reloading
                        updateUploadButtonText($wrapper);
                    }
                } else {
                    // Try to create it
                    if ($wrapper.length > 0) {
                        var $previewContainer = $wrapper.find('.item-images-preview-container');
                        if ($previewContainer.length === 0) {
                            $wrapper.find('.item-image-upload-btn').before('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                            $previewContainer = $wrapper.find('.item-images-preview-container');
                        }
                        $container = $previewContainer.find('.item-images-list').first();
                        if ($container.length > 0) {
                            // Check if images were recently uploaded
                            var lastUploadTime = $container.data('last-upload-time');
                            var shouldReload = true;
                            if (lastUploadTime && (Date.now() - lastUploadTime) < 5000) {
                                shouldReload = false; // Skip reload if upload happened in last 5 seconds
                            }
                            
                            // Check cache
                            if (shouldReload && !forceReload) {
                                var cacheKey = itemId + '_' + ($container.closest('tr').find('input[name*="[itemid]"]').attr('name') || '');
                                var cached = imageLoadCache[cacheKey];
                                if (cached && (Date.now() - cached.timestamp) < IMAGE_CACHE_DURATION) {
                                    shouldReload = false;
                                }
                            }
                            
                            if (shouldReload) {
                                loadItemImages(itemId, $container, forceReload);
                                reloadedCount++;
                            } else {
                                // Update button text even if not reloading
                                var $wrapperForBtn = $container.closest('.item-image-upload-wrapper');
                                updateUploadButtonText($wrapperForBtn);
                            }
                        }
                    }
                }
            }
        });
    }
    
    // Make initializeModule available globally for manual triggering
    window.itemLineImageInitialize = initializeModule;
    window.itemLineImageReload = reloadAllItemImages;
    
    $(document).ready(function() {
        applyCreatePageUploadButtonVisibility();

        // Wait a bit for the table to be fully rendered
        setTimeout(initializeModule, 500);
        
        // Only try once more after longer delay (reduced from multiple calls)
        setTimeout(initializeModule, 2000);
        
        // Handle dynamic item addition
        $(document).on('DOMNodeInserted', function(e) {
            if ($(e.target).hasClass('item') || $(e.target).find('.item').length > 0) {
                setTimeout(function() {
                    injectImageColumn();
                    initItemImageUpload();
                }, 100);
            }
        });
        
        // Watch for new items added via add_item_to_table
        // Perfex invoice add form often DOES NOT include hidden newitems[x][itemid] input.
        // We derive the item ID from arguments or #item_select, then inject a hidden itemid input,
        // update wrapper data attributes, and load already-uploaded images.
        var originalAddItemToTable = window.add_item_to_table;
        if (typeof originalAddItemToTable === 'function') {
            window.add_item_to_table = function() {
                var passedItemId = (arguments.length > 1) ? arguments[1] : null;
                var itemIdNum = parseInt(passedItemId) || 0;
                if (!itemIdNum) {
                    var selected = $('#item_select').val();
                    itemIdNum = parseInt(selected) || 0;
                }
                if (!itemIdNum && lastPreviewItemId) {
                    itemIdNum = lastPreviewItemId;
                }

                // Capture images from the main row before adding the new row
                var mainRowImages = [];
                var mainRowImageIds = [];
                var $mainRow = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                // Store a flag to indicate we need to clear the main row
                var hasMainRowImages = false;

                // Capture discount from main row (template row) before adding the new row
                // This is needed because Perfex creates the new row asynchronously.
                var mainRowDiscountData = { hasDiscount: false, type: 'percent', value: 0 };
                try {
                    if ($mainRow.length > 0) {
                        var $mainDiscountWrapper = $mainRow.find('.item-line-discount-wrapper').first();
                        if ($mainDiscountWrapper.length > 0) {
                            var t = ($mainDiscountWrapper.find('.item-line-discount-type-hidden').val() || 'percent');
                            var v = 0;
                            if (t === 'fixed') {
                                v = parseFloat($mainDiscountWrapper.find('.item-line-discount-fixed').val()) || 0;
                            } else {
                                t = 'percent';
                                v = parseFloat($mainDiscountWrapper.find('.item-line-discount-percent').val()) || 0;
                            }
                            if (v > 0) {
                                mainRowDiscountData = { hasDiscount: true, type: t, value: v };
                            }
                        }
                    }
                } catch (e) {
                    // no-op
                }

                // Store pending discount globally; will be applied in `item-added-to-table` handler.
                // This is more reliable than using lastAddedItemKey timing.
                if (mainRowDiscountData && mainRowDiscountData.hasDiscount) {
                    window._idicm_pendingMainRowDiscount = mainRowDiscountData;
                } else {
                    window._idicm_pendingMainRowDiscount = null;
                }
                
                if ($mainRow.length > 0) {
                    var $mainImageList = $mainRow.find('.item-images-list');
                    if ($mainImageList.length > 0) {
                        // Get all image items from main row
                        $mainImageList.find('.item-image-item').each(function() {
                            var $imgItem = $(this);
                            var imageId = $imgItem.data('image-id') || $imgItem.attr('data-image-id');
                            var imageUrl = $imgItem.find('img').attr('src');
                            var fileName = $imgItem.find('img').attr('alt') || '';
                            if (imageId) {
                                mainRowImages.push({
                                    id: imageId,
                                    url: imageUrl,
                                    fileName: fileName,
                                    html: $imgItem.clone()
                                });
                                mainRowImageIds.push(String(imageId));
                                hasMainRowImages = true;
                            }
                        });
                    }
                    // Also check for hidden image IDs field (in case images were loaded but not yet displayed)
                    var $mainImageIdsInput = $mainRow.find('input[name*="[item_image_ids]"]');
                    if ($mainImageIdsInput.length > 0) {
                        var existingIds = $mainImageIdsInput.val();
                        if (existingIds && existingIds.trim()) {
                            var idsFromField = existingIds.trim().split(',').map(function(id) {
                                return id.trim();
                            }).filter(function(id) {
                                return id.length > 0;
                            });
                            // Merge with IDs from displayed images
                            idsFromField.forEach(function(id) {
                                if (mainRowImageIds.indexOf(id) === -1) {
                                    mainRowImageIds.push(id);
                                }
                            });
                            if (idsFromField.length > 0) {
                                hasMainRowImages = true;
                            }
                        }
                    }
                }

                var result = originalAddItemToTable.apply(this, arguments);

                // Remember the product item id for the newitems[key] that Perfex just allocated.
                // Perfex sets `lastAddedItemKey` immediately in core add_item_to_table() (before async row HTML append).
                if (itemIdNum > 0 && typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                    pendingProductItemIdByKey[String(window.lastAddedItemKey)] = itemIdNum;
                }

                // Store images data for the new row (will be used in item-added-to-table event)
                if (typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                    window._pendingMainRowImages = window._pendingMainRowImages || {};
                    window._pendingMainRowImages[String(window.lastAddedItemKey)] = {
                        images: mainRowImages,
                        imageIds: mainRowImageIds.join(','), // Convert array to comma-separated string for storage
                        clearMainRow: hasMainRowImages // Flag to indicate we need to clear main row
                    };

                    // Store discount data for the new row
                    if (mainRowDiscountData && mainRowDiscountData.hasDiscount) {
                        window._pendingMainRowDiscounts = window._pendingMainRowDiscounts || {};
                        window._pendingMainRowDiscounts[String(window.lastAddedItemKey)] = mainRowDiscountData;
                    }
                }

                // Re-inject (the row HTML is appended asynchronously by Perfex after taxes template loads)
                setTimeout(function() {
                    injectImageColumn();
                    injectDiscountField();
                    initItemImageUpload();

                    // Try to copy discount from main row to the newly added row
                    if (typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                        var dKey = String(window.lastAddedItemKey);
                        var discountData = (window._pendingMainRowDiscounts && window._pendingMainRowDiscounts[dKey]) ? window._pendingMainRowDiscounts[dKey] : null;
                        if (discountData && discountData.hasDiscount) {
                            var $orderInputForDiscount = $('input.order[name="newitems[' + dKey + '][order]"]').first();
                            if ($orderInputForDiscount.length > 0) {
                                var $newRowForDiscount = $orderInputForDiscount.closest('tr');
                                if ($newRowForDiscount.length > 0) {
                                    var $newDiscountWrapper = $newRowForDiscount.find('.item-line-discount-wrapper').first();
                                    if ($newDiscountWrapper.length === 0) {
                                        // Ensure the field exists then try again
                                        injectDiscountField();
                                        $newDiscountWrapper = $newRowForDiscount.find('.item-line-discount-wrapper').first();
                                    }

                                    if ($newDiscountWrapper.length > 0) {
                                        var $percentInput = $newDiscountWrapper.find('.item-line-discount-percent');
                                        var $fixedInput = $newDiscountWrapper.find('.item-line-discount-fixed');
                                        var $typeHidden = $newDiscountWrapper.find('.item-line-discount-type-hidden');
                                        var $selected = $newDiscountWrapper.find('.item-line-discount-type-selected');
                                        var $percentLink = $newDiscountWrapper.find('.item-line-discount-type-percent');
                                        var $fixedLink = $newDiscountWrapper.find('.item-line-discount-type-fixed');

                                        if (discountData.type === 'fixed') {
                                            $typeHidden.val('fixed');
                                            $percentInput.addClass('hide').val('0');
                                            $fixedInput.removeClass('hide').val(String(discountData.value));
                                            $selected.text('Fixed');
                                            $percentLink.removeClass('selected');
                                            $fixedLink.addClass('selected');
                                        } else {
                                            $typeHidden.val('percent');
                                            $fixedInput.addClass('hide').val('0');
                                            $percentInput.removeClass('hide').val(String(discountData.value));
                                            $selected.text('%');
                                            $fixedLink.removeClass('selected');
                                            $percentLink.addClass('selected');
                                        }

                                        // Clear discount fields from main row after successful copy
                                        var $mainRowToClearDiscount = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                                        if ($mainRowToClearDiscount.length > 0) {
                                            var $mainDiscountWrapperToClear = $mainRowToClearDiscount.find('.item-line-discount-wrapper').first();
                                            if ($mainDiscountWrapperToClear.length > 0) {
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-hidden').val('percent');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-fixed').addClass('hide').val('0');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-percent').removeClass('hide').val('0');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-selected').text('%');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type').removeClass('selected');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-percent').addClass('selected');
                                            }
                                        }

                                        delete window._pendingMainRowDiscounts[dKey];

                                        if (typeof calculate_total === 'function') {
                                            calculate_total();
                                        }
                                    }
                                }
                            }
                        }
                    }
                    
                    // Try to copy images from main row to the newly added row
                    if (typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                        var key = String(window.lastAddedItemKey);
                        var mainRowImageData = (window._pendingMainRowImages && window._pendingMainRowImages[key]) ? window._pendingMainRowImages[key] : null;
                        
                        if (mainRowImageData && mainRowImageData.images && mainRowImageData.images.length > 0) {
                            // Find the newly added row
                            var $orderInput = $('input.order[name="newitems[' + key + '][order]"]').first();
                            if ($orderInput.length > 0) {
                                var $newRow = $orderInput.closest('tr');
                                if ($newRow.length > 0) {
                                    var $wrap = $newRow.find('.item-image-upload-wrapper').first();
                                    if ($wrap.length > 0) {
                                        var $list = $wrap.find('.item-images-list').first();
                                        if ($list.length > 0) {
                                            // Copy images
                                            $list.empty();
                                            mainRowImageData.images.forEach(function(imgData) {
                                                if (imgData.html) {
                                                    $list.append(imgData.html.clone());
                                                }
                                            });
                                            
                                            // Update image IDs field
                                            var $fileInput = $wrap.find('.item-image-upload').first();
                                            if ($fileInput.length > 0 && mainRowImageData.imageIds) {
                                                var imageIdsArray = mainRowImageData.imageIds.split(',').map(function(id) {
                                                    return id.trim();
                                                }).filter(function(id) {
                                                    return id.length > 0;
                                                });
                                                try {
                                                    updateItemImageIdsField($fileInput, imageIdsArray);
                                                } catch (e) {
                                                    // Retry after a bit more delay
                                                    setTimeout(function() {
                                                        try {
                                                            updateItemImageIdsField($fileInput, imageIdsArray);
                                                        } catch (e2) {
                                                            // Ignore if still fails
                                                        }
                                                    }, 200);
                                                }
                                            }
                                            
                                            // Update button text
                                            updateUploadButtonText($wrap);
                                            
                                            // Clear images from main row after successful copy
                                            if (mainRowImageData.clearMainRow) {
                                                var $mainRowToClear = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                                                if ($mainRowToClear.length > 0) {
                                                    var $mainList = $mainRowToClear.find('.item-images-list');
                                                    if ($mainList.length > 0) {
                                                        $mainList.empty();
                                                    }
                                                    // Clear hidden image IDs field
                                                    var $mainImageIdsInput = $mainRowToClear.find('input[name*="[item_image_ids]"]');
                                                    if ($mainImageIdsInput.length > 0) {
                                                        $mainImageIdsInput.val('');
                                                    }
                                                    // Update button text in main row
                                                    var $mainWrap = $mainRowToClear.find('.item-image-upload-wrapper');
                                                    if ($mainWrap.length > 0) {
                                                        updateUploadButtonText($mainWrap);
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                    
                    reloadAllItemImages();
                }, 400);
                
                // Also try again after longer delay in case row takes more time to render
                setTimeout(function() {
                    if (typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                        var key = String(window.lastAddedItemKey);
                        var mainRowImageData = (window._pendingMainRowImages && window._pendingMainRowImages[key]) ? window._pendingMainRowImages[key] : null;
                        
                        if (mainRowImageData && mainRowImageData.images && mainRowImageData.images.length > 0) {

                    // Retry discount transfer as well (if the row took longer to render)
                    if (typeof window.lastAddedItemKey !== 'undefined' && window.lastAddedItemKey) {
                        var dKey = String(window.lastAddedItemKey);
                        var discountData = (window._pendingMainRowDiscounts && window._pendingMainRowDiscounts[dKey]) ? window._pendingMainRowDiscounts[dKey] : null;
                        if (discountData && discountData.hasDiscount) {
                            var $orderInputForDiscount = $('input.order[name="newitems[' + dKey + '][order]"]').first();
                            if ($orderInputForDiscount.length > 0) {
                                var $newRowForDiscount = $orderInputForDiscount.closest('tr');
                                if ($newRowForDiscount.length > 0) {
                                    var $newDiscountWrapper = $newRowForDiscount.find('.item-line-discount-wrapper').first();
                                    if ($newDiscountWrapper.length > 0) {
                                        var $percentInput = $newDiscountWrapper.find('.item-line-discount-percent');
                                        var $fixedInput = $newDiscountWrapper.find('.item-line-discount-fixed');
                                        var $typeHidden = $newDiscountWrapper.find('.item-line-discount-type-hidden');
                                        var $selected = $newDiscountWrapper.find('.item-line-discount-type-selected');
                                        var $percentLink = $newDiscountWrapper.find('.item-line-discount-type-percent');
                                        var $fixedLink = $newDiscountWrapper.find('.item-line-discount-type-fixed');

                                        if (discountData.type === 'fixed') {
                                            $typeHidden.val('fixed');
                                            $percentInput.addClass('hide').val('0');
                                            $fixedInput.removeClass('hide').val(String(discountData.value));
                                            $selected.text('Fixed');
                                            $percentLink.removeClass('selected');
                                            $fixedLink.addClass('selected');
                                        } else {
                                            $typeHidden.val('percent');
                                            $fixedInput.addClass('hide').val('0');
                                            $percentInput.removeClass('hide').val(String(discountData.value));
                                            $selected.text('%');
                                            $fixedLink.removeClass('selected');
                                            $percentLink.addClass('selected');
                                        }

                                        // Clear discount fields from main row after successful copy
                                        var $mainRowToClearDiscount = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                                        if ($mainRowToClearDiscount.length > 0) {
                                            var $mainDiscountWrapperToClear = $mainRowToClearDiscount.find('.item-line-discount-wrapper').first();
                                            if ($mainDiscountWrapperToClear.length > 0) {
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-hidden').val('percent');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-fixed').addClass('hide').val('0');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-percent').removeClass('hide').val('0');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-selected').text('%');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type').removeClass('selected');
                                                $mainDiscountWrapperToClear.find('.item-line-discount-type-percent').addClass('selected');
                                            }
                                        }

                                        delete window._pendingMainRowDiscounts[dKey];

                                        if (typeof calculate_total === 'function') {
                                            calculate_total();
                                        }
                                    }
                                }
                            }
                        }
                    }
                            var $orderInput = $('input.order[name="newitems[' + key + '][order]"]').first();
                            if ($orderInput.length > 0) {
                                var $newRow = $orderInput.closest('tr');
                                if ($newRow.length > 0) {
                                    var $wrap = $newRow.find('.item-image-upload-wrapper').first();
                                    if ($wrap.length > 0) {
                                        var $list = $wrap.find('.item-images-list').first();
                                        // Only copy if list is empty (images weren't copied yet)
                                        if ($list.length > 0 && $list.find('.item-image-item').length === 0) {
                                            mainRowImageData.images.forEach(function(imgData) {
                                                if (imgData.html) {
                                                    // Clone the HTML element with all data attributes
                                                    var $cloned = $(imgData.html).clone(true, true);
                                                    // Ensure data attributes are preserved
                                                    if (imgData.id) {
                                                        $cloned.attr('data-image-id', imgData.id);
                                                        $cloned.data('image-id', imgData.id);
                                                    }
                                                    $list.append($cloned);
                                                }
                                            });
                                            
                                            var $fileInput = $wrap.find('.item-image-upload').first();
                                            if ($fileInput.length > 0 && mainRowImageData.imageIds) {
                                                var imageIdsArray = mainRowImageData.imageIds.split(',').map(function(id) {
                                                    return id.trim();
                                                }).filter(function(id) {
                                                    return id.length > 0;
                                                });
                                                try {
                                                    updateItemImageIdsField($fileInput, imageIdsArray);
                                                } catch (e) {
                                                    // Ignore
                                                }
                                            }
                                            
                                            updateUploadButtonText($wrap);
                                            
                                            // Clear images from main row after successful copy
                                            if (mainRowImageData.clearMainRow) {
                                                var $mainRowToClear = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                                                if ($mainRowToClear.length > 0) {
                                                    var $mainList = $mainRowToClear.find('.item-images-list');
                                                    if ($mainList.length > 0) {
                                                        $mainList.empty();
                                                    }
                                                    // Clear hidden image IDs field
                                                    var $mainImageIdsInput = $mainRowToClear.find('input[name*="[item_image_ids]"]');
                                                    if ($mainImageIdsInput.length > 0) {
                                                        $mainImageIdsInput.val('');
                                                    }
                                                    // Update button text in main row
                                                    var $mainWrap = $mainRowToClear.find('.item-image-upload-wrapper');
                                                    if ($mainWrap.length > 0) {
                                                        updateUploadButtonText($mainWrap);
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }, 800);

                return result;
            };
        }

        // When a row is actually appended, link it to the selected product item id.
        // This is more reliable than timing-based "last row" selection.
        $(document).on('item-added-to-table', function(event) {
            try {
                var rowHtml = event && event.row ? String(event.row) : '';
                var m = rowHtml.match(/newitems\[(\d+)\]\[order\]/);
                if (!m || !m[1]) {
                    return;
                }
                var key = String(m[1]);
                var productItemId = pendingProductItemIdByKey[key] ? parseInt(pendingProductItemIdByKey[key]) : 0;
                
                // Find the real row in DOM (even if productItemId is 0, we still want to copy images)
                var $orderInput = $('input.order[name="newitems[' + key + '][order]"]').first();
                if ($orderInput.length === 0) {
                    return;
                }
                var $row = $orderInput.closest('tr');
                if ($row.length === 0) {
                    return;
                }

                // Apply pending main-row discount to this newly added row (if any)
                // Ensure discount widgets exist before setting values.
                try {
                    if (FEATURES && FEATURES.discount) {
                        injectDiscountField();
                    }

                    var discountData = null;
                    if (window._idicm_pendingMainRowDiscount && window._idicm_pendingMainRowDiscount.hasDiscount) {
                        discountData = window._idicm_pendingMainRowDiscount;
                    } else if (window._pendingMainRowDiscounts && window._pendingMainRowDiscounts[key] && window._pendingMainRowDiscounts[key].hasDiscount) {
                        // Backward compatibility with earlier keyed storage
                        discountData = window._pendingMainRowDiscounts[key];
                    }

                    if (discountData && discountData.hasDiscount) {
                        var $newDiscountWrapper = $row.find('.item-line-discount-wrapper').first();
                        if ($newDiscountWrapper.length > 0) {
                            var $percentInput = $newDiscountWrapper.find('.item-line-discount-percent');
                            var $fixedInput = $newDiscountWrapper.find('.item-line-discount-fixed');
                            var $typeHidden = $newDiscountWrapper.find('.item-line-discount-type-hidden');
                            var $selected = $newDiscountWrapper.find('.item-line-discount-type-selected');
                            var $percentLink = $newDiscountWrapper.find('.item-line-discount-type-percent');
                            var $fixedLink = $newDiscountWrapper.find('.item-line-discount-type-fixed');

                            if (discountData.type === 'fixed') {
                                $typeHidden.val('fixed');
                                $percentInput.addClass('hide').val('0');
                                $fixedInput.removeClass('hide').val(String(discountData.value));
                                $selected.text('Fixed');
                                $percentLink.removeClass('selected');
                                $fixedLink.addClass('selected');
                            } else {
                                $typeHidden.val('percent');
                                $fixedInput.addClass('hide').val('0');
                                $percentInput.removeClass('hide').val(String(discountData.value));
                                $selected.text('%');
                                $fixedLink.removeClass('selected');
                                $percentLink.addClass('selected');
                            }

                            // Reset main/template row discount after successful transfer
                            var $mainRowToClearDiscount = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                            if ($mainRowToClearDiscount.length > 0) {
                                var $mainDiscountWrapperToClear = $mainRowToClearDiscount.find('.item-line-discount-wrapper').first();
                                if ($mainDiscountWrapperToClear.length > 0) {
                                    $mainDiscountWrapperToClear.find('.item-line-discount-type-hidden').val('percent');
                                    $mainDiscountWrapperToClear.find('.item-line-discount-fixed').addClass('hide').val('0');
                                    $mainDiscountWrapperToClear.find('.item-line-discount-percent').removeClass('hide').val('0');
                                    $mainDiscountWrapperToClear.find('.item-line-discount-type-selected').text('%');
                                    $mainDiscountWrapperToClear.find('.item-line-discount-type').removeClass('selected');
                                    $mainDiscountWrapperToClear.find('.item-line-discount-type-percent').addClass('selected');
                                }
                            }

                            // Clear pending storage
                            window._idicm_pendingMainRowDiscount = null;
                            if (window._pendingMainRowDiscounts && window._pendingMainRowDiscounts[key]) {
                                delete window._pendingMainRowDiscounts[key];
                            }

                            if (typeof calculate_total === 'function') {
                                calculate_total();
                            }
                        }
                    }
                } catch (e) {
                    // no-op
                }

                // Inject hidden product itemid for this newitems row
                // For manually added items (productItemId = 0), we still create the input with value 0
                // so that updateItemImageIdsField can work
                var hiddenName = 'newitems[' + key + '][itemid]';
                if ($row.find('input[name="' + hiddenName.replace(/"/g, '\\"') + '"]').length === 0) {
                    $row.find('td.dragger').append('<input type="hidden" name="' + hiddenName + '" value="' + (productItemId || 0) + '">');
                }

                // Fix delete button onclick if it contains undefined/0 (use product id for create form)
                if (productItemId > 0) {
                    var $del = $row.find('[onclick*="delete_item"]').first();
                    if ($del.length > 0) {
                        var oc = $del.attr('onclick') || '';
                        if (oc.indexOf('undefined') !== -1 || oc.match(/delete_item\([^,]*,\s*'?(0|undefined)'?\)/)) {
                            $del.attr('onclick', 'delete_item(this,' + productItemId + '); return false;');
                        }
                    }
                }

                // Update wrapper data attributes and load images for this row
                var $wrap = $row.find('.item-image-upload-wrapper').first();
                
                // If wrapper doesn't exist yet, inject it first (should happen via injectImageColumn, but ensure it exists)
                if ($wrap.length === 0) {
                    // Trigger injection to create the wrapper
                    injectImageColumn();
                    $wrap = $row.find('.item-image-upload-wrapper').first();
                }
                
                if ($wrap.length > 0) {
                    if (productItemId > 0) {
                        $wrap.find('.item-image-upload').attr('data-item-id', productItemId);
                        $wrap.find('.item-image-upload-btn').attr('data-item-id', productItemId);
                    }
                    var $list = $wrap.find('.item-images-list').first();
                    
                    // Ensure list exists
                    if ($list.length === 0) {
                        var $previewContainer = $wrap.find('.item-images-preview-container');
                        if ($previewContainer.length === 0) {
                            $wrap.find('.item-image-upload').before('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                        }
                        $list = $wrap.find('.item-images-list').first();
                    }
                    
                    // Check if there are images from the main row to copy (this works even if productItemId is 0)
                    var mainRowImageData = (window._pendingMainRowImages && window._pendingMainRowImages[key]) ? window._pendingMainRowImages[key] : null;
                    
                    if (mainRowImageData && mainRowImageData.images && mainRowImageData.images.length > 0) {
                        // Copy images from main row to new row
                        if ($list.length > 0) {
                            $list.empty(); // Clear any existing images
                            mainRowImageData.images.forEach(function(imgData) {
                                if (imgData.html) {
                                    // Clone the HTML element with all data attributes and events
                                    // imgData.html is already a jQuery object from the original clone
                                    var $cloned = $(imgData.html).clone(true, true);
                                    // Ensure data attributes are preserved
                                    if (imgData.id) {
                                        $cloned.attr('data-image-id', imgData.id);
                                        $cloned.data('image-id', imgData.id);
                                    }
                                    $list.append($cloned);
                                }
                            });
                            
                            // Update the image IDs field for the new row (wait a bit for itemid input to be injected if needed)
                            setTimeout(function() {
                                var $fileInput = $wrap.find('.item-image-upload').first();
                                if ($fileInput.length > 0 && mainRowImageData.imageIds) {
                                    // Convert comma-separated string to array
                                    var imageIdsArray = mainRowImageData.imageIds.split(',').map(function(id) {
                                        return id.trim();
                                    }).filter(function(id) {
                                        return id.length > 0;
                                    });
                                    // Try to update the field, but don't fail if itemid input doesn't exist yet
                                    try {
                                        updateItemImageIdsField($fileInput, imageIdsArray);
                                    } catch (e) {
                                        // If it fails, try again after a longer delay
                                        setTimeout(function() {
                                            try {
                                                updateItemImageIdsField($fileInput, imageIdsArray);
                                            } catch (e2) {
                                                // Ignore if still fails
                                            }
                                        }, 200);
                                    }
                                }
                            }, 100);
                            
                            // Update button text
                            updateUploadButtonText($wrap);
                            
                            // Clear images from main row after successful copy
                            if (mainRowImageData.clearMainRow) {
                                var $mainRowToClear = $('tr.main, tr:has(button[onclick*="add_item_to_table"])').first();
                                if ($mainRowToClear.length > 0) {
                                    var $mainList = $mainRowToClear.find('.item-images-list');
                                    if ($mainList.length > 0) {
                                        $mainList.empty();
                                    }
                                    // Clear hidden image IDs field
                                    var $mainImageIdsInput = $mainRowToClear.find('input[name*="[item_image_ids]"]');
                                    if ($mainImageIdsInput.length > 0) {
                                        $mainImageIdsInput.val('');
                                    }
                                    // Update button text in main row
                                    var $mainWrap = $mainRowToClear.find('.item-image-upload-wrapper');
                                    if ($mainWrap.length > 0) {
                                        updateUploadButtonText($mainWrap);
                                    }
                                }
                            }
                        }
                        
                        // Cleanup
                        delete window._pendingMainRowImages[key];
                    } else if ($list.length > 0 && productItemId > 0) {
                        // No images from main row, load existing images for this product item
                        loadItemImages(productItemId, $list);
                    }
                }

                // Cleanup mapping and preview id to avoid mis-assignments later
                delete pendingProductItemIdByKey[key];
                lastPreviewItemId = 0;
            } catch (e) {
                // ignore
            }
        });
        
        // Also watch for table changes using MutationObserver (more reliable)
        if (typeof MutationObserver !== 'undefined') {
            var observer = new MutationObserver(function(mutations) {
                var shouldInject = false;
                mutations.forEach(function(mutation) {
                    if (mutation.addedNodes.length > 0) {
                        for (var i = 0; i < mutation.addedNodes.length; i++) {
                            var node = mutation.addedNodes[i];
                            if (node.nodeType === 1) { // Element node
                                if ($(node).hasClass('item') || 
                                    $(node).find('.item').length > 0 ||
                                    $(node).hasClass('invoice-items-table') ||
                                    $(node).hasClass('table-main-invoice-edit')) {
                                    shouldInject = true;
                                    break;
                                }
                            }
                        }
                    }
                });
                if (shouldInject) {
                    setTimeout(function() {
                        injectImageColumn();
                        injectDiscountField();
                        initItemImageUpload();
                    }, 100);
                }
            });
            
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        }
    });
    
    // Also run on window load in case content loads via AJAX
    $(window).on('load', function() {
        setTimeout(initializeModule, 500);
    });
    
    // Listen for Perfex-specific events that might indicate table is ready
    $(document).on('app-items-table-rendered', function() {
        setTimeout(initializeModule, 100);
    });
    
    // Also listen for any table-related events
    $(document).on('table-rendered items-loaded', function() {
        setTimeout(initializeModule, 100);
    });
    
    // Force reload images when page becomes visible (handles tab switching)
    // Only reload if page was hidden for more than 30 seconds
    var hiddenTime = null;
    $(document).on('visibilitychange', function() {
        if (document.hidden) {
            hiddenTime = Date.now();
        } else if (hiddenTime && (Date.now() - hiddenTime) > 30000) {
            // Only reload if hidden for more than 30 seconds
            setTimeout(function() {
                reloadAllItemImages(true); // Force reload
            }, 500);
        }
    });
    
    // Also listen for any AJAX complete events (Perfex uses AJAX for some operations)
    // Throttle to avoid too many calls
    var ajaxReloadThrottle = null;
    $(document).ajaxComplete(function() {
        clearTimeout(ajaxReloadThrottle);
        ajaxReloadThrottle = setTimeout(function() {
            injectImageColumn();
            injectDiscountField();
            // Only reload if images might have changed (not on every AJAX call)
            // Skip automatic reload on AJAX - only reload when explicitly needed
            // reloadAllItemImages();
        }, 1000); // Throttle to 1 second
    });
    
    // Disable empty file inputs before form submission (like Perfex does)
    $(document).on('submit', 'form._transaction_form, form#invoice-form, form#proposal-form, form#estimate-form', function() {
        $(this).find('input[type="file"].item-image-upload').each(function() {
            if ($(this).val() === '') {
                $(this).prop('disabled', true);
            }
        });
    });

    function injectImageColumn() {
        try {
            // Try multiple selectors to find the items table
            var $table = $('.invoice-items-table, .proposal-items-table, .estimate-items-table, .table-main-invoice-edit, .table-main-proposal-edit, .table-main-estimate-edit, table.items, table.estimate-items-table, table.has-calculations');
            
            // If still not found, try to find any table with itemid inputs
            if ($table.length === 0) {
                $table = $('table:has(input[name*="[itemid]"])');
            }
            
            if ($table.length === 0) {
                return;
            }
            
            // Remove any existing image column headers and cells (cleanup)
            $table.find('th.item-image-header').remove();
            $table.find('td.item-image-cell').remove();
        } catch (e) {
            return;
        }
        
        try {
            // Add upload button to all item rows (including the main/template row)
            $table.find('tbody tr').each(function() {
                try {
                    var $row = $(this);
                    
                    // Don't skip the main row - allow upload button in template row too
                    
                    // If upload wrapper already exists, ensure itemId is correct and load images if needed
                    // Keep only one wrapper per row.
                    var $existingWrappers = $row.find('.item-image-upload-wrapper');
                    if ($existingWrappers.length > 1) {
                        $existingWrappers.slice(1).remove();
                    }
                    var $existingWrapper = $existingWrappers.first();
                    if ($existingWrapper.length > 0) {
                        // Try to resolve item ID again (it might have been 0 when wrapper was created)
                        var existingItemId = '0';
                        var $existingItemIdInput = $row.find('input[name*="[itemid]"], input[name*="itemid"], input[type="hidden"][name*="itemid"]');
                        if ($existingItemIdInput.length > 0) {
                            existingItemId = $existingItemIdInput.val() || '0';
                        }
                        if (existingItemId === '0' || existingItemId === '') {
                            existingItemId = $row.data('item-id') || $row.attr('data-item-id') || '0';
                        }
                        if (existingItemId === '0' || existingItemId === '') {
                            var rowClass = $row.attr('class') || '';
                            var matchExisting = rowClass.match(/item-(\d+)/);
                            if (matchExisting) {
                                existingItemId = matchExisting[1];
                            }
                        }
                        if (existingItemId === '0' || existingItemId === '') {
                            var $delExisting = $row.find('[onclick*="delete_item"]').first();
                            if ($delExisting.length > 0) {
                                var onclickExisting = $delExisting.attr('onclick') || '';
                                var mExisting = onclickExisting.match(/delete_item\([^,]*,\s*'?(\d+)'?/);
                                if (mExisting && mExisting[1]) {
                                    existingItemId = mExisting[1];
                                }
                            }
                        }

                        var existingItemIdNum = parseInt(existingItemId) || 0;
                        // Update data-item-id on file input and button so uploads/loads target correct item
                        if (existingItemIdNum > 0) {
                            $existingWrapper.find('.item-image-upload').attr('data-item-id', existingItemIdNum);
                            $existingWrapper.find('.item-image-upload-btn').attr('data-item-id', existingItemIdNum);
                        }

                        // Load images if container exists and is empty
                        var $existingLists = $existingWrapper.find('.item-images-list');
                        if ($existingLists.length > 1) {
                            $existingLists.slice(1).remove();
                        }
                        var $existingList = $existingLists.first();
                        if ($existingList.length > 0 && $existingList.find('.item-image-item').length === 0 && existingItemIdNum > 0) {
                            setTimeout(function() {
                                loadItemImages(existingItemIdNum, $existingList);
                                // Update button text after images load
                                updateUploadButtonText($existingWrapper);
                            }, 100);
                        } else {
                            // Update button text based on current images
                            updateUploadButtonText($existingWrapper);
                        }

                        return; // Wrapper exists, nothing else to inject
                    }
                    
                    // Check if this is an item row (including main/template row)
                    var isMainRow = $row.hasClass('main');
                    var $itemIdInput = $row.find('input[name*="[itemid]"], input[name*="itemid"], input[type="hidden"][name*="itemid"]');
                    var hasItemId = $itemIdInput.length > 0;
                    var hasItemClass = $row.hasClass('item') || $row.hasClass('sortable');
                    var hasDeleteButton = $row.find('a.btn-danger, button[onclick*="delete_item"]').length > 0;
                    var hasDescriptionField = $row.find('textarea[name*="[description]"], input[name*="[description]"]').length > 0;
                    var hasQtyField = $row.find('input[name*="[qty]"], input[name*="quantity"]').length > 0;
                    var hasRateField = $row.find('input[name*="[rate]"]').length > 0;
                    var hasAddButton = $row.find('button[onclick*="add_item_to_table"]').length > 0;
                    
                    // Process if it's the main row OR an existing item (has itemid OR has item class OR has delete button OR has item fields)
                    var isItemRow = isMainRow || hasItemId || hasItemClass || hasDeleteButton || hasAddButton || (hasDescriptionField && (hasQtyField || hasRateField));
                    
                    if (!isItemRow) {
                        return;
                    }
                    
                    // Get item ID - try multiple methods
                    var itemId = '0';
                    if (hasItemId) {
                        itemId = $itemIdInput.val() || '0';
                    }
                    
                    // Try to get item ID from data attribute on the row
                    if (itemId === '0' || itemId === '') {
                        itemId = $row.data('item-id') || $row.attr('data-item-id') || '0';
                    }
                    
                    // Try to get from row class (e.g., "item-123")
                    if (itemId === '0' || itemId === '') {
                        var rowClass = $row.attr('class') || '';
                        var match = rowClass.match(/item-(\d+)/);
                        if (match) {
                            itemId = match[1];
                        }
                    }

                    // Try to get item ID from delete_item onclick (Perfex embeds item id there)
                    if (itemId === '0' || itemId === '') {
                        var $del = $row.find('[onclick*="delete_item"]').first();
                        if ($del.length > 0) {
                            var onclick = $del.attr('onclick') || '';
                            var m = onclick.match(/delete_item\([^,]*,\s*'?(\d+)'?/);
                            if (m && m[1]) {
                                itemId = m[1];
                            }
                        }
                    }
                    
                    // Get item name and index
                    var itemName = 'newitems'; // Default to newitems for main row
                    var itemIndex = '0';
                    
                    if (hasItemId) {
                        try {
                            var inputName = $itemIdInput.attr('name');
                            var nameMatch = inputName.match(/(items|newitems)/);
                            var indexMatch = inputName.match(/\[(\d+)\]/);
                            if (nameMatch) itemName = nameMatch[0];
                            if (indexMatch) itemIndex = indexMatch[1];
                        } catch (e) {
                            // If regex fails, use defaults
                        }
                    } else {
                        // Try to get from row structure - look for inputs with name pattern
                        var $firstInput = $row.find('input[name*="["], textarea[name*="["]').first();
                        if ($firstInput.length > 0) {
                            try {
                                var inputName = $firstInput.attr('name');
                                var nameMatch = inputName.match(/(items|newitems)/);
                                var indexMatch = inputName.match(/\[(\d+)\]/);
                                if (nameMatch) itemName = nameMatch[0];
                                if (indexMatch) itemIndex = indexMatch[1];
                            } catch (e) {
                                // If regex fails, use defaults
                                // For main row, use newitems with index 0
                                if (isMainRow) {
                                    itemName = 'newitems';
                                    itemIndex = '0';
                                }
                            }
                        } else if (isMainRow) {
                            // Main row might not have named inputs yet, use default
                            itemName = 'newitems';
                            itemIndex = '0';
                        }
                    }
                    
                    // Find description cell to add upload button
                    var $descCell = $row.find('td.description, td:has(textarea[name*="[description]"]), td:has(input[name*="[description]"])').first();
                    
                    // If description cell not found, try to find by position (usually second column)
                    if ($descCell.length === 0) {
                        var $cells = $row.find('td');
                        if ($cells.length > 1) {
                            $descCell = $cells.eq(1); // Second column is usually description
                        }
                    }
                    
                    if ($descCell.length > 0) {
                        // Create upload button HTML
                        var uploadWrapper = '<div class="item-image-upload-wrapper" style="margin-top: 5px;">';
                        uploadWrapper += '<input type="file" name="' + itemName + '[' + itemIndex + '][item_images][]" class="item-image-upload" accept="image/*" multiple data-item-id="' + itemId + '" style="display: none;">';
                        uploadWrapper += '<div class="item-images-preview-container" style="margin-bottom: 5px;">';
                        uploadWrapper += '<div class="item-images-list"></div>';
                        uploadWrapper += '</div>';
                        var uploadText = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_upload') : 'Upload Images';
                        uploadWrapper += '<button type="button" class="btn btn-xs btn-default item-image-upload-btn" data-item-id="' + itemId + '" style="display: inline-block !important; visibility: visible !important;">';
                        uploadWrapper += '<i class="fa fa-upload"></i> ' + uploadText;
                        uploadWrapper += '</button>';
                        uploadWrapper += '</div>';
                        
                        // Append to description cell
                        $descCell.append(uploadWrapper);
                        
                        // Initialize hidden field for image IDs
                        var $newInput = $descCell.find('.item-image-upload');
                        if ($newInput.length > 0) {
                            updateItemImageIdsField($newInput);
                        }
                        
                        // Update button text initially (will be updated after images load)
                        var $newWrapper = $descCell.find('.item-image-upload-wrapper');
                        updateUploadButtonText($newWrapper);
                        
                        // Load existing images if item ID > 0
                        var itemIdNum = parseInt(itemId) || 0;
                        if (itemIdNum > 0) {
                            var $imageList = $descCell.find('.item-images-list');
                            if ($imageList.length > 0) {
                                setTimeout(function() {
                                    loadItemImages(itemIdNum, $imageList);
                                    // Update hidden field after loading images
                                    updateItemImageIdsField($newInput);
                                    // Update button text after images load
                                    updateUploadButtonText($newWrapper);
                                }, 100);
                            }
                        }
                    }
                } catch (e) {
                }
            });
        } catch (e) {
        }
    }
    
    // Inject discount column into item lines table (after tax column)
    //
    // IMPORTANT:
    // Perfex core uses very broad selectors for the invoice/estimate TOTAL discount, e.g.
    // - $('input[name="discount_percent"]')
    // - $('input[name="discount_total"]')
    // - $('.discount-total-type.selected')
    // and also binds global click handlers to `.discount-total-type` that toggle
    // `.input-discount-percent/.input-discount-fixed` everywhere.
    //
    // If we reuse those same names/classes in ITEM-LINE discounts, the two systems
    // become coupled and break each other. Therefore we use dedicated class names
    // for item-line discount widgets and never use `discount_percent/discount_total`
    // as plain input names inside item rows/template row.
    function injectDiscountField() {
        try {
            var $table = $('.invoice-items-table, .proposal-items-table, .estimate-items-table, .table-main-invoice-edit, .table-main-proposal-edit, .table-main-estimate-edit, table.items, table.estimate-items-table, table.has-calculations');
            
            if ($table.length === 0) {
                $table = $('table:has(input[name*="[itemid]"])');
            }
            
            if ($table.length === 0) {
                return;
            }
            
            // Check if this is a view page (not an edit page) - check if table has form inputs in item rows
            // View pages already have discount columns rendered by PHP
            var $itemRows = $table.find('tbody tr.item, tbody tr.sortable, tbody tr:has(input[name*="[itemid]"])');
            var hasFormInputs = $itemRows.find('input[type="text"], input[type="number"], textarea, select').length > 0;
            var isViewPage = !hasFormInputs;
            
            // Always add discount column header after tax column (even on new invoices with no items yet)
            var $thead = $table.find('thead tr');
            if ($thead.length > 0) {
                var $taxHeader = $thead.find('th:contains("Tax"), th:has(select.tax), th.taxrate');
                if ($taxHeader.length === 0) {
                    // Try to find tax header by position (usually after rate)
                    var $rateHeader = $thead.find('th:contains("Rate"), th:has(input[name="rate"])');
                    if ($rateHeader.length > 0) {
                        $taxHeader = $rateHeader.next('th');
                    }
                }
                
                // Check if discount header already exists (by class OR by text content)
                var $existingDiscountHeader = $thead.find('th.item-discount-header, th:contains("Discount")');
                if ($existingDiscountHeader.length === 0 && $taxHeader.length > 0) {
                    var $discountHeader = $('<th class="item-discount-header" width="18%" align="right">Discount</th>');
                    $taxHeader.after($discountHeader);
                }
            }
            
            // Add discount cell to each row (after tax cell)
            $table.find('tbody tr').each(function() {
                var $row = $(this);
                
                // Skip item rows on view pages (PHP already rendered them)
                if (isViewPage && !$row.hasClass('main')) {
                    return;
                }
                
                // Handle main template row separately - always add discount cell to template row
                if ($row.hasClass('main')) {
                    // Add discount cell to template row too
                    if ($row.find('td.item-discount-cell').length === 0) {
                        var $taxCell = $row.find('td:has(select.tax.main-tax)');
                        if ($taxCell.length === 0) {
                            // Try to find by position
                            var $rateCell = $row.find('td:has(input[name="rate"])');
                            if ($rateCell.length > 0) {
                                $taxCell = $rateCell.next('td');
                            }
                        }
                        
                        if ($taxCell.length > 0) {
                            var discountHtml = '<td class="item-discount-cell" align="right">';
                            discountHtml += '<div class="input-group item-line-discount-wrapper" style="width: 100%;">';
                            // Template row inputs MUST NOT share names/classes with Perfex TOTAL discount fields.
                            // These are preview-only; the actual submitted names are injected per row below (items[x]/newitems[x]).
                            // NOTE: Do not set `name` on template-row preview inputs.
                            // If they get submitted, Perfex may attempt to persist them as DB columns.
                            discountHtml += '<input type="number" value="0" class="form-control pull-left item-line-discount-percent" min="0" max="100" data-preview-field="item_line_discount_percent" onblur="calculate_total();" onchange="calculate_total();" style="width: 80px; min-width: 80px;">';
                            discountHtml += '<input type="number" data-toggle="tooltip" data-title="The number in the input field is not formatted while edit/add item and should remain not formatted do not try to format it manually in here." value="0" class="form-control pull-left item-line-discount-fixed hide" min="0" data-preview-field="item_line_discount_total" onblur="calculate_total();" onchange="calculate_total();" style="width: 80px; min-width: 80px;">';
                            discountHtml += '<input type="hidden" value="percent" class="item-line-discount-type-hidden" data-preview-field="item_line_discount_type">';
                            discountHtml += '<div class="input-group-addon">';
                            discountHtml += '<div class="dropdown">';
                            // discountHtml += '<a class="dropdown-toggle" href="#" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">';
                            discountHtml += '<span class="item-line-discount-type-selected">%</span>';
                            discountHtml += '<span class="caret"></span>';
                            // discountHtml += '</a>';
                            discountHtml += '<ul class="dropdown-menu item-line-discount-type-dropdown">';
                            discountHtml += '<li><a href="#" class="item-line-discount-type item-line-discount-type-percent selected">%</a></li>';
                            discountHtml += '<li><a href="#" class="item-line-discount-type item-line-discount-type-fixed">$</a></li>';
                            discountHtml += '</ul>';
                            discountHtml += '</div>';
                            discountHtml += '</div>';
                            discountHtml += '</div>';
                            discountHtml += '</td>';
                            $taxCell.after(discountHtml);
                            
                            // Initialize toggle for template row
                            var $discountCell = $row.find('td.item-discount-cell');
                            initDiscountTypeToggle($discountCell);
                        }
                    }
                    return;
                }
                
                // Check if discount cell already exists
                if ($row.find('td.item-discount-cell').length > 0) {
                    return;
                }
                
                // Check if this is an item row
                var $itemIdInput = $row.find('input[name*="[itemid]"]');
                var hasItemId = $itemIdInput.length > 0;
                var hasItemClass = $row.hasClass('item') || $row.hasClass('sortable');
                var hasDeleteButton = $row.find('a.btn-danger, button[onclick*="delete_item"]').length > 0;
                
                if (!hasItemId && !hasItemClass && !hasDeleteButton) {
                    return;
                }
                
                // Get item name and index
                var itemName = 'items';
                var itemIndex = '0';
                
                if (hasItemId) {
                    try {
                        var inputName = $itemIdInput.attr('name');
                        var nameMatch = inputName.match(/(items|newitems)/);
                        var indexMatch = inputName.match(/\[(\d+)\]/);
                        if (nameMatch) itemName = nameMatch[0];
                        if (indexMatch) itemIndex = indexMatch[1];
                    } catch (e) {
                        // Use defaults
                    }
                } else {
                    var $firstInput = $row.find('input[name*="[description]"], input[name*="[qty]"], textarea[name*="[description]"]').first();
                    if ($firstInput.length > 0) {
                        try {
                            var inputName = $firstInput.attr('name');
                            var nameMatch = inputName.match(/(items|newitems)/);
                            var indexMatch = inputName.match(/\[(\d+)\]/);
                            if (nameMatch) itemName = nameMatch[0];
                            if (indexMatch) itemIndex = indexMatch[1];
                        } catch (e) {
                            // Use defaults
                        }
                    }
                }
                
                // Find tax cell to add discount cell after it
                var $taxCell = $row.find('td.taxrate, td:has(select.tax)');
                if ($taxCell.length === 0) {
                    // Try to find by position (usually after rate cell)
                    var $rateCell = $row.find('td.rate, td:has(input[name*="[rate]"])');
                    if ($rateCell.length > 0) {
                        $taxCell = $rateCell.next('td');
                    }
                }
                
                if ($taxCell.length > 0) {
                    // Get existing discount value and type if editing
                    var discountValue = '0';
                    var discountType = 'percent';
                    var itemId = 0;
                    if (hasItemId) {
                        itemId = parseInt($itemIdInput.val()) || 0;
                        if (itemId > 0) {
                            // Try to get from hidden input or data attribute
                            var $discountInput = $row.find('input[name*="[discount]"], input[name*="[discount_percent]"], input[name*="[discount_total]"]');
                            if ($discountInput.length > 0) {
                                discountValue = $discountInput.val() || '0';
                            } else {
                                // Try to get from data attribute
                                discountValue = $row.data('discount') || $row.attr('data-discount') || '0';
                            }
                            // Get discount type
                            var $discountTypeInput = $row.find('input[name*="[discount_type]"]');
                            if ($discountTypeInput.length > 0) {
                                discountType = $discountTypeInput.val() || 'percent';
                            } else {
                                discountType = $row.data('discount-type') || $row.attr('data-discount-type') || 'percent';
                            }
                        }
                    }
                    
                    // Create discount cell with percentage/fixed toggle
                    var discountHtml = '<td class="item-discount-cell" align="right">';
                    discountHtml += '<div class="input-group item-line-discount-wrapper" style="width: 100%;">';
                    discountHtml += '<input type="number" value="' + (discountType === 'percent' ? discountValue : '0') + '" class="form-control pull-left item-line-discount-percent' + (discountType === 'fixed' ? ' hide' : '') + '" min="0" max="100" name="' + itemName + '[' + itemIndex + '][discount_percent]" onblur="calculate_total();" onchange="calculate_total();" style="width: 80px; min-width: 80px;">';
                    discountHtml += '<input type="number" data-toggle="tooltip" data-title="The number in the input field is not formatted while edit/add item and should remain not formatted do not try to format it manually in here." value="' + (discountType === 'fixed' ? discountValue : '0') + '" class="form-control pull-left item-line-discount-fixed' + (discountType === 'percent' ? ' hide' : '') + '" min="0" name="' + itemName + '[' + itemIndex + '][discount_total]" onblur="calculate_total();" onchange="calculate_total();" style="width: 80px; min-width: 80px;">';
                    discountHtml += '<input type="hidden" name="' + itemName + '[' + itemIndex + '][discount_type]" value="' + discountType + '" class="item-line-discount-type-hidden">';
                    discountHtml += '<div class="input-group-addon">';
                    discountHtml += '<div class="dropdown">';
                    discountHtml += '<a class="dropdown-toggle">';
                    discountHtml += '<span class="item-line-discount-type-selected">' + (discountType === 'percent' ? '%' : 'Fixed') + '</span>';
                    discountHtml += '<span class="caret"></span>';
                    discountHtml += '</a>';
                    discountHtml += '<ul class="dropdown-menu item-line-discount-type-dropdown">';
                    discountHtml += '<li><a href="#" class="item-line-discount-type item-line-discount-type-percent' + (discountType === 'percent' ? ' selected' : '') + '">%</a></li>';
                    discountHtml += '<li><a href="#" class="item-line-discount-type item-line-discount-type-fixed' + (discountType === 'fixed' ? ' selected' : '') + '">$</a></li>';
                    discountHtml += '</ul>';
                    discountHtml += '</div>';
                    discountHtml += '</div>';
                    discountHtml += '</div>';
                    discountHtml += '</td>';
                    
                    // Insert after tax cell
                    $taxCell.after(discountHtml);
                    
                    // Initialize discount type toggle handlers
                    var $discountCell = $row.find('td.item-discount-cell');
                    initDiscountTypeToggle($discountCell);
                    
                    // Only load discount from server if:
                    // 1. itemId > 0 (item exists in database)
                    // 2. discountValue is still '0' (no discount already set)
                    // 3. The row has an itemid input with name starting with "items[" (existing invoice line item)
                    //    NOT "newitems[" (new product being added)
                    // For new items, we don't want to load a discount from previous invoices
                    var $itemIdInputInRow = $row.find('input[name*="[itemid]"]');
                    var isExistingLineItem = false;
                    if ($itemIdInputInRow.length > 0) {
                        var inputName = $itemIdInputInRow.attr('name') || '';
                        // Existing items use "items[x][itemid]", new items use "newitems[x][itemid]"
                        isExistingLineItem = inputName.indexOf('items[') === 0 && inputName.indexOf('newitems[') === -1;
                    }
                    
                    if (itemId > 0 && discountValue === '0' && isExistingLineItem) {
                        loadItemDiscount(itemId, $discountCell);
                    }
                }
            });
        } catch (e) {
        }
    }
    
    // Initialize discount type toggle handlers
    function initDiscountTypeToggle($discountCell) {
        if (!$discountCell || $discountCell.length === 0) {
            return;
        }
        
        // Handle discount type dropdown click
        $discountCell.find('.item-line-discount-type').off('click').on('click', function(e) {
            e.preventDefault();
            var $link = $(this);
            var $wrapper = $link.closest('.item-line-discount-wrapper');
            var $percentInput = $wrapper.find('.item-line-discount-percent');
            var $fixedInput = $wrapper.find('.item-line-discount-fixed');
            var $typeHidden = $wrapper.find('.item-line-discount-type-hidden');
            var $selected = $wrapper.find('.item-line-discount-type-selected');
            
            // Remove selected class from all options
            $wrapper.find('.item-line-discount-type').removeClass('selected');
            
            if ($link.hasClass('item-line-discount-type-percent')) {
                // Switch to percentage
                $percentInput.removeClass('hide');
                $fixedInput.addClass('hide');
                $typeHidden.val('percent');
                $selected.text('%');
                $link.addClass('selected');
            } else if ($link.hasClass('item-line-discount-type-fixed')) {
                // Switch to fixed
                $percentInput.addClass('hide');
                $fixedInput.removeClass('hide');
                $typeHidden.val('fixed');
                $selected.text('Fixed');
                $link.addClass('selected');
            }
            
            // Trigger calculation
            if (typeof calculate_total === 'function') {
                calculate_total();
            }
        });
    }
    
    // Load discount value for an item
    function loadItemDiscount(itemId, $discountCell) {
        if (!itemId || itemId === '0' || parseInt(itemId) <= 0) {
            return;
        }
        
        if (!$discountCell || $discountCell.length === 0) {
            return;
        }
        
        var $wrapper = $discountCell.find('.item-line-discount-wrapper');
        if ($wrapper.length === 0) {
            return;
        }
        
        if ($wrapper.data('loading')) {
            return;
        }
        
        $wrapper.data('loading', true);
        
        var ajaxData = { item_id: itemId };
        
        // Add CSRF token if available
        if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
            ajaxData[csrfData.token_name] = csrfData.hash;
        } else {
            var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
            if ($csrfInput.length > 0) {
                ajaxData[$csrfInput.attr('name')] = $csrfInput.val();
            }
        }
        
        $.ajax({
            url: admin_url + 'item_wise_image_upload_discount_coupon_manager/get_discount',
            type: 'POST',
            data: ajaxData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    var discountValue = response.discount || '0';
                    var discountType = response.discount_type || 'percent';
                    
                    var $percentInput = $wrapper.find('.item-line-discount-percent');
                    var $fixedInput = $wrapper.find('.item-line-discount-fixed');
                    var $typeHidden = $wrapper.find('.item-line-discount-type-hidden');
                    var $selected = $wrapper.find('.item-line-discount-type-selected');
                    var $percentLink = $wrapper.find('.item-line-discount-type-percent');
                    var $fixedLink = $wrapper.find('.item-line-discount-type-fixed');
                    
                    // Set discount type
                    $typeHidden.val(discountType);
                    
                    if (discountType === 'percent') {
                        $percentInput.val(discountValue).removeClass('hide');
                        $fixedInput.addClass('hide').val('0');
                        $selected.text('%');
                        $percentLink.addClass('selected');
                        $fixedLink.removeClass('selected');
                    } else {
                        $fixedInput.val(discountValue).removeClass('hide');
                        $percentInput.addClass('hide').val('0');
                        $selected.text('Fixed');
                        $fixedLink.addClass('selected');
                        $percentLink.removeClass('selected');
                    }
                    
                    // Trigger calculation
                    if (typeof calculate_total === 'function') {
                        calculate_total();
                    }
                }
                $wrapper.data('loading', false);
            },
            error: function() {
                $wrapper.data('loading', false);
            }
        });
    }
    
    function loadItemImages(itemId, $container, forceReload) {
        // Normalize container (avoid rendering into multiple containers and duplicating thumbnails)
        if ($container && $container.length > 1) {
            $container = $container.first();
        }
        // Defensive cleanup: if multiple containers exist under the wrapper, remove extras.
        if ($container && $container.length) {
            var $wrap = $container.closest('.item-image-upload-wrapper');
            if ($wrap.length) {
                var $lists = $wrap.find('.item-images-list');
                if ($lists.length > 1) {
                    $lists.not($container).remove();
                }
            }
        }

        // Get all images from server
        if (!itemId || itemId === '0' || parseInt(itemId) <= 0) {
            return;
        }
        
        // Prevent multiple simultaneous loads for the same item
        if ($container.data('loading')) {
            return;
        }
        
        // Don't reload if images were just uploaded (within last 5 seconds)
        var lastUploadTime = $container.data('last-upload-time');
        if (lastUploadTime && (Date.now() - lastUploadTime) < 5000 && !forceReload) {
            return; // Skip reload if upload happened recently
        }
        
        // Check cache to avoid duplicate requests (unless force reload)
        // Include type in cache key to avoid mixing item vs invoice images
        if (!forceReload) {
            // Determine type first for cache key
            var cacheType = 'item'; // Will be set below
            var $row = $container.closest('tr');
            var $itemIdInput = $row.find('input[name*="[itemid]"]');
            if ($itemIdInput.length > 0) {
                var inputName = $itemIdInput.attr('name') || '';
                if (inputName.indexOf('items[') === 0 && inputName.indexOf('newitems[') === -1) {
                    // Existing line item
                    var currentPath = window.location.pathname || '';
                    if (currentPath.indexOf('/invoices/') !== -1 || currentPath.indexOf('/admin/invoices/') !== -1) {
                        cacheType = 'invoice';
                    } else if (currentPath.indexOf('/proposals/') !== -1 || currentPath.indexOf('/admin/proposals/') !== -1) {
                        cacheType = 'proposal';
                    } else if (currentPath.indexOf('/estimates/') !== -1 || currentPath.indexOf('/admin/estimates/') !== -1) {
                        cacheType = 'estimate';
                    }
                }
            }
            var cacheKey = itemId + '_' + cacheType + '_' + ($itemIdInput.attr('name') || '');
            var cached = imageLoadCache[cacheKey];
            if (cached && (Date.now() - cached.timestamp) < IMAGE_CACHE_DURATION) {
                // Use cached images
                if (cached.images && cached.images.length > 0) {
                    var currentRenderedItemId = parseInt($container.data('idicm-rendered-item-id')) || 0;
                    var requestedItemIdNum = parseInt(itemId) || 0;
                    var shouldReplace = currentRenderedItemId > 0 && requestedItemIdNum > 0 && currentRenderedItemId !== requestedItemIdNum;

                    if (shouldReplace) {
                        var replaceHtml = '';
                        var replaceImageIds = [];
                        cached.images.forEach(function(image) {
                            var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '">';
                            var imgSrc = image.thumb_url || image.url;
                            imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                            imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                            imageHtml += '</div>';
                            replaceHtml += imageHtml;
                            replaceImageIds.push(image.id);
                        });
                        $container.html(replaceHtml);
                        $container.data('idicm-rendered-item-id', requestedItemIdNum);

                        // Update hidden field + button label
                        var $wrapper = $container.closest('.item-image-upload-wrapper');
                        var $input = $wrapper.find('.item-image-upload');
                        if ($input.length > 0) {
                            updateItemImageIdsField($input, replaceImageIds);
                        }
                        updateUploadButtonText($wrapper);
                    } else {
                        var existingImageIds = {};
                        $container.find('.item-image-item').each(function() {
                            var existingId = $(this).data('image-id');
                            if (existingId) {
                                existingImageIds[existingId] = true;
                            }
                        });
                        
                        cached.images.forEach(function(image) {
                            if (!existingImageIds[image.id]) {
                                var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '">';
                                var imgSrc = image.thumb_url || image.url;
                                imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                                imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                                imageHtml += '</div>';
                                $container.append(imageHtml);
                            }
                        });
                        if (requestedItemIdNum > 0) {
                            $container.data('idicm-rendered-item-id', requestedItemIdNum);
                        }
                    }
                }
                return; // Use cached data, don't make request
            }
        }
        
        // Mark as loading
        $container.data('loading', true);
        
        // Determine type for fetching images.
        // IMPORTANT:
        // - On CREATE pages (e.g. /admin/invoices/invoice) the row `[itemid]` represents the PRODUCT item id,
        //   so we must request type='item' to show product images.
        // - On EDIT pages (e.g. /admin/invoices/invoice/54) the row `[itemid]` represents the LINE item id (tblitemable.id),
        //   so we must request type='invoice'/'proposal'/'estimate' to show transaction images.
        var currentUrl = window.location.href || window.location.pathname || '';
        var currentPath = window.location.pathname || '';
        var type = 'item'; // Default to 'item' for product images

        // Check if this is an EDIT page (has ID in URL)
        // Pattern: /admin/invoices/invoice/123 or /invoices/invoice/123
        var isInvoiceEdit = /\/invoices\/invoice\/\d+/.test(currentPath) || /\/admin\/invoices\/invoice\/\d+/.test(currentPath);
        var isProposalEdit = /\/proposals\/proposal\/\d+/.test(currentPath) || /\/admin\/proposals\/proposal\/\d+/.test(currentPath);
        var isEstimateEdit = /\/estimates\/estimate\/\d+/.test(currentPath) || /\/admin\/estimates\/estimate\/\d+/.test(currentPath);

        // Fallback detection using full URL (some installs include querystrings/extra segments)
        if (!isInvoiceEdit && /\/invoices\/invoice\/\d+/.test(currentUrl)) {
            isInvoiceEdit = true;
        }
        if (!isProposalEdit && /\/proposals\/proposal\/\d+/.test(currentUrl)) {
            isProposalEdit = true;
        }
        if (!isEstimateEdit && /\/estimates\/estimate\/\d+/.test(currentUrl)) {
            isEstimateEdit = true;
        }

        // Also check if there's an invoice/proposal/estimate ID in hidden inputs (for edit pages)
        if (!isInvoiceEdit) {
            var $invoiceIdInput = $('input[name="invoiceid"], input[name="merge_current_invoice"]');
            if ($invoiceIdInput.length > 0 && $invoiceIdInput.val() && parseInt($invoiceIdInput.val()) > 0) {
                isInvoiceEdit = true;
            }
        }
        if (!isProposalEdit) {
            var $proposalIdInput = $('input[name="proposalid"], input[name="merge_current_proposal"]');
            if ($proposalIdInput.length > 0 && $proposalIdInput.val() && parseInt($proposalIdInput.val()) > 0) {
                isProposalEdit = true;
            }
        }
        if (!isEstimateEdit) {
            var $estimateIdInput = $('input[name="estimateid"], input[name="merge_current_estimate"]');
            if ($estimateIdInput.length > 0 && $estimateIdInput.val() && parseInt($estimateIdInput.val()) > 0) {
                isEstimateEdit = true;
            }
        }

        // Check if row has items[x][itemid] (existing line item) vs newitems[x][itemid] (new product item)
        var $row = $container.closest('tr');
        var $itemIdInput = $row.find('input[name*="[itemid]"]');
        if ($itemIdInput.length > 0) {
            var inputName = $itemIdInput.attr('name') || '';
            // If it's items[x][itemid], it's an existing line item (edit page)
            // If it's newitems[x][itemid], it's a new product item (create page)
            if (inputName.indexOf('items[') === 0 && inputName.indexOf('newitems[') === -1) {
                // Existing line item - use transaction type
                if (currentPath.indexOf('/invoices/') !== -1 || currentPath.indexOf('/admin/invoices/') !== -1) {
                    type = 'invoice';
                } else if (currentPath.indexOf('/proposals/') !== -1 || currentPath.indexOf('/admin/proposals/') !== -1) {
                    type = 'proposal';
                } else if (currentPath.indexOf('/estimates/') !== -1 || currentPath.indexOf('/admin/estimates/') !== -1) {
                    type = 'estimate';
                }
            } else {
                // New product item - use 'item' type to get product images
                type = 'item';
            }
        } else if (isInvoiceEdit) {
            type = 'invoice';
        } else if (isProposalEdit) {
            type = 'proposal';
        } else if (isEstimateEdit) {
            type = 'estimate';
        }
        
        // Prepare data with CSRF token and type
        var ajaxData = { item_id: itemId, type: type };
        
        // Add CSRF token if available
        if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
            ajaxData[csrfData.token_name] = csrfData.hash;
        } else {
            // Try to get from meta tag or hidden input
            var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
            if ($csrfInput.length > 0) {
                ajaxData[$csrfInput.attr('name')] = $csrfInput.val();
            }
        }
        
        var requestUrl = admin_url + 'item_wise_image_upload_discount_coupon_manager/get_images';
        
        $.ajax({
            url: requestUrl,
            type: 'POST',
            data: ajaxData,
            dataType: 'json',
            success: function(response) {
                // Clear loading flag
                $container.data('loading', false);

                var currentRenderedItemId = parseInt($container.data('idicm-rendered-item-id')) || 0;
                var requestedItemIdNum = parseInt(itemId) || 0;
                var shouldReplace = currentRenderedItemId > 0 && requestedItemIdNum > 0 && currentRenderedItemId !== requestedItemIdNum;

                // Check if images were recently uploaded - if so, merge instead of clearing
                var lastUploadTime = $container.data('last-upload-time');
                var recentlyUploaded = lastUploadTime && (Date.now() - lastUploadTime) < 5000;
                
                // Get existing image IDs only when we are merging.
                // For replace mode (e.g. switching main row selected item), we'll render atomically.
                var existingImageIds = {};
                if (recentlyUploaded && !shouldReplace) {
                    $container.find('.item-image-item').each(function() {
                        var existingId = $(this).data('image-id');
                        if (existingId) {
                            existingImageIds[existingId] = true;
                        }
                    });
                }
                
                if (response.success && response.images && response.images.length > 0) {
                    // Deduplicate images on client side as well (by image ID and URL)
                    var seenIds = {};
                    var seenUrls = {};
                    var uniqueImages = [];
                    
                    response.images.forEach(function(image) {
                        var imageId = image.id;
                        var imageUrl = image.url || '';
                        
                        // Skip if we've already seen this image ID
                        if (imageId && seenIds[imageId]) {
                            return;
                        }
                        
                        // Skip if we've already seen this URL (different ID but same file)
                        if (imageUrl && seenUrls[imageUrl]) {
                            return;
                        }
                        
                        seenIds[imageId] = true;
                        seenUrls[imageUrl] = true;
                        uniqueImages.push(image);
                    });
                    
                    var imageIds = [];

                    if (shouldReplace || !recentlyUploaded) {
                        // Replace mode (or normal load): render atomically to avoid flicker and stale mixes.
                        var html = '';
                        uniqueImages.forEach(function(image) {
                            var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '">';
                            var imgSrc = image.thumb_url || image.url;
                            imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                            imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                            imageHtml += '</div>';
                            html += imageHtml;
                            imageIds.push(image.id);
                        });
                        $container.html(html);
                    } else {
                        // Merge mode (recently uploaded): append only missing images.
                        uniqueImages.forEach(function(image) {
                            if (existingImageIds[image.id]) {
                                imageIds.push(image.id);
                                return;
                            }
                            var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '">';
                            var imgSrc = image.thumb_url || image.url;
                            imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                            imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                            imageHtml += '</div>';
                            $container.append(imageHtml);
                            imageIds.push(image.id);
                        });
                    }

                    if (requestedItemIdNum > 0) {
                        $container.data('idicm-rendered-item-id', requestedItemIdNum);
                    }
                    
                    // Update hidden field with loaded image IDs
                    var $wrapper = $container.closest('.item-image-upload-wrapper');
                    var $input = $wrapper.find('.item-image-upload');
                    if ($input.length > 0) {
                        updateItemImageIdsField($input, imageIds);
                    }
                    
                    // Cache the loaded images (include type in cache key)
                    var $row = $container.closest('tr');
                    var $itemIdInput = $row.find('input[name*="[itemid]"]');
                    var cacheType = type; // Use the determined type
                    var cacheKey = itemId + '_' + cacheType + '_' + ($itemIdInput.attr('name') || '');
                    imageLoadCache[cacheKey] = {
                        timestamp: Date.now(),
                        images: uniqueImages
                    };
                    
                    // Update button text based on whether images exist
                    var $wrapper = $container.closest('.item-image-upload-wrapper');
                    updateUploadButtonText($wrapper);
                } else {
                    // No images found - update button to show "Upload Images"
                    var $wrapper = $container.closest('.item-image-upload-wrapper');
                    updateUploadButtonText($wrapper);
                    
                    // Check if this might be a timing issue - try again after a delay
                    if (!$container.data('retried')) {
                        $container.data('retried', true);
                        setTimeout(function() {
                            loadItemImages(itemId, $container);
                        }, 2000);
                    }
                }
            },
            error: function(xhr, status, error) {
                // Clear loading flag on error
                $container.data('loading', false);
                
                // Try to parse error response
                try {
                    var errorResponse = JSON.parse(xhr.responseText);
                } catch (e) {
                }
                
                // Retry once after a delay if not already retried
                if (!$container.data('retried')) {
                    $container.data('retried', true);
                    setTimeout(function() {
                        loadItemImages(itemId, $container);
                    }, 3000);
                }
            }
        });
    }
    
    function initItemImageUpload() {
        // Handle upload button click
        $(document).off('click', '.item-image-upload-btn').on('click', '.item-image-upload-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $wrapper = $btn.closest('.item-image-upload-wrapper');
            var $fileInput = $wrapper.find('.item-image-upload');
            $fileInput.click();
        });

        // Handle file selection (multiple files)
        $(document).off('change', '.item-image-upload').on('change', '.item-image-upload', function(e) {
            var $input = $(this);
            var itemId = $input.data('item-id') || $input.attr('data-item-id') || '0';
            
            // Try to get item ID from the row if not found
            if (!itemId || itemId === '0') {
                var $row = $input.closest('tr');
                var $itemIdInput = $row.find('input[name*="[itemid]"]');
                if ($itemIdInput.length > 0) {
                    itemId = $itemIdInput.val() || '0';
                    // Update the data attribute
                    $input.attr('data-item-id', itemId);
                }
            }

            // Main/template rows often don't have an [itemid] input until the line is added.
            // Perfex triggers `item-added-to-preview` when selecting an item from the dropdown.
            // Use that as a fallback so uploads/loads target the selected item instead of itemId=0.
            var itemIdNumCandidate = parseInt(itemId) || 0;
            if (itemIdNumCandidate === 0 && typeof lastPreviewItemId !== 'undefined' && lastPreviewItemId) {
                itemId = String(parseInt(lastPreviewItemId) || 0);
                $input.attr('data-item-id', itemId);
                var $wrapForAttrs = $input.closest('.item-image-upload-wrapper');
                if ($wrapForAttrs.length > 0) {
                    $wrapForAttrs.find('.item-image-upload-btn').attr('data-item-id', itemId);
                }
            }
            
            var files = this.files;
            
            if (!files || files.length === 0) {
                return;
            }

            // Validate all files
            var validFiles = [];
            for (var i = 0; i < files.length; i++) {
                var file = files[i];
                
                // Validate file type
                if (!file.type.match('image.*')) {
                    var errorMsg = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_invalid_file_type') : 'Invalid file type. Only images are allowed.';
                    alert_float('danger', errorMsg + ' (' + file.name + ')');
                    continue;
                }

                // Validate file size (100MB)
                if (file.size > 100 * 1024 * 1024) {
                    var sizeErrorMsg = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_file_too_large') : 'File is too large. Maximum size is 100MB.';
                    alert_float('danger', sizeErrorMsg + ' (' + file.name + ')');
                    continue;
                }
                
                validFiles.push(file);
            }
            
            if (validFiles.length === 0) {
                return;
            }

            // Show previews - ensure container exists
            var $wrapper = $input.closest('.item-image-upload-wrapper');
            if ($wrapper.length === 0) {
                // Try to find wrapper from the row
                var $row = $input.closest('tr');
                $wrapper = $row.find('.item-image-upload-wrapper').first();
            }
            
            // Find or create the preview container
            var $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
            if ($previewContainerWrapper.length === 0) {
                // Create the preview container if it doesn't exist
                var $btn = $wrapper.find('.item-image-upload-btn');
                if ($btn.length > 0) {
                    $btn.before('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                    $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
                } else {
                    // If no button, append to wrapper
                    $wrapper.append('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                    $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
                }
            }
            
            var $previewContainer = $previewContainerWrapper.find('.item-images-list');
            if ($previewContainer.length === 0) {
                // Create the list if it doesn't exist
                $previewContainerWrapper.append('<div class="item-images-list"></div>');
                $previewContainer = $previewContainerWrapper.find('.item-images-list');
            }
            
            validFiles.forEach(function(file) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var imageHtml = '<div class="item-image-item item-image-pending" data-file-name="' + file.name + '">';
                    imageHtml += '<img src="' + e.target.result + '" class="item-image-thumb" alt="' + file.name + '">';
                    imageHtml += '<div class="item-image-uploading"><i class="fa fa-spinner fa-spin"></i></div>';
                    imageHtml += '</div>';
                    $previewContainer.append(imageHtml);
                };
                reader.readAsDataURL(file);
            });

            // Always try to upload - even if itemId is 0, the backend can handle it
            // For new items (itemId = 0), we'll upload and the images will be linked when the invoice is saved
            
            // Convert itemId to number for comparison
            var itemIdNum = parseInt(itemId) || 0;
            
            if (itemIdNum > 0) {
                uploadItemImages(itemId, validFiles, $input);
            } else {
                // For new items, still upload - use 0 as itemId
                // The images will be stored and can be linked to the item when the invoice is saved
                uploadItemImages('0', validFiles, $input);
            }
        });
        
        // Handle single image removal
        $(document).off('click', '.item-image-remove-single').on('click', '.item-image-remove-single', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var $btn = $(this);
            var imageId = $btn.data('image-id');
            var itemId = $btn.closest('.item-image-upload-wrapper').find('.item-image-upload').data('item-id');
            
            if (imageId) {
                deleteItemImage(imageId, $btn);
            } else {
                // Remove pending image
                $btn.closest('.item-image-item').remove();
            }
        });

        // Handle remove button click
        $(document).off('click', '.item-image-remove').on('click', '.item-image-remove', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var itemId = $btn.data('item-id');
            
            if (itemId && itemId > 0) {
                // Delete existing image
                deleteItemImage(itemId, $btn);
            } else {
                // Just remove preview for new items
                var $wrapper = $btn.closest('.item-image-upload-wrapper');
                var $previewContainer = $wrapper.find('.item-image-preview-container');
                $previewContainer.find('.item-image-preview').remove();
                $previewContainer.find('.item-image-remove').remove();
                $previewContainer.find('input[type="hidden"][name*="item_image_existing"]').remove();
                
                // Add placeholder
                var uploadText = typeof _l !== 'undefined' ? _l('item_wise_image_upload_discount_coupon_manager_upload') : 'Upload Image';
                var $placeholder = $('<div>').addClass('item-image-placeholder')
                    .html('<i class="fa fa-image"></i><span>' + uploadText + '</span>');
                $previewContainer.prepend($placeholder);
                
                // Clear file input
                $wrapper.find('.item-image-upload').val('');
            }
        });
    }

    function uploadItemImages(itemId, files, $input) {
        var formData = new FormData();
        
        // Determine type based on current page context
        // IMPORTANT:
        // - On EDIT pages, the line item already exists (tblitemable.id), so we upload with type='invoice'/'proposal'/'estimate'
        //   and item_id=<tblitemable.id>.
        // - On CREATE pages, the line item does NOT exist yet. To satisfy the requirement
        //   `tblitem_line_images.item_id = tblitemable.id`, we upload as PENDING transaction images
        //   with item_id=0 and type='invoice'/'proposal'/'estimate'. The module later links these
        //   image IDs to the created tblitemable.id on save.
        // - Product images should still be loaded from type='item' (tblitems.id) when needed.
        var type = 'item'; // Default to 'item' (product images)
        var effectiveItemId = itemId;
        var currentUrl = window.location.href || window.location.pathname || '';
        var currentPath = window.location.pathname || '';
        
        // Check if this is an EDIT page (has ID in URL)
        var isInvoiceEdit = /\/invoices\/invoice\/\d+/.test(currentPath) || /\/admin\/invoices\/invoice\/\d+/.test(currentPath);
        var isProposalEdit = /\/proposals\/proposal\/\d+/.test(currentPath) || /\/admin\/proposals\/proposal\/\d+/.test(currentPath);
        var isEstimateEdit = /\/estimates\/estimate\/\d+/.test(currentPath) || /\/admin\/estimates\/estimate\/\d+/.test(currentPath);

        // Detect CREATE pages (no numeric id in URL)
        var isInvoiceCreate = !isInvoiceEdit && (currentPath.indexOf('/invoices/invoice') !== -1 || currentPath.indexOf('/admin/invoices/invoice') !== -1);
        var isProposalCreate = !isProposalEdit && (currentPath.indexOf('/proposals/proposal') !== -1 || currentPath.indexOf('/admin/proposals/proposal') !== -1);
        var isEstimateCreate = !isEstimateEdit && (currentPath.indexOf('/estimates/estimate') !== -1 || currentPath.indexOf('/admin/estimates/estimate') !== -1);
        
        // Check if row has items[x][itemid] (existing line item) vs newitems[x][itemid] (new line pending)
        if ($input && $input.length > 0) {
            var $row = $input.closest('tr');
            var $itemIdInput = $row.find('input[name*="[itemid]"]');
            if ($itemIdInput.length > 0) {
                var inputName = $itemIdInput.attr('name') || '';
                // If it's items[x][itemid], it's an existing line item (edit page)
                // If it's newitems[x][itemid], it's a new product item (create page) - use 'item' type
                if (inputName.indexOf('items[') === 0 && inputName.indexOf('newitems[') === -1) {
                    // Existing line item - use transaction type
                    if (isInvoiceEdit || currentPath.indexOf('/invoices/') !== -1 || currentPath.indexOf('/admin/invoices/') !== -1) {
                        type = 'invoice';
                    } else if (isProposalEdit || currentPath.indexOf('/proposals/') !== -1 || currentPath.indexOf('/admin/proposals/') !== -1) {
                        type = 'proposal';
                    } else if (isEstimateEdit || currentPath.indexOf('/estimates/') !== -1 || currentPath.indexOf('/admin/estimates/') !== -1) {
                        type = 'estimate';
                    }
                    // On edit pages, itemId should already be the tblitemable.id
                    effectiveItemId = itemId;
                } else {
                    // CREATE page row (newitems): upload as pending transaction images (item_id=0)
                    if (isInvoiceCreate || isProposalCreate || isEstimateCreate) {
                        if (isInvoiceCreate) {
                            type = 'invoice';
                        } else if (isProposalCreate) {
                            type = 'proposal';
                        } else if (isEstimateCreate) {
                            type = 'estimate';
                        }
                        effectiveItemId = '0';
                    } else {
                        // Fallback: treat as product image upload
                        type = 'item';
                        effectiveItemId = itemId;
                    }
                }
            } else if (isInvoiceEdit) {
                // Edit page but no itemid input found - use invoice type
                type = 'invoice';
                effectiveItemId = itemId;
            } else if (isProposalEdit) {
                type = 'proposal';
                effectiveItemId = itemId;
            } else if (isEstimateEdit) {
                type = 'estimate';
                effectiveItemId = itemId;
            } else if (isInvoiceCreate || isProposalCreate || isEstimateCreate) {
                // Main/template row on CREATE pages (no [itemid] yet): store pending transaction images
                if (isInvoiceCreate) {
                    type = 'invoice';
                } else if (isProposalCreate) {
                    type = 'proposal';
                } else if (isEstimateCreate) {
                    type = 'estimate';
                }
                effectiveItemId = '0';
            }
        } else if (isInvoiceEdit) {
            type = 'invoice';
            effectiveItemId = itemId;
        } else if (isProposalEdit) {
            type = 'proposal';
            effectiveItemId = itemId;
        } else if (isEstimateEdit) {
            type = 'estimate';
            effectiveItemId = itemId;
        }

        formData.append('item_id', effectiveItemId);
        
        formData.append('type', type);
        
        // Append CSRF token - required for Perfex CRM
        if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
            formData.append(csrfData.token_name, csrfData.hash);
        } else {
            // Try to get from meta tag or hidden input
            var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
            if ($csrfInput.length > 0) {
                formData.append($csrfInput.attr('name'), $csrfInput.val());
            }
        }
        
        // Append all files
        for (var i = 0; i < files.length; i++) {
            formData.append('images[]', files[i]);
        }

        // Log the URL being called
        var uploadUrl = admin_url + 'item_wise_image_upload_discount_coupon_manager/upload';
        
        $.ajax({
            url: uploadUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            beforeSend: function() {
            },
            success: function(response) {
                if (response.success && response.images) {
                    alert_float('success', response.message || 'Images uploaded successfully');
                    
                    // Update preview with uploaded images
                    var $wrapper = $input.closest('.item-image-upload-wrapper');
                    if ($wrapper.length === 0) {
                        // Try to find wrapper from the row
                        var $row = $input.closest('tr');
                        $wrapper = $row.find('.item-image-upload-wrapper').first();
                    }
                    
                    // Find or create the preview container
                    var $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
                    if ($previewContainerWrapper.length === 0) {
                        // Create the preview container if it doesn't exist
                        var $btn = $wrapper.find('.item-image-upload-btn');
                        if ($btn.length > 0) {
                            $btn.before('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                            $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
                        } else {
                            // If no button, append to wrapper
                            $wrapper.append('<div class="item-images-preview-container" style="margin-bottom: 5px;"><div class="item-images-list"></div></div>');
                            $previewContainerWrapper = $wrapper.find('.item-images-preview-container');
                        }
                    }
                    
                    var $previewContainer = $previewContainerWrapper.find('.item-images-list');
                    if ($previewContainer.length === 0) {
                        // Create the list if it doesn't exist
                        $previewContainerWrapper.append('<div class="item-images-list"></div>');
                        $previewContainer = $previewContainerWrapper.find('.item-images-list');
                    }
                    
                    // Remove pending images
                    $previewContainer.find('.item-image-pending').remove();
                    
                    // Get existing image IDs to avoid duplicates
                    var existingImageIds = {};
                    $previewContainer.find('.item-image-item').each(function() {
                        var existingId = $(this).data('image-id');
                        if (existingId) {
                            existingImageIds[existingId] = true;
                        }
                    });
                    
                    // Add only new images (not already displayed)
                    var addedCount = 0;
                    var uploadedImageIds = [];
                    
                    // Ensure container is visible
                    if ($previewContainerWrapper.length > 0) {
                        $previewContainerWrapper.show();
                    }
                    if ($previewContainer.length > 0) {
                        $previewContainer.show();
                    }
                    
                    response.images.forEach(function(image) {
                        // Skip if image already exists in the preview
                        if (existingImageIds[image.id]) {
                            return;
                        }
                        
                        var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '" style="display: inline-block;">';
                        var imgSrc = image.thumb_url || image.url;
                        imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                        imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                        imageHtml += '</div>';
                        $previewContainer.append(imageHtml);
                        uploadedImageIds.push(image.id);
                        addedCount++;
                    });
                    
                    // Store uploaded image IDs in hidden field for this item row
                    updateItemImageIdsField($input, uploadedImageIds);
                    
                    // Mark the container with upload timestamp to prevent auto-reload from clearing images
                    $previewContainer.data('last-upload-time', Date.now());
                    
                    // Clear cache for this item to force reload on next request
                    var itemId = String(effectiveItemId || '0');
                    var $row = $input.closest('tr');
                    var $itemIdInput = $row.find('input[name*="[itemid]"]');
                    // Clear cache for all types for this item
                    var baseKey = itemId + '_';
                    Object.keys(imageLoadCache).forEach(function(key) {
                        if (key.indexOf(baseKey) === 0) {
                            delete imageLoadCache[key];
                        }
                    });
                    
                    // If no images were added but response says success, try reloading
                    // This handles cases where images might already be displayed or container wasn't found
                    if (addedCount === 0 && response.images && response.images.length > 0) {
                        // Try to add images again - maybe container wasn't ready
                        response.images.forEach(function(image) {
                            var imageHtml = '<div class="item-image-item" data-image-id="' + image.id + '">';
                            var imgSrc = image.thumb_url || image.url;
                            imageHtml += '<img src="' + imgSrc + '" class="item-image-thumb" alt="' + (image.original_name || 'Image') + '" data-full-url="' + image.url + '" onerror="this.onerror=null; this.src=\'' + image.url + '\';">';
                            imageHtml += '<button type="button" class="btn btn-xs btn-danger item-image-remove-single" data-image-id="' + image.id + '" title="Remove"><i class="fa fa-times"></i></button>';
                            imageHtml += '</div>';
                            $previewContainer.append(imageHtml);
                        });
                        
                        // Mark upload time
                        $previewContainer.data('last-upload-time', Date.now());
                        
                        // Also try reloading if itemId > 0 (but only after delay to avoid clearing)
                        var itemId = $input.data('item-id') || $input.attr('data-item-id') || '0';
                        var itemIdNum = parseInt(itemId) || 0;
                        if (itemIdNum > 0) {
                            setTimeout(function() {
                                // Only reload if enough time has passed since upload
                                var lastUpload = $previewContainer.data('last-upload-time');
                                if (!lastUpload || (Date.now() - lastUpload) >= 5000) {
                                    loadItemImages(itemIdNum, $previewContainer);
                                }
                            }, 6000); // Wait 6 seconds before reloading
                        }
                    }
                    
                    // Update button text based on whether images exist
                    updateUploadButtonText($wrapper);
                    
                    // Clear file input
                    $input.val('');
                } else {
                    var errorMsg = response.message || 'Failed to upload images';
                    alert_float('danger', errorMsg);
                    // Remove pending images on error
                    $input.closest('.item-image-upload-wrapper').find('.item-images-list .item-image-pending').remove();
                }
            },
            error: function(xhr, status, error) {
                var response = {};
                try {
                    response = xhr.responseJSON || JSON.parse(xhr.responseText) || {};
                } catch (e) {
                    response = { message: xhr.responseText || error || 'Unknown error' };
                }
                
                var errorMsg = response.message || 'Failed to upload images';
                
                alert_float('danger', errorMsg);
                // Remove pending images on error
                $input.closest('.item-image-upload-wrapper').find('.item-images-list .item-image-pending').remove();
            }
        });
    }

    function deleteItemImage(imageId, $btn) {
        if (!confirm('Are you sure you want to remove this image?')) {
            return;
        }

        $.ajax({
            url: admin_url + 'item_wise_image_upload_discount_coupon_manager/delete',
            type: 'POST',
            data: {
                image_id: imageId
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    alert_float('success', response.message);
                    // Remove the image element
                    $btn.closest('.item-image-item').fadeOut(300, function() {
                        $(this).remove();
                        
                        // Update hidden field with remaining image IDs
                        var $wrapper = $btn.closest('.item-image-upload-wrapper');
                        var $input = $wrapper.find('.item-image-upload');
                        updateItemImageIdsField($input);
                        
                        // Update button text based on whether images exist
                        updateUploadButtonText($wrapper);
                    });
                } else {
                    alert_float('danger', response.message || 'Failed to delete image');
                }
            },
            error: function(xhr) {
                var response = xhr.responseJSON || {};
                alert_float('danger', response.message || 'Failed to delete image');
            }
        });
    }
    
    // Update hidden field with image IDs for an item row
    function updateItemImageIdsField($input, newImageIds) {
        if (!$input || $input.length === 0) {
            return;
        }
        
        var $row = $input.closest('tr');
        var $itemIdInput = $row.find('input[name*="[itemid]"]');
        if ($itemIdInput.length === 0) {
            return;
        }
        
        // Get item name and index
        var inputName = $itemIdInput.attr('name');
        var nameMatch = inputName.match(/(items|newitems)/);
        var indexMatch = inputName.match(/\[(\d+)\]/);
        if (!nameMatch || !indexMatch) {
            return;
        }
        
        var itemName = nameMatch[0];
        var itemIndex = indexMatch[1];
        var hiddenFieldName = itemName + '[' + itemIndex + '][item_image_ids]';
        
        // Get all current image IDs from preview
        var $wrapper = $input.closest('.item-image-upload-wrapper');
        var $container = $wrapper.find('.item-images-list');
        var imageIds = [];
        
        if (newImageIds && newImageIds.length > 0) {
            // Add new image IDs
            imageIds = imageIds.concat(newImageIds);
        }
        
        // Get existing image IDs from preview
        $container.find('.item-image-item').each(function() {
            var imageId = $(this).data('image-id');
            if (imageId && imageIds.indexOf(imageId) === -1) {
                imageIds.push(imageId);
            }
        });
        
        // Create or update hidden field
        var $hiddenField = $row.find('input[name="' + hiddenFieldName + '"]');
        if ($hiddenField.length === 0) {
            $hiddenField = $('<input>', {
                type: 'hidden',
                name: hiddenFieldName,
                value: imageIds.join(',')
            });
            $row.append($hiddenField);
        } else {
            $hiddenField.val(imageIds.join(','));
        }
    }

    // Listen for item-added-to-preview event to prepare for image loading
    $(document).on('item-added-to-preview', function(event) {
        if (event.item && event.item.itemid) {
            lastPreviewItemId = parseInt(event.item.itemid) || 0;

            // Keep the main/template row uploader in sync with the currently selected item.
            // This ensures image previews and uploads show up in the `.main` row container.
            try {
                var selectedId = parseInt(lastPreviewItemId) || 0;
                if (selectedId > 0) {
                    var $mainRow = $('tr.main').first();
                    if ($mainRow.length > 0) {
                        var $wrap = $mainRow.find('.item-image-upload-wrapper').first();
                        if ($wrap.length === 0) {
                            // Ensure wrapper exists (depends on timing of table rendering).
                            injectImageColumn();
                            $wrap = $mainRow.find('.item-image-upload-wrapper').first();
                        }

                        if ($wrap.length > 0) {
                            $wrap.find('.item-image-upload').attr('data-item-id', selectedId);
                            $wrap.find('.item-image-upload-btn').attr('data-item-id', selectedId);

                            // Refresh the preview list for the selected item (avoid stale images).
                            var $list = $wrap.find('.item-images-list').first();
                            if ($list.length > 0) {
                                // Don't overwrite already-uploaded (pending) images in main/template row.
                                // If user already uploaded images, keep them as-is.
                                if ($list.find('.item-image-item').length === 0) {
                                    loadItemImages(selectedId, $list, true);
                                }
                                updateUploadButtonText($wrap);
                            }
                        }
                    }
                }
            } catch (e) {
                // no-op
            }
        }
    });
    
    // Override calculate_total to include item line discounts
    // We need to modify the amount calculation before taxes are calculated
    if (typeof calculate_total !== 'undefined') {
        var originalCalculateTotal = calculate_total;
        window.calculate_total = function() {
            if ($("body").hasClass("no-calculate-total")) {
                return false;
            }

            // Apply item-line discount to calculations by temporarily adjusting the rate value.
            // This ensures taxes/subtotals use discounted line totals, while preserving the real rate input.
            var _idicmAdjustedInputs = [];
            try {
                var rows = $(".table.has-calculations tbody tr.item, .table.has-calculations tbody tr.sortable");
                rows.each(function() {
                    var $row = $(this);

                    var $rateInput = $row.find('td.rate input').first();
                    if ($rateInput.length === 0) {
                        $rateInput = $row.find('input[name*="[rate]"]').first();
                    }
                    if ($rateInput.length === 0) {
                        return;
                    }

                    var $qtyInput = $row.find('[data-quantity]').first();
                    if ($qtyInput.length === 0) {
                        $qtyInput = $row.find('input[name*="[qty]"]').first();
                    }
                    if ($qtyInput.length === 0) {
                        $qtyInput = $row.find('input.qty').first();
                    }

                    var quantity = parseFloat($qtyInput.val());
                    if (!isFinite(quantity) || quantity <= 0) {
                        quantity = 1;
                    }

                    var rate = parseFloat($rateInput.val());
                    if (!isFinite(rate) || rate < 0) {
                        rate = 0;
                    }

                    var $discountWrapper = $row.find('.item-line-discount-wrapper').first();
                    var discount = 0;
                    var discountType = 'percent';

                    if ($discountWrapper.length > 0) {
                        discountType = ($discountWrapper.find('.item-line-discount-type-hidden').val() || 'percent');
                        if (discountType === 'fixed') {
                            discount = parseFloat($discountWrapper.find('.item-line-discount-fixed').val()) || 0;
                        } else {
                            discountType = 'percent';
                            var discountPercent = parseFloat($discountWrapper.find('.item-line-discount-percent').val()) || 0;
                            discount = (rate * quantity * discountPercent) / 100;
                        }
                    } else {
                        // Backward-compatibility fallback
                        discount = parseFloat($row.find("input[name*='[discount]']").val()) || 0;
                    }

                    if (!isFinite(discount) || discount < 0) {
                        discount = 0;
                    }

                    var lineTotal = rate * quantity;
                    var discountedTotal = lineTotal - discount;
                    if (discountedTotal < 0) {
                        discountedTotal = 0;
                    }

                    var adjustedRate = quantity > 0 ? (discountedTotal / quantity) : 0;

                    _idicmAdjustedInputs.push({
                        input: $rateInput,
                        original: $rateInput.val()
                    });

                    $rateInput.val(String(adjustedRate));
                });
            } catch (e) {
                // no-op
            }

            // Run Perfex original calculation with discounted rates
            originalCalculateTotal.apply(this, arguments);

            // Restore original rate inputs so the form submits the real rate + separate discount fields.
            try {
                for (var i = 0; i < _idicmAdjustedInputs.length; i++) {
                    var item = _idicmAdjustedInputs[i];
                    if (item && item.input && item.input.length > 0) {
                        item.input.val(item.original);
                    }
                }
            } catch (e) {
                // no-op
            }
            
            // Get coupon discount and subtract from total
            var couponDiscount = parseFloat($('#coupon_discount_input').val()) || 0;
            if (couponDiscount > 0) {
                // Get current total from the hidden input (more reliable than parsing display text)
                var $totalInput = $('input[name="total"]');
                var currentTotal = 0;
                
                if ($totalInput.length > 0) {
                    currentTotal = parseFloat($totalInput.val()) || 0;
                } else {
                    // Fallback: get from display
                    var $totalEl = $('.total');
                    if ($totalEl.length > 0) {
                        var totalText = $totalEl.text().trim();
                        totalText = totalText.replace(/[^0-9.-]/g, '');
                        currentTotal = parseFloat(totalText) || 0;
                    }
                }
                
                // Subtract coupon discount
                var newTotal = currentTotal - couponDiscount;
                if (newTotal < 0) newTotal = 0;
                
                // Update total display and hidden input
                var $totalEl = $('.total');
                if ($totalEl.length > 0) {
                    if (typeof format_money !== 'undefined') {
                        var totalHtml = format_money(newTotal);
                        // Add hidden input if function exists
                        if (typeof hidden_input === 'function') {
                            var decimalPlaces = (typeof app !== 'undefined' && app.options && app.options.decimal_places) ? app.options.decimal_places : 2;
                            var totalValue = (typeof accounting !== 'undefined' && accounting.toFixed) ? 
                                accounting.toFixed(newTotal, decimalPlaces) : 
                                newTotal.toFixed(decimalPlaces);
                            totalHtml += hidden_input("total", totalValue);
                        } else {
                            // Fallback: create hidden input manually
                            totalHtml += '<input type="hidden" name="total" value="' + newTotal.toFixed(2) + '">';
                        }
                        $totalEl.html(totalHtml);
                    } else {
                        // Fallback if format_money is not available
                        $totalEl.html('$' + newTotal.toFixed(2));
                        $totalEl.append('<input type="hidden" name="total" value="' + newTotal.toFixed(2) + '">');
                    }
                }
                
                // Also update the hidden input directly if it exists
                if ($totalInput.length > 0) {
                    var decimalPlaces = (typeof app !== 'undefined' && app.options && app.options.decimal_places) ? app.options.decimal_places : 2;
                    if (typeof accounting !== 'undefined' && accounting.toFixed) {
                        $totalInput.val(accounting.toFixed(newTotal, decimalPlaces));
                    } else {
                        $totalInput.val(newTotal.toFixed(decimalPlaces));
                    }
                }
            }
            
        };
    }

    // Coupon functionality
    function initCouponSystem() {
        // Wait for jQuery to be available - retry if not loaded
        if (typeof jQuery === 'undefined' || typeof window.jQuery === 'undefined') {
            // Retry after a short delay
            setTimeout(initCouponSystem, 100);
            return;
        }
        
        // Use jQuery safely
        var $ = jQuery;
        
        // Inject coupon code field into invoice/proposal/estimate forms
        function injectCouponField() {
            // Check if we're on invoice/proposal/estimate edit page
            var isInvoicePage = window.location.href.indexOf('/invoices/invoice/') !== -1 || 
                                window.location.href.indexOf('/invoices/invoice') !== -1 ||
                                window.location.href.indexOf('/admin/invoices/invoice') !== -1;
            var isProposalPage = window.location.href.indexOf('/proposals/proposal/') !== -1 || 
                                 window.location.href.indexOf('/proposals/proposal') !== -1 ||
                                 window.location.href.indexOf('/admin/proposals/proposal') !== -1;
            var isEstimatePage = window.location.href.indexOf('/estimates/estimate/') !== -1 || 
                                 window.location.href.indexOf('/estimates/estimate') !== -1 ||
                                 window.location.href.indexOf('/admin/estimates/estimate') !== -1;
            
            if (!isInvoicePage && !isProposalPage && !isEstimatePage) {
                return;
            }
            
            // Determine document type
            var docType = isInvoicePage ? 'invoice' : (isProposalPage ? 'proposal' : 'estimate');
            
            // Find discount area - try multiple selectors
            var $discountArea = $('#discount_area');
            if ($discountArea.length === 0) {
                // Try alternative selectors
                $discountArea = $('tr:has(#discount-total)');
            }
            if ($discountArea.length === 0) {
                // Try finding by text content
                $discountArea = $('tr:has(span:contains("Discount"))');
            }
            if ($discountArea.length === 0) {
                // Last resort: find after subtotal
                $discountArea = $('#subtotal').next('tr');
            }
            if ($discountArea.length === 0) {
                return;
            }
            
            // Check if coupon field already exists
            if ($('#coupon_area').length > 0) {
                return;
            }
            
            // Get current coupon code if editing
            var currentCouponCode = '';
            var currentCouponDiscount = 0;
            try {
                var $couponInput = $('input[name="coupon_code"]');
                if ($couponInput.length > 0) {
                    currentCouponCode = $couponInput.val() || '';
                }
                var $couponDiscountInput = $('input[name="coupon_discount"]');
                if ($couponDiscountInput.length > 0) {
                    currentCouponDiscount = parseFloat($couponDiscountInput.val()) || 0;
                }
            } catch (e) {
            }
            
            // Create coupon row
            var couponHtml = '<tr id="coupon_area">';
            couponHtml += '<td>';
            couponHtml += '<div class="row">';
            couponHtml += '<div class="col-md-7">';
            couponHtml += '<span class="bold tw-text-neutral-700">' + (typeof appLang !== 'undefined' && appLang.coupon_code ? appLang.coupon_code : 'Coupon Code') + ':</span>';
            couponHtml += '</div>';
            couponHtml += '<div class="col-md-5">';
            couponHtml += '<div class="input-group">';
            var enterCouponText = (typeof appLang !== 'undefined' && appLang.enter_coupon_code ? appLang.enter_coupon_code : 'Enter coupon code');
            var applyCouponText = (typeof appLang !== 'undefined' && appLang.apply_coupon ? appLang.apply_coupon : 'Apply');
            couponHtml += '<input type="text" id="coupon_code_input" name="coupon_code" class="form-control" value="' + (currentCouponCode || '') + '" placeholder="' + enterCouponText + '">';
            couponHtml += '<span class="input-group-btn">';
            couponHtml += '<button type="button" id="apply_coupon_btn" class="btn btn-info">' + applyCouponText + '</button>';
            couponHtml += '</span>';
            couponHtml += '</div>';
            couponHtml += '<input type="hidden" id="coupon_discount_input" name="coupon_discount" value="' + currentCouponDiscount + '">';
            couponHtml += '<div id="coupon_message" class="help-block" style="margin-top: 5px;"></div>';
            couponHtml += '</div>';
            couponHtml += '</div>';
            couponHtml += '</td>';
            couponHtml += '<td class="coupon-discount">';
            if (currentCouponDiscount > 0) {
                couponHtml += '<span class="text-success">-' + (typeof format_money !== 'undefined' ? format_money(currentCouponDiscount) : currentCouponDiscount.toFixed(2)) + '</span>';
                couponHtml += ' <button type="button" id="remove_coupon_btn" class="btn btn-xs btn-danger" style="margin-left: 5px;"><i class="fa fa-times"></i></button>';
            }
            couponHtml += '</td>';
            couponHtml += '</tr>';
            
            // Insert after discount area
            $discountArea.after(couponHtml);

            // If editing an existing document, preload saved coupon from DB (so it persists after refresh)
            (function preloadExistingCouponIfAny() {
                try {
                    // Determine document ID
                    var docId = 0;

                    // Try hidden inputs first (some Perfex templates include these)
                    var $docIdInput = $('input[name="invoiceid"], input[name="proposalid"], input[name="estimateid"], input[name="merge_current_invoice"], input[name="merge_current_estimate"], input[name="merge_current_proposal"]');
                    if ($docIdInput.length > 0) {
                        var v = $docIdInput.first().val();
                        docId = v !== '' && v !== null && v !== undefined ? parseInt(v, 10) : 0;
                    }

                    // Fallback: parse URL
                    if (!docId) {
                        var m = (window.location.href || '').match(/\/(invoices|proposals|estimates)\/(invoice|proposal|estimate)\/(\d+)/);
                        if (m && m[3]) {
                            docId = parseInt(m[3], 10) || 0;
                        }
                    }

                    if (!docId) {
                        return;
                    }

                    // If user already typed/applied a coupon on this page load, don't overwrite.
                    var currentCode = ($('#coupon_code_input').val() || '').trim();
                    var currentDiscount = parseFloat($('#coupon_discount_input').val()) || 0;
                    if (currentCode || currentDiscount > 0) {
                        return;
                    }

                    var adminUrl = (typeof admin_url !== 'undefined' && admin_url) ? admin_url : '';
                    if (!adminUrl) {
                        // construct from current URL as fallback
                        var pathParts = (window.location.pathname || '').split('/');
                        var adminIndex = pathParts.indexOf('admin');
                        if (adminIndex !== -1) {
                            adminUrl = window.location.origin + pathParts.slice(0, adminIndex + 1).join('/') + '/';
                        } else {
                            adminUrl = window.location.origin + '/admin/';
                        }
                    }

                    $.ajax({
                        url: adminUrl + 'item_wise_image_upload_discount_coupon_manager/get_coupon_info',
                        type: 'POST',
                        dataType: 'json',
                        data: { rel_id: docId, rel_type: docType },
                        success: function(resp) {
                            if (!resp || resp.success !== true) {
                                return;
                            }
                            var code = (resp.coupon_code || '').toString();
                            var disc = parseFloat(resp.coupon_discount) || 0;

                            if (code) {
                                $('#coupon_code_input').val(code);
                            }
                            if (disc > 0) {
                                $('#coupon_discount_input').val(disc);
                                var discountHtml = '<span class="text-success">-' + (typeof format_money !== 'undefined' ? format_money(disc) : disc.toFixed(2)) + '</span>';
                                discountHtml += ' <button type="button" id="remove_coupon_btn" class="btn btn-xs btn-danger" style="margin-left: 5px;"><i class="fa fa-times"></i></button>';
                                $('.coupon-discount').html(discountHtml);
                            }

                            if (typeof calculate_total === 'function') {
                                calculate_total();
                            }
                        }
                    });
                } catch (e) {
                }
            })();
            
            // Handle apply coupon button
            $('#apply_coupon_btn').on('click', function() {
                var code = $('#coupon_code_input').val().trim().toUpperCase();
                if (!code) {
                    var enterCodeMsg = (typeof appLang !== 'undefined' && appLang.coupon_code_required ? appLang.coupon_code_required : 'Please enter a coupon code');
                    alert(enterCodeMsg);
                    return;
                }
                
                // Get document ID and subtotal
                // For new documents, rel_id can be 0, which is valid
                var docId = 0;
                var $docIdInput = $('input[name="invoiceid"], input[name="proposalid"], input[name="estimateid"]');
                if ($docIdInput.length > 0) {
                    var docIdVal = $docIdInput.val();
                    // Allow 0 for new documents
                    docId = docIdVal !== '' && docIdVal !== null && docIdVal !== undefined ? parseInt(docIdVal) : 0;
                }
                
                // Get subtotal
                var subtotal = 0;
                var $subtotalEl = $('.subtotal');
                if ($subtotalEl.length > 0) {
                    var subtotalText = $subtotalEl.text().trim();
                    subtotalText = subtotalText.replace(/[^0-9.-]/g, '');
                    subtotal = parseFloat(subtotalText) || 0;
                }
                
                // If no subtotal from display, try to calculate from items
                if (subtotal === 0) {
                    var itemTotal = 0;
                    $('.invoice-items-table, .proposal-items-table, .estimate-items-table').find('tbody tr.item').each(function() {
                        var $row = $(this);
                        var qty = parseFloat($row.find('input[name*="[qty]"]').val()) || 0;
                        var rate = parseFloat($row.find('input[name*="[rate]"]').val()) || 0;
                        itemTotal += qty * rate;
                    });
                    subtotal = itemTotal;
                }
                
                // Get admin_url - use global variable or construct from current URL
                var adminUrl = '';
                if (typeof admin_url !== 'undefined' && admin_url) {
                    adminUrl = admin_url;
                } else {
                    // Fallback: construct from current URL
                    var pathParts = window.location.pathname.split('/');
                    var adminIndex = pathParts.indexOf('admin');
                    if (adminIndex !== -1) {
                        adminUrl = window.location.origin + pathParts.slice(0, adminIndex + 1).join('/') + '/';
                    } else {
                        adminUrl = window.location.origin + '/admin/';
                    }
                }
                
                // Validate coupon
                $.ajax({
                    url: adminUrl + 'item_wise_image_upload_discount_coupon_manager/validate_coupon',
                    type: 'POST',
                    data: {
                        code: code,
                        rel_id: docId,
                        rel_type: docType,
                        subtotal: subtotal
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            // Update coupon discount
                            $('#coupon_discount_input').val(response.discount);
                            
                            // Update display
                            var discountHtml = '<span class="text-success">-' + (typeof format_money !== 'undefined' ? format_money(response.discount) : response.discount.toFixed(2)) + '</span>';
                            discountHtml += ' <button type="button" id="remove_coupon_btn" class="btn btn-xs btn-danger" style="margin-left: 5px;"><i class="fa fa-times"></i></button>';
                            $('.coupon-discount').html(discountHtml);
                            
                            // Show success message
                            $('#coupon_message').html('<span class="text-success">' + response.message + '</span>');
                            
                            // Recalculate total - the override already handles coupon discount
                            if (typeof calculate_total === 'function') {
                                calculate_total();
                            }
                            
                            // Handle remove button
                            $('#remove_coupon_btn').on('click', function() {
                                $('#coupon_code_input').val('');
                                $('#coupon_discount_input').val(0);
                                $('.coupon-discount').html('');
                                $('#coupon_message').html('');
                                if (typeof calculate_total === 'function') {
                                    calculate_total();
                                }
                            });
                        } else {
                            $('#coupon_message').html('<span class="text-danger">' + response.message + '</span>');
                            $('#coupon_discount_input').val(0);
                            $('.coupon-discount').html('');
                        }
                    },
                    error: function() {
                        var errorMsg = (typeof appLang !== 'undefined' && appLang.coupon_invalid_code ? appLang.coupon_invalid_code : 'Error validating coupon. Please try again.');
                        $('#coupon_message').html('<span class="text-danger">' + errorMsg + '</span>');
                    }
                });
            });
            
            // Handle remove coupon button if it exists
            $(document).on('click', '#remove_coupon_btn', function() {
                $('#coupon_code_input').val('');
                $('#coupon_discount_input').val(0);
                $('.coupon-discount').html('');
                $('#coupon_message').html('');
                if (typeof calculate_total === 'function') {
                    calculate_total();
                }
            });
        }
        
        // Inject coupon field on page load - wait for admin_url and discount_area to be available
        // Use jQuery.ready or document.ready depending on what's available
        var initCouponField = function() {
            // Wait for discount_area to exist and admin_url to be defined
            var attempts = 0;
            var maxAttempts = 50; // Increased attempts
            var checkReady = setInterval(function() {
                attempts++;
                var $discountArea = $('#discount_area');
                var hasAdminUrl = typeof admin_url !== 'undefined';
                var hasDiscountArea = $discountArea.length > 0;
                
                if ((hasAdminUrl || attempts >= maxAttempts) && (hasDiscountArea || attempts >= maxAttempts)) {
                    clearInterval(checkReady);
                    // Try multiple times to ensure injection
                    setTimeout(injectCouponField, 100);
                    setTimeout(injectCouponField, 300);
                    setTimeout(injectCouponField, 600);
                    setTimeout(injectCouponField, 1000);
                }
            }, 100);
            
            // Also try when window is fully loaded
            $(window).on('load', function() {
                setTimeout(injectCouponField, 500);
            });
        };
        
        // Use jQuery ready if available, otherwise use DOMContentLoaded
        if (typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.ready) {
            jQuery(document).ready(initCouponField);
        } else if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initCouponField);
        } else {
            // DOM already ready
            setTimeout(initCouponField, 100);
        }
    }
    
    // Initialize coupon system when everything is ready
    function startCouponSystem() {
        if (!FEATURES.coupon) {
            return;
        }
        // Wait for jQuery with retry mechanism
        var attempts = 0;
        var maxAttempts = 100; // Try for up to 10 seconds (100 * 100ms)
        
        function checkAndInit() {
            attempts++;
            if (typeof jQuery !== 'undefined' || typeof window.jQuery !== 'undefined') {
                initCouponSystem();
            } else if (attempts < maxAttempts) {
                // Retry after a short delay
                setTimeout(checkAndInit, 100);
            }
        }
        
        checkAndInit();
    }
    
    // Start when DOM is ready or immediately if already ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startCouponSystem);
    } else {
        // DOM is already ready
        startCouponSystem();
    }
    
    // Also try on window load as a fallback
    if (window.addEventListener) {
        window.addEventListener('load', function() {
            setTimeout(startCouponSystem, 500);
        });
    }
    
    // ============================================
    // Item Images Management for Items Page
    // ============================================

    if (!FEATURES.images) {
        return;
    }
    
    // Item Images Management Functions
    var currentItemId = null;
    var uploadedImageIds = [];

    // NOTE: This is for the Items page modal/preview (#item-images-preview).
    // It MUST NOT override the invoice line `loadItemImages(itemId, $container)` above.
    function loadItemImagesForItemsPage(itemId, imagesData) {
        if (typeof(jQuery) == 'undefined') {
            return;
        }
        var $ = jQuery;
        
        currentItemId = itemId;
        var $preview = $('#item-images-preview');
        if ($preview.length === 0) {
            return; // Image section not present
        }
        
        // Clear preview first to prevent duplicates
        $preview.empty();
        uploadedImageIds = [];

        if (imagesData && imagesData.length > 0) {
            // Remove duplicates based on image ID
            var seenIds = {};
            var uniqueImages = imagesData.filter(function(image) {
                if (seenIds[image.id]) {
                    return false; // Duplicate
                }
                seenIds[image.id] = true;
                return true;
            });
            
            uniqueImages.forEach(function(image) {
                addImagePreview(image.id, image.url || image.thumb_url, image.original_name || 'Image');
                uploadedImageIds.push(image.id);
            });
            updateUploadedImageIdsField();
        } else if (itemId) {
            // Prepare data with CSRF token
            var getData = { item_id: itemId };
            
            // Add CSRF token
            if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
                getData[csrfData.token_name] = csrfData.hash;
            } else {
                // Try to get from meta tag or hidden input
                var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
                if ($csrfInput.length > 0) {
                    getData[$csrfInput.attr('name')] = $csrfInput.val();
                }
            }
            
            // Load images via AJAX
            $.ajax({
                url: admin_url + 'item_wise_image_upload_discount_coupon_manager/get_images',
                type: 'POST',
                data: getData,
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.images && response.images.length > 0) {
                        // Remove duplicates before adding
                        var seenIds = {};
                        var uniqueImages = response.images.filter(function(image) {
                            if (seenIds[image.id]) {
                                return false; // Duplicate
                            }
                            seenIds[image.id] = true;
                            return true;
                        });
                        
                        uniqueImages.forEach(function(image) {
                            addImagePreview(image.id, image.thumb_url || image.url, image.original_name || 'Image');
                        });
                        // Update uploadedImageIds with loaded images
                        uploadedImageIds = [];
                        uniqueImages.forEach(function(image) {
                            uploadedImageIds.push(image.id);
                        });
                        updateUploadedImageIdsField();
                    }
                },
                error: function(xhr, status, error) {
                }
            });
        }
    }

    function clearItemImages() {
        if (typeof(jQuery) == 'undefined') {
            return;
        }
        var $ = jQuery;
        
        currentItemId = null;
        uploadedImageIds = [];
        var $preview = $('#item-images-preview');
        if ($preview.length > 0) {
            $preview.empty();
        }
        var $upload = $('#item-images-upload');
        if ($upload.length > 0) {
            $upload.val('');
        }
        updateUploadedImageIdsField();
    }
    
    function updateUploadedImageIdsField() {
        if (typeof(jQuery) == 'undefined') {
            return;
        }
        var $ = jQuery;
        var $field = $('#uploaded_image_ids');
        if ($field.length > 0) {
            $field.val(uploadedImageIds.join(','));
        }
    }

    function addImagePreview(imageId, imageUrl, imageName) {
        if (typeof(jQuery) == 'undefined') {
            return;
        }
        var $ = jQuery;
        
        var $preview = $('#item-images-preview');
        if ($preview.length === 0) {
            return;
        }
        
        // Check if image with this ID already exists to prevent duplicates
        var $existing = $preview.find('.item-image-preview-item[data-image-id="' + imageId + '"]');
        if ($existing.length > 0) {
            return; // Image already exists, don't add again
        }
        
        var $imageDiv = $('<div class="item-image-preview-item" data-image-id="' + imageId + '" style="display: inline-block; margin: 5px; position: relative;">');
        $imageDiv.append('<img src="' + imageUrl + '" alt="' + imageName + '" style="width: 80px; height: 80px; object-fit: cover; border: 1px solid #ddd; border-radius: 4px;">');
        $imageDiv.append('<button type="button" class="btn btn-danger btn-xs remove-image-btn" data-image-id="' + imageId + '" style="position: absolute; top: -5px; right: -5px; padding: 2px 6px;"><i class="fa fa-times"></i></button>');
        $preview.append($imageDiv);
    }

    // Initialize image upload functionality
    function init_item_images_upload() {
        if (typeof(jQuery) == 'undefined') {
            return;
        }
        
        var $ = jQuery;
        
        // Check if image section exists
        if ($('#item-images-section').length === 0) {
            return;
        }
        
        // Use event delegation for dynamically loaded content
        // Trigger file input on button click
        $(document).off('click', '#item-images-upload-btn').on('click', '#item-images-upload-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var $input = $('#item-images-upload');
            
            if ($input.length === 0) {
                alert_float('danger', 'File input not found. Please refresh the page.');
                return;
            }
            
            // Ensure multiple attribute is set before opening file dialog
            if (!$input.attr('multiple')) {
                $input.attr('multiple', 'multiple');
            }
            
            // Ensure accept attribute is set
            if (!$input.attr('accept')) {
                $input.attr('accept', 'image/*');
            }
            
            $input[0].click(); // Use native click instead of jQuery click for better compatibility
        });

        // Handle file selection - bind directly when element exists
        function attachFileChangeHandler() {
            var $fileInput = $('#item-images-upload');
            if ($fileInput.length > 0) {
                // Ensure multiple attribute is set
                if (!$fileInput.attr('multiple')) {
                    $fileInput.attr('multiple', 'multiple');
                }
                // Ensure accept attribute is set
                if (!$fileInput.attr('accept')) {
                    $fileInput.attr('accept', 'image/*');
                }
                
                $fileInput.off('change').on('change', function(e) {
                    e.stopPropagation();
                    var files = this.files;
                    
                    if (!files || files.length === 0) {
                        return;
                    }

                    // Get current item ID (for editing) or use 0 (for new items)
                    var itemId = currentItemId || 0;

                    // Create FormData
                    var formData = new FormData();
                    formData.append('item_id', itemId);
                    formData.append('type', 'item'); // Set type to 'item' for images uploaded from Items page
                    
                    // Append CSRF token - required for Perfex CRM
                    if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
                        formData.append(csrfData.token_name, csrfData.hash);
                    } else {
                        // Try to get from meta tag or hidden input
                        var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
                        if ($csrfInput.length > 0) {
                            formData.append($csrfInput.attr('name'), $csrfInput.val());
                        }
                    }
                    
                    // Process files
                    for (var i = 0; i < files.length; i++) {
                        var file = files[i];
                        formData.append('images[]', file);
                    }

                    // Show loading indicator
                    var $btn = $('#item-images-upload-btn');
                    var originalText = $btn.html();
                    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Uploading ' + files.length + ' image(s)...');

                    // Upload images
                    $.ajax({
                        url: admin_url + 'item_wise_image_upload_discount_coupon_manager/upload',
                        type: 'POST',
                        data: formData,
                        processData: false,
                        contentType: false,
                        dataType: 'json',
                        success: function(response) {
                            if (response.success && response.images) {
                                response.images.forEach(function(image) {
                                    addImagePreview(image.id, image.thumb_url || image.url, image.original_name || 'Image');
                                    uploadedImageIds.push(image.id);
                                });
                                updateUploadedImageIdsField();
                                alert_float('success', response.message || 'Images uploaded successfully');
                            } else {
                                alert_float('danger', response.message || 'Failed to upload images');
                            }
                        },
                        error: function(xhr, status, error) {
                            var errorMsg = 'Failed to upload images';
                            try {
                                var response = JSON.parse(xhr.responseText);
                                if (response.message) {
                                    errorMsg = response.message;
                                }
                            } catch (e) {
                                // Use default error message
                            }
                            alert_float('danger', errorMsg);
                        },
                        complete: function() {
                            $btn.prop('disabled', false).html(originalText);
                            $('#item-images-upload').val('');
                        }
                    });
                });
            }
        }
        
        // Attach handler initially
        attachFileChangeHandler();

        // Handle image removal
        $(document).on('click', '.remove-image-btn', function() {
            var imageId = $(this).data('image-id');
            var $imageDiv = $(this).closest('.item-image-preview-item');

            if (!confirm('Are you sure you want to remove this image?')) {
                return;
            }

            // Prepare data with CSRF token
            var deleteData = { image_id: imageId };
            
            // Add CSRF token
            if (typeof csrfData !== 'undefined' && csrfData && csrfData.token_name && csrfData.hash) {
                deleteData[csrfData.token_name] = csrfData.hash;
            } else {
                // Try to get from meta tag or hidden input
                var $csrfInput = $('input[name*="csrf"], input[name*="token"]').first();
                if ($csrfInput.length > 0) {
                    deleteData[$csrfInput.attr('name')] = $csrfInput.val();
                }
            }
            
            $.ajax({
                url: admin_url + 'item_wise_image_upload_discount_coupon_manager/delete',
                type: 'POST',
                data: deleteData,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Remove from uploadedImageIds array
                        var imageIdNum = parseInt($imageDiv.data('image-id'));
                        uploadedImageIds = uploadedImageIds.filter(function(id) {
                            return id !== imageIdNum;
                        });
                        updateUploadedImageIdsField();
                        $imageDiv.remove();
                        alert_float('success', response.message || 'Image removed successfully');
                    } else {
                        alert_float('danger', response.message || 'Failed to remove image');
                    }
                },
                error: function() {
                    alert_float('danger', 'Failed to remove image');
                }
            });
        });

        // Clear images when modal is closed
        $('#sales_item_modal').on('hidden.bs.modal', function() {
            clearItemImages();
            // Reset tracking variables
            if (typeof imagesLoadedForItem !== 'undefined') {
                imagesLoadedForItem = {};
            }
            if (typeof requestGetJSONImagesLoaded !== 'undefined') {
                requestGetJSONImagesLoaded = {};
            }
        });
        
        // Re-initialize when modal is shown (for dynamically loaded content)
        $("body").on('shown.bs.modal', '#sales_item_modal', function(event) {
            // Re-check if image section exists and re-attach handlers if needed
            if ($('#item-images-section').length > 0) {
                // Ensure file input has multiple attribute
                var $fileInput = $('#item-images-upload');
                if ($fileInput.length > 0) {
                    if (!$fileInput.attr('multiple')) {
                        $fileInput.attr('multiple', 'multiple');
                    }
                    if (!$fileInput.attr('accept')) {
                        $fileInput.attr('accept', 'image/*');
                    }
                }
                
                // Re-attach file change handler
                attachFileChangeHandler();
                
                // Re-attach button click handler if button exists
                if ($('#item-images-upload-btn').length > 0) {
                    $('#item-images-upload-btn').off('click').on('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        var $input = $('#item-images-upload');
                        
                        if ($input.length === 0) {
                            return;
                        }
                        
                        // Double-check multiple attribute before clicking
                        if (!$input.attr('multiple')) {
                            $input.attr('multiple', 'multiple');
                        }
                        
                        // Use native click for better compatibility
                        $input[0].click();
                    });
                }
            }
        });
        
        // Hook into the item get response to load images
        // Intercept requestGetJSON calls for get_item_by_id
        if (typeof requestGetJSON !== 'undefined') {
            var originalRequestGetJSON = requestGetJSON;
            window.requestGetJSON = function(url) {
                var deferred = jQuery.Deferred();
                var promise = originalRequestGetJSON(url);
                
                promise.done(function(response) {
                    if (url && url.indexOf('invoice_items/get_item_by_id') !== -1) {
                        var itemId = response.itemid || response.id;
                        if (itemId) {
                            if (response.images && response.images.length > 0) {
                                // Images provided in response
                                loadItemImagesForItemsPage(itemId, response.images);
                                uploadedImageIds = [];
                                response.images.forEach(function(image) {
                                    uploadedImageIds.push(image.id);
                                });
                                updateUploadedImageIdsField();
                            } else {
                                // No images in response, load via AJAX
                                loadItemImagesForItemsPage(itemId);
                            }
                        }
                    }
                    deferred.resolve(response);
                });
                
                promise.fail(function() {
                    deferred.reject.apply(deferred, arguments);
                });
                
                return deferred.promise();
            };
        }
        
        // Also hook into direct AJAX calls - but only if images weren't already loaded
        var imagesLoadedForItem = {}; // Track which items have had images loaded
        $(document).ajaxSuccess(function(event, xhr, settings) {
            if (settings.url && settings.url.indexOf('invoice_items/get_item_by_id') !== -1) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    var itemId = response.itemid || response.id;
                    if (itemId) {
                        // Only load images once per item per modal open
                        var loadKey = 'item_' + itemId + '_' + Date.now();
                        if (response.images && response.images.length > 0) {
                            // Images provided in response - load them
                            if (!imagesLoadedForItem[itemId]) {
                                loadItemImagesForItemsPage(itemId, response.images);
                                imagesLoadedForItem[itemId] = true;
                            }
                        } else {
                            // No images in response, load via AJAX only if not already loaded
                            if (!imagesLoadedForItem[itemId]) {
                                setTimeout(function() {
                                    loadItemImagesForItemsPage(itemId);
                                    imagesLoadedForItem[itemId] = true;
                                }, 100);
                            }
                        }
                    }
                } catch (e) {
                    // Not JSON response, ignore
                }
            }
        });
        
        // Clear the loaded tracking when modal is closed
        $('#sales_item_modal').on('hidden.bs.modal', function() {
            imagesLoadedForItem = {};
        });
    }
    
    // Initialize when jQuery is available
    if (typeof(jQuery) != 'undefined') {
        jQuery(document).ready(function() {
            init_item_images_upload();
        });
    } else {
        window.addEventListener('load', function() {
            var initImagesInterval = setInterval(function() {
                if (typeof(jQuery) != 'undefined') {
                    jQuery(document).ready(function() {
                        init_item_images_upload();
                    });
                    clearInterval(initImagesInterval);
                }
            }, 1000);
        });
    }
})();




<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Item Wise Image Upload Discount Coupon Manager
Description: Add discount and image upload functionality to item lines in invoices, proposals, and estimates
Version: 2.0.0
Author: DevzoneIT
Author URI: https://codecanyon.net/user/devzoneit
Requires at least: 2.3.2
*/

define('ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME', 'item_wise_image_upload_discount_coupon_manager');

$CI = &get_instance();
$CI = &get_instance();
$CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/license');

module_license_register(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME);

hooks()->add_action('admin_init', 'item_wise_image_upload_discount_coupon_manager_init_menu_items');
hooks()->add_action('admin_init', 'item_wise_image_upload_discount_coupon_manager_add_settings_section');

/**
 * Add scripts and styles for image upload
 */
hooks()->add_action('app_admin_head', 'item_wise_image_upload_discount_coupon_manager_admin_head');
hooks()->add_action('app_admin_footer', 'item_wise_image_upload_discount_coupon_manager_admin_footer');

/**
 * Extend App_items_table class to add images to items
 */
hooks()->add_filter('items_table_class', 'item_wise_image_upload_discount_coupon_manager_extend_items_table', 10, 4);

/**
 * Add JavaScript to inject images in HTML view pages
 */
hooks()->add_action('app_admin_footer', 'item_wise_image_upload_discount_coupon_manager_view_page_scripts');
hooks()->add_action('before_client_area_footer', 'item_wise_image_upload_discount_coupon_manager_view_page_scripts');

/**
 * Load the module helper
 */
$CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');

/**
 * Update .htaccess files to allow image access (run once on module load)
 */
function Item_wise_image_upload_discount_coupon_manager_update_htaccess() {
    $upload_path = FCPATH . 'uploads/item_line_images/';
    $thumbs_path = $upload_path . 'thumbs/';
    
    // .htaccess content that allows images but blocks scripts
    $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
    $htaccess_content .= "    Order allow,deny\n";
    $htaccess_content .= "    Allow from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    Order deny,allow\n";
    $htaccess_content .= "    Deny from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    
    // Update .htaccess files (works on both Windows and Linux when using Apache)
    // Update main upload directory .htaccess
    if (is_dir($upload_path)) {
        $upload_htaccess = $upload_path . '.htaccess';
        // Check if .htaccess exists and if it has the old "deny from all" content
        if (file_exists($upload_htaccess)) {
            $current_content = file_get_contents($upload_htaccess);
            // Update if it's the old restrictive version
            if (trim($current_content) === 'deny from all' || strpos($current_content, 'deny from all') !== false) {
                file_put_contents($upload_htaccess, $htaccess_content);
            }
        } else {
            file_put_contents($upload_htaccess, $htaccess_content);
        }
    }
    
    // Update thumbs directory .htaccess
    if (is_dir($thumbs_path)) {
        $thumbs_htaccess = $thumbs_path . '.htaccess';
        if (file_exists($thumbs_htaccess)) {
            $current_content = file_get_contents($thumbs_htaccess);
            // Update if it's the old restrictive version
            if (trim($current_content) === 'deny from all' || strpos($current_content, 'deny from all') !== false) {
                file_put_contents($thumbs_htaccess, $htaccess_content);
            }
        } else {
            file_put_contents($thumbs_htaccess, $htaccess_content);
        }
    }
}

// Update .htaccess files on admin init (only once per page load)
hooks()->add_action('admin_init', 'item_wise_image_upload_discount_coupon_manager_update_htaccess', 1);

/**
 * Register activation module hook
 */
register_activation_hook(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, 'item_wise_image_upload_discount_coupon_manager_activation_hook');

function Item_wise_image_upload_discount_coupon_manager_activation_hook()
{
    try {
        require_once(__DIR__ . '/install.php');
    } catch (Throwable $e) {
        log_activity('Item Line Discount and Image Module: activation install failed - ' . $e->getMessage());
    }
}

/**
 * Register language files
 */
register_language_files(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, [ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME]);

/**
 * Add admin head scripts and styles
 */
function Item_wise_image_upload_discount_coupon_manager_admin_head()
{
    $CI = &get_instance();
    // Admin area only; always load to avoid segment mismatches (e.g. admin/invoices/invoice)
    echo '<link rel="stylesheet" href="' . module_dir_url(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, 'assets/css/item_wise_image_upload_discount_coupon_manager.css') . '">';

    // Feature toggles (server-side) - hide UI elements when disabled.
    if (function_exists('get_option')) {
        $enable_coupon = get_option('item_wise_image_upload_discount_coupon_manager_enable_coupon');
        $enable_discount = get_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount');
        $enable_images = get_option('item_wise_image_upload_discount_coupon_manager_enable_item_images');

        // Default enabled when option not set
        $enable_coupon = ($enable_coupon === '' || $enable_coupon === null) ? '1' : $enable_coupon;
        $enable_discount = ($enable_discount === '' || $enable_discount === null) ? '1' : $enable_discount;
        $enable_images = ($enable_images === '' || $enable_images === null) ? '1' : $enable_images;

        $css = '';
        if ((string) $enable_coupon !== '1') {
            $css .= "#coupon_area{display:none !important;}\n";
        }
        if ((string) $enable_discount !== '1') {
            $css .= "th.item-discount-header, td.item-discount-cell{display:none !important;}\n";
        }
        if ((string) $enable_images !== '1') {
            $css .= ".item-image-upload-wrapper, td.item-image-cell, #item-images-section{display:none !important;}\n";
        }

        if ($css !== '') {
            echo "<style>\n" . $css . "</style>";
        }
    }
}

/**
 * Add admin footer scripts
 */
function Item_wise_image_upload_discount_coupon_manager_admin_footer()
{
    $CI = &get_instance();
    // Admin area only; always load to ensure the column is injected
    $enable_coupon = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_coupon') : '1';
    $enable_discount = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount') : '1';
    $enable_images = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_images') : '1';

    // Default enabled when option not set
    $enable_coupon = ($enable_coupon === '' || $enable_coupon === null) ? '1' : $enable_coupon;
    $enable_discount = ($enable_discount === '' || $enable_discount === null) ? '1' : $enable_discount;
    $enable_images = ($enable_images === '' || $enable_images === null) ? '1' : $enable_images;

    echo '<script>
    window.Item_wise_image_upload_discount_coupon_manager_features = {
        coupon: ' . (((string) $enable_coupon === '1') ? 'true' : 'false') . ',
        discount: ' . (((string) $enable_discount === '1') ? 'true' : 'false') . ',
        images: ' . (((string) $enable_images === '1') ? 'true' : 'false') . '
    };
    </script>';
    // Cache buster to ensure browsers pick up JS changes immediately
    $Item_wise_image_upload_discount_coupon_manager_js_ver = time();
    if (function_exists('module_dir_path')) {
        $Item_wise_image_upload_discount_coupon_manager_js_path = module_dir_path(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, 'assets/js/item_wise_image_upload_discount_coupon_manager.js');
        $mtime = @filemtime($Item_wise_image_upload_discount_coupon_manager_js_path);
        if ($mtime) {
            $Item_wise_image_upload_discount_coupon_manager_js_ver = $mtime;
        }
    }
    echo '<script src="' . module_dir_url(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, 'assets/js/item_wise_image_upload_discount_coupon_manager.js?v=' . $Item_wise_image_upload_discount_coupon_manager_js_ver) . '"></script>';
}

/**
 * Handle image upload after invoice/proposal/estimate is saved
 * Hook into the save process to handle item images
 * Also remove item_image fields from POST data before core processing
 */
hooks()->add_filter('before_invoice_added', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');
hooks()->add_filter('before_invoice_updated', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');
hooks()->add_filter('before_create_proposal', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');
hooks()->add_filter('before_proposal_updated', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');
hooks()->add_filter('before_estimate_added', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');
hooks()->add_filter('before_estimate_updated', 'item_wise_image_upload_discount_coupon_manager_clean_item_data');

hooks()->add_action('invoice_updated', 'item_wise_image_upload_discount_coupon_manager_handle_invoice_items');
hooks()->add_action('after_invoice_added', 'item_wise_image_upload_discount_coupon_manager_handle_invoice_items');
hooks()->add_action('after_proposal_updated', 'item_wise_image_upload_discount_coupon_manager_handle_proposal_items');
hooks()->add_action('proposal_created', 'item_wise_image_upload_discount_coupon_manager_handle_proposal_items');
hooks()->add_action('estimate_updated', 'item_wise_image_upload_discount_coupon_manager_handle_estimate_items');
hooks()->add_action('after_estimate_added', 'item_wise_image_upload_discount_coupon_manager_handle_estimate_items');

/**
 * Clean item_image fields from item data before core processing
 * This prevents arrays from being passed to database operations
 */
function Item_wise_image_upload_discount_coupon_manager_clean_item_data($hook_data)
{
    $sanitize_items = function (&$items) {
        foreach ($items as &$item) {
            if (!is_array($item)) {
                continue;
            }

            unset($item['item_image'], $item['item_image_existing'], $item['item_image_remove']);
            // Remove template-row preview-only fields (old cached JS may still submit them)
            unset(
                $item['item_line_discount_percent_preview'],
                $item['item_line_discount_total_preview'],
                $item['item_line_discount_type_preview']
            );

            // Keep discount fields - they will be saved to database
            if (isset($item['discount'])) {
                $item['discount'] = number_format((float) $item['discount'], get_decimal_places(), '.', '');
            }
            // Keep discount_percent, discount_total, and discount_type fields
            if (isset($item['discount_percent'])) {
                $item['discount_percent'] = number_format((float) $item['discount_percent'], get_decimal_places(), '.', '');
            }
            if (isset($item['discount_total'])) {
                $item['discount_total'] = number_format((float) $item['discount_total'], get_decimal_places(), '.', '');
            }
        }
        unset($item);
    };

    if (isset($hook_data['data']['newitems']) && is_array($hook_data['data']['newitems'])) {
        $sanitize_items($hook_data['data']['newitems']);
    }

    if (isset($hook_data['data']['items']) && is_array($hook_data['data']['items'])) {
        $sanitize_items($hook_data['data']['items']);
    }

    if (isset($hook_data['newitems']) && is_array($hook_data['newitems'])) {
        $sanitize_items($hook_data['newitems']);
    }

    if (isset($hook_data['items']) && is_array($hook_data['items'])) {
        $sanitize_items($hook_data['items']);
    }
    
    return $hook_data;
}

function Item_wise_image_upload_discount_coupon_manager_handle_invoice_items($invoice_id)
{
    // Handle both array (from invoice_updated hook) and integer (from after_invoice_added hook)
    if (is_array($invoice_id) && isset($invoice_id['id'])) {
        $invoice_id = $invoice_id['id'];
    }
    Item_wise_image_upload_discount_coupon_manager_process_items('invoice', $invoice_id);
}

function Item_wise_image_upload_discount_coupon_manager_handle_proposal_items($proposal_id)
{
    // Handle both array (from proposal_updated hook) and integer (from proposal_created hook)
    if (is_array($proposal_id) && isset($proposal_id['id'])) {
        $proposal_id = $proposal_id['id'];
    }
    Item_wise_image_upload_discount_coupon_manager_process_items('proposal', $proposal_id);
}

function Item_wise_image_upload_discount_coupon_manager_handle_estimate_items($estimate_id)
{
    // Handle both array (from estimate_updated hook) and integer (from after_estimate_added hook)
    if (is_array($estimate_id) && isset($estimate_id['id'])) {
        $estimate_id = $estimate_id['id'];
    }
    Item_wise_image_upload_discount_coupon_manager_process_items('estimate', $estimate_id);
}

/**
 * Handle images for items in Items management page
 */
hooks()->add_action('item_created', 'item_wise_image_upload_discount_coupon_manager_link_item_images');
hooks()->add_action('after_item_updated', 'item_wise_image_upload_discount_coupon_manager_link_item_images_after_update');

/**
 * Inject image upload section into item modal
 */
hooks()->add_action('before_invoice_item_modal_form_close', 'item_wise_image_upload_discount_coupon_manager_inject_image_section');

/**
 * Add images to get_item_by_id response
 */
hooks()->add_filter('before_invoice_item_get_by_id_response', 'item_wise_image_upload_discount_coupon_manager_add_images_to_item_response');

/**
 * Clean uploaded_image_ids from POST data before processing
 * This prevents database errors when saving items
 */
hooks()->add_filter('before_item_created', 'item_wise_image_upload_discount_coupon_manager_clean_uploaded_image_ids');
hooks()->add_filter('before_update_item', 'item_wise_image_upload_discount_coupon_manager_clean_uploaded_image_ids');

/**
 * Handle discount field saving for items
 */
hooks()->add_filter('before_invoice_added', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');
hooks()->add_filter('before_invoice_updated', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');
hooks()->add_filter('before_create_proposal', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');
hooks()->add_filter('before_proposal_updated', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');
hooks()->add_filter('before_estimate_added', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');
hooks()->add_filter('before_estimate_updated', 'item_wise_image_upload_discount_coupon_manager_save_item_discounts');

/**
 * Save coupon data when invoice/proposal/estimate is saved
 */
hooks()->add_action('after_invoice_added', 'item_wise_image_upload_discount_coupon_manager_save_coupon');
hooks()->add_action('invoice_updated', 'item_wise_image_upload_discount_coupon_manager_save_coupon');
hooks()->add_action('proposal_created', 'item_wise_image_upload_discount_coupon_manager_save_coupon');
hooks()->add_action('after_proposal_updated', 'item_wise_image_upload_discount_coupon_manager_save_coupon');
hooks()->add_action('after_estimate_added', 'item_wise_image_upload_discount_coupon_manager_save_coupon');
hooks()->add_action('estimate_updated', 'item_wise_image_upload_discount_coupon_manager_save_coupon');

function Item_wise_image_upload_discount_coupon_manager_save_coupon($id)
{
    $CI = &get_instance();
    $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
    
    // Handle both array (from updated hooks) and integer (from added hooks)
    if (is_array($id) && isset($id['id'])) {
        $id = $id['id'];
    }
    $id = (int)$id;
    
    if ($id <= 0) {
        return;
    }
    
    // Determine document type from POST or URI
    $rel_type = null;
    if (isset($_POST['rel_type'])) {
        $rel_type = $_POST['rel_type'];
    } else {
        // CodeIgniter's uri_string() usually does NOT start with a slash (e.g. "admin/invoices/invoice/55")
        // so we must match without assuming leading "/".
        $uri = trim((string) $CI->uri->uri_string(), '/');
        if (strpos($uri, 'invoices/') !== false) {
            $rel_type = 'invoice';
        } elseif (strpos($uri, 'proposals/') !== false) {
            $rel_type = 'proposal';
        } elseif (strpos($uri, 'estimates/') !== false) {
            $rel_type = 'estimate';
        }
    }
    
    if (!$rel_type) {
        return;
    }
    
    // Get coupon code and discount from POST
    $coupon_code = isset($_POST['coupon_code']) ? trim(strtoupper($_POST['coupon_code'])) : null;
    $coupon_discount = isset($_POST['coupon_discount']) ? (float)$_POST['coupon_discount'] : 0;
    
    $table_name = db_prefix() . $rel_type . 's';
    
    // Check if coupon_code column exists in the table
    $column_exists = false;
    try {
        $columns = $CI->db->list_fields($table_name);
        if (is_array($columns)) {
            $column_exists = in_array('coupon_code', $columns);
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error checking columns in ' . $rel_type . 's - ' . $e->getMessage());
    }
    
    if (!$column_exists) {
        // Column doesn't exist, try to add it
        try {
            $decimal_places = get_decimal_places();
            $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($table_name) . "`
                ADD COLUMN `coupon_code` varchar(50) DEFAULT NULL AFTER `discount_total`;");
            $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($table_name) . "`
                ADD COLUMN `coupon_discount` decimal(15," . $decimal_places . ") DEFAULT 0.00 AFTER `coupon_code`;");
            log_activity('Item Line Discount and Image Module: Added coupon_code and coupon_discount columns to ' . $rel_type . 's table');
            $column_exists = true;
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image Module: Error adding coupon columns to ' . $rel_type . 's - ' . $e->getMessage());
            // If we can't add the column, just return without saving coupon data
            return;
        }
    }
    
    // If coupon code is provided, validate and apply it
    if (!empty($coupon_code)) {
        // Get subtotal from POST or calculate from items
        $subtotal = isset($_POST['subtotal']) ? (float)$_POST['subtotal'] : 0;
        
        // If subtotal is 0, try to get from the document
        if ($subtotal == 0) {
            $CI->db->select('subtotal');
            $CI->db->where('id', $id);
            $doc = $CI->db->get($table_name)->row();
            if ($doc) {
                $subtotal = (float)$doc->subtotal;
            }
        }
        
        // Validate coupon first
        $validation = validate_coupon($coupon_code, $subtotal);
        
        if ($validation['valid']) {
            // Calculate discount
            $coupon = $validation['coupon'];
            $discount_amount = calculate_coupon_discount($coupon, $subtotal);
            
            // Update document with coupon info (only if column exists)
            if ($column_exists) {
                $CI->db->where('id', $id);
                $CI->db->update($table_name, [
                    'coupon_code' => $coupon['code'],
                    'coupon_discount' => $discount_amount
                ]);
            }
            
            // Record usage only if document already exists (not a new one)
            $CI->db->where('id', $id);
            $existing = $CI->db->get($table_name)->row();
            if ($existing) {
                // Check if coupon was already applied to this document
                $usage_table = db_prefix() . 'item_line_coupon_usage';
                $CI->db->where('coupon_id', $coupon['id']);
                $CI->db->where('rel_id', $id);
                $CI->db->where('rel_type', $rel_type);
                $existing_usage = $CI->db->get($usage_table)->row();
                
                if (!$existing_usage) {
                    // Record usage
                    $CI->db->insert($usage_table, [
                        'coupon_id' => $coupon['id'],
                        'rel_id' => $id,
                        'rel_type' => $rel_type,
                        'discount_amount' => $discount_amount,
                        'used_by' => get_staff_user_id() ?: null,
                        'date_used' => date('Y-m-d H:i:s')
                    ]);
                    
                    // Increment used count
                    $coupons_table = db_prefix() . 'item_line_coupons';
                    $CI->db->where('id', $coupon['id']);
                    $CI->db->set('used_count', 'used_count + 1', false);
                    $CI->db->update($coupons_table);
                }
            }
        } else {
            // Invalid coupon, clear fields (only if column exists)
            if ($column_exists) {
                $CI->db->where('id', $id);
                $CI->db->update($table_name, [
                    'coupon_code' => null,
                    'coupon_discount' => 0
                ]);
            }
            log_activity('Item Line Discount and Image: Invalid coupon ' . $coupon_code . ' - ' . $validation['message']);
        }
    } else {
        // No coupon code, clear coupon fields (only if column exists)
        if ($column_exists) {
            $CI->db->where('id', $id);
            $CI->db->update($table_name, [
                'coupon_code' => null,
                'coupon_discount' => 0
            ]);
        }
    }
}

function Item_wise_image_upload_discount_coupon_manager_save_item_discounts($hook_data)
{
    $CI = &get_instance();
    
    $normalize_discount_from_posted_item = function (array $item) {
        $decimal_places = get_decimal_places();

        $discount_type = isset($item['discount_type']) && in_array($item['discount_type'], ['percent', 'fixed'], true)
            ? $item['discount_type']
            : null;

        // Accept "0"/0 as valid (empty('0') === true) so users can remove discounts.
        $has_percent = array_key_exists('discount_percent', $item);
        $has_total   = array_key_exists('discount_total', $item);
        $has_legacy  = array_key_exists('discount', $item);

        // Determine type if not explicitly posted
        if ($discount_type === null) {
            // If fixed amount field exists and percent doesn't, infer fixed; otherwise default to percent.
            $discount_type = ($has_total && !$has_percent) ? 'fixed' : 'percent';
        }

        $raw = 0;
        if ($discount_type === 'fixed') {
            if ($has_total) {
                $raw = (float) $item['discount_total'];
            } elseif ($has_percent) {
                $raw = (float) $item['discount_percent'];
                $discount_type = 'percent';
            } elseif ($has_legacy) {
                $raw = (float) $item['discount'];
            }
        } else { // percent
            if ($has_percent) {
                $raw = (float) $item['discount_percent'];
            } elseif ($has_total) {
                $raw = (float) $item['discount_total'];
                $discount_type = 'fixed';
            } elseif ($has_legacy) {
                $raw = (float) $item['discount'];
            }
        }

        return [
            'discount' => number_format((float) $raw, $decimal_places, '.', ''),
            'discount_type' => $discount_type,
            'touched' => ($has_percent || $has_total || $has_legacy || array_key_exists('discount_type', $item)),
        ];
    };

    /**
     * PERFEX HOOK SHAPES (important):
     * - before_invoice_added:   ['data' => ..., 'items' => <newitems>]
     * - before_invoice_updated: ['data' => ..., 'items' => <existing>, 'newitems' => <new>, ...]  (deprecated filter)
     * - proposals/estimates have similar shapes.
     *
     * Therefore we must support both top-level keys AND legacy nested data keys.
     */

    // Collect possible "new items" arrays by reference
    $new_items_refs = [];
    if (isset($hook_data['items']) && is_array($hook_data['items']) && !isset($hook_data['newitems'])) {
        // invoice_added uses 'items' to mean "new items"
        $new_items_refs[] =& $hook_data['items'];
    }
    if (isset($hook_data['newitems']) && is_array($hook_data['newitems'])) {
        $new_items_refs[] =& $hook_data['newitems'];
    }
    if (isset($hook_data['data']['newitems']) && is_array($hook_data['data']['newitems'])) {
        $new_items_refs[] =& $hook_data['data']['newitems'];
    }

    foreach ($new_items_refs as &$newitems_ref) {
        foreach ($newitems_ref as $index => &$item) {
            if (!is_array($item)) {
                continue;
            }
            $norm = $normalize_discount_from_posted_item($item);
            if ($norm['touched']) {
                // Keep compatibility: store in canonical fields too.
                $item['discount'] = $norm['discount'];
                $item['discount_type'] = $norm['discount_type'];
            }
        }
        unset($item);
    }
    unset($newitems_ref);
    
    // Process existing items
    $existing_items_refs = [];
    if (isset($hook_data['items']) && is_array($hook_data['items']) && isset($hook_data['newitems'])) {
        // invoice_updated uses 'items' to mean "existing items"
        $existing_items_refs[] =& $hook_data['items'];
    }
    if (isset($hook_data['data']['items']) && is_array($hook_data['data']['items'])) {
        $existing_items_refs[] =& $hook_data['data']['items'];
    }

    foreach ($existing_items_refs as &$items_ref) {
        foreach ($items_ref as $index => &$item) {
            if (!is_array($item) || !isset($item['itemid'])) {
                continue;
            }

            $item_id = (int) $item['itemid']; // Perfex posts tblitemable.id here for existing line items
            if ($item_id <= 0) {
                continue;
            }

            $norm = $normalize_discount_from_posted_item($item);
            if (!$norm['touched']) {
                continue;
            }

            // Always update even when discount becomes 0 (remove discount).
            $update_data = [
                'discount' => $norm['discount'],
                'discount_type' => $norm['discount_type'],
            ];

            $CI->db->where('id', $item_id);
            $CI->db->update(db_prefix() . 'itemable', $update_data);
        }
        unset($item);
    }
    unset($items_ref);
    
    return $hook_data;
}

/**
 * Link images to item after item is created (for Items management page)
 * @param int $item_id Item ID
 */
if (!function_exists('item_wise_image_upload_discount_coupon_manager_link_item_images')) {
function Item_wise_image_upload_discount_coupon_manager_link_item_images($item_id)
{
    $CI = &get_instance();
    $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
    
    $item_id = (int)$item_id;
    if ($item_id <= 0) {
        return;
    }
    
    // Check if uploaded_image_ids was posted (from form submission)
    $uploaded_image_ids = '';
    if (isset($_POST['uploaded_image_ids']) && !empty($_POST['uploaded_image_ids'])) {
        $uploaded_image_ids = $_POST['uploaded_image_ids'];
        Item_wise_image_upload_discount_coupon_manager_link_item_images_by_ids($item_id, $uploaded_image_ids);
        return; // If specific IDs provided, use them and return
    }
    
    // Otherwise, use the original logic to link recent unlinked images
    $table_name = db_prefix() . 'item_line_images';
    
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            return;
        }
        
        $user_id = get_staff_user_id();
        $CI->db->reset_query();
        $CI->db->where('item_id', 0);
        $CI->db->where('date_created >=', date('Y-m-d H:i:s', time() - 120)); // Last 2 minutes
        if ($user_id) {
            $CI->db->where('created_by', $user_id);
        }
        $CI->db->order_by('date_created', 'ASC');
        $CI->db->order_by('display_order', 'ASC');
        $unlinked_images = $CI->db->get($table_name)->result_array();
        
        if (!empty($unlinked_images)) {
            // Link all unlinked images to this item
            foreach ($unlinked_images as $image) {
                $CI->db->reset_query();
                $CI->db->where('id', $image['id']);
                $update_data = ['item_id' => $item_id];
                // Update type to 'item' if column exists (for images uploaded from Items page)
                $columns = $CI->db->list_fields($table_name);
                if (is_array($columns) && in_array('type', $columns)) {
                    $update_data['type'] = 'item';
                }
                $CI->db->update($table_name, $update_data);
            }
            log_activity('Item Line Discount and Image: Linked ' . count($unlinked_images) . ' images to item ID ' . $item_id);
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image: Error linking images to item - ' . $e->getMessage());
    }
}
}

/**
 * Link images to item after item is updated (for Items management page)
 * This handles the case where images were uploaded before the item was saved
 * @param array $hook_data Hook data containing item ID
 */
function Item_wise_image_upload_discount_coupon_manager_link_item_images_after_update($hook_data)
{
    if (!isset($hook_data['id'])) {
        return;
    }
    
    $item_id = (int)$hook_data['id'];
    if ($item_id <= 0) {
        return;
    }
    
    // Same logic as item_created - link recent unlinked images
    Item_wise_image_upload_discount_coupon_manager_link_item_images($item_id);
}

/**
 * Inject image upload section into item modal
 */
function Item_wise_image_upload_discount_coupon_manager_inject_image_section()
{
    $CI = &get_instance();
    $view_path = module_dir_path(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME) . 'views/item_images_section.php';
    if (file_exists($view_path)) {
        $CI->load->view('item_wise_image_upload_discount_coupon_manager/item_images_section');
    }
}

/**
 * Add images to item response when getting item by ID
 * @param object $item Item object
 * @return object Modified item object
 */
function Item_wise_image_upload_discount_coupon_manager_add_images_to_item_response($item)
{
    if (!$item) {
        return $item;
    }
    
    $CI = &get_instance();
    $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
    
    // Get item ID from itemid or id property
    $item_id = isset($item->itemid) ? $item->itemid : (isset($item->id) ? $item->id : 0);
    
    if ($item_id <= 0) {
        return $item;
    }
    
    // Determine type based on context - for item modal, always use 'item' type
    $type = 'item';
    
    $images = get_item_line_images($item_id, $type);
    $item->images = [];
    
    if (!empty($images) && is_array($images)) {
        foreach ($images as $img) {
            $item->images[] = [
                'id' => $img['id'],
                'url' => get_item_line_image_url($img),
                'thumb_url' => get_item_line_image_url($img, true),
                'original_name' => isset($img['original_name']) ? $img['original_name'] : '',
            ];
        }
    }
    
    return $item;
}

/**
 * Clean uploaded_image_ids from POST data before item is saved
 * This prevents the field from being saved to the database
 * @param array $data Item data
 * @return array Cleaned data
 */
function Item_wise_image_upload_discount_coupon_manager_clean_uploaded_image_ids($data)
{
    // Remove uploaded_image_ids from data (it's not a database field)
    // The module hooks will handle linking the images after the item is saved
    if (isset($data['uploaded_image_ids'])) {
        unset($data['uploaded_image_ids']);
    }
    return $data;
}

/**
 * Link images to item by IDs
 */
function Item_wise_image_upload_discount_coupon_manager_link_item_images_by_ids($item_id, $image_ids)
{
    $CI = &get_instance();
    $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
    
    $item_id = (int)$item_id;
    if ($item_id <= 0 || empty($image_ids)) {
        return;
    }
    
    $table_name = db_prefix() . 'item_line_images';
    
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            return;
        }
        
        $user_id = get_staff_user_id();
        $image_id_array = array_filter(array_map('intval', explode(',', $image_ids)));
        
        if (!empty($image_id_array)) {
            $CI->db->where_in('id', $image_id_array);
            $CI->db->where('item_id', 0); // Only link unlinked images
            if ($user_id) {
                $CI->db->where('created_by', $user_id);
            }
            $update_data = ['item_id' => $item_id];
            // Update type to 'item' if column exists (for images uploaded from Items page)
            $columns = $CI->db->list_fields($table_name);
            if (is_array($columns) && in_array('type', $columns)) {
                $update_data['type'] = 'item';
            }
            $CI->db->update($table_name, $update_data);
            log_activity('Item Images: Linked ' . $CI->db->affected_rows() . ' specific images to item ID ' . $item_id);
        }
    } catch (Exception $e) {
        log_activity('Item Images: Error linking images to item - ' . $e->getMessage());
    }
}

function Item_wise_image_upload_discount_coupon_manager_process_items($type, $rel_id)
{
    $CI = &get_instance();
    $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
    
    // Ensure $rel_id is an integer, not an array
    if (is_array($rel_id)) {
        if (isset($rel_id['id'])) {
            $rel_id = (int)$rel_id['id'];
        } else {
            // If array doesn't have 'id', try to get first value or return early
            log_activity('Item Line Discount and Image: Invalid rel_id array structure for ' . $type);
            return;
        }
    } else {
        $rel_id = (int)$rel_id;
    }
    
    // Validate rel_id is a positive integer
    if ($rel_id <= 0) {
        log_activity('Item Line Discount and Image: Invalid rel_id (' . $rel_id . ') for ' . $type);
        return;
    }
    
    // Save discounts and link images for new items
    if (isset($_POST['newitems']) && is_array($_POST['newitems'])) {
        $CI->db->reset_query();
        $CI->db->where('rel_id', $rel_id);
        $CI->db->where('rel_type', $type);
        $CI->db->order_by('item_order', 'ASC');
        $new_items = $CI->db->get(db_prefix() . 'itemable')->result_array();

        // Build a reliable map: posted newitems[*][order] -> tblitemable.item_order -> tblitemable.id
        // Index-based mapping is fragile when rows are added/removed/reordered.
        $itemableIdByOrder = [];
        if (is_array($new_items)) {
            foreach ($new_items as $ni) {
                $ord = isset($ni['item_order']) ? (int) $ni['item_order'] : 0;
                $iid = isset($ni['id']) ? (int) $ni['id'] : 0;
                if ($ord > 0 && $iid > 0 && !isset($itemableIdByOrder[$ord])) {
                    $itemableIdByOrder[$ord] = $iid;
                }
            }
        }

        $fallback_index = 0;
        foreach ($_POST['newitems'] as $post_index => $post_item) {
            $item_id = 0;
            $posted_order = 0;
            if (is_array($post_item) && isset($post_item['order'])) {
                $posted_order = (int) $post_item['order'];
            }

            if ($posted_order > 0 && isset($itemableIdByOrder[$posted_order])) {
                $item_id = (int) $itemableIdByOrder[$posted_order];
            } elseif (isset($new_items[$fallback_index]['id'])) {
                // Backward-compatible fallback if order isn't present for some reason
                $item_id = (int) $new_items[$fallback_index]['id'];
            }

            $fallback_index++;

            if ($item_id > 0) {
                $update_data = [];
                
                // Handle discount_percent and discount_total fields
                if (isset($post_item['discount_percent']) && !empty($post_item['discount_percent'])) {
                    $update_data['discount'] = number_format((float)$post_item['discount_percent'], get_decimal_places(), '.', '');
                    $update_data['discount_type'] = 'percent';
                } elseif (isset($post_item['discount_total']) && !empty($post_item['discount_total'])) {
                    $update_data['discount'] = number_format((float)$post_item['discount_total'], get_decimal_places(), '.', '');
                    $update_data['discount_type'] = 'fixed';
                } elseif (isset($post_item['discount'])) {
                    // Fallback to old discount field
                    $update_data['discount'] = number_format((float)$post_item['discount'], get_decimal_places(), '.', '');
                    if (isset($post_item['discount_type'])) {
                        $update_data['discount_type'] = $post_item['discount_type'];
                    } else {
                        $update_data['discount_type'] = 'percent';
                    }
                }
                
                if (!empty($update_data)) {
                    $CI->db->reset_query();
                    $CI->db->where('id', $item_id);
                    $CI->db->update(db_prefix() . 'itemable', $update_data);
                }
                
                // Process image IDs from hidden field
                // Only link unlinked images (item_id = 0) to avoid updating existing images
                if (isset($post_item['item_image_ids']) && !empty($post_item['item_image_ids'])) {
                    $image_ids = array_filter(array_map('intval', explode(',', $post_item['item_image_ids'])));
                    if (!empty($image_ids)) {
                        $table_name = db_prefix() . 'item_line_images';
                        try {
                            $columns = $CI->db->list_fields($table_name);
                            if (is_array($columns) && in_array('type', $columns)) {
                                $CI->db->reset_query();
                                $CI->db->where_in('id', $image_ids);
                                // Only update unlinked images (item_id = 0) to avoid modifying existing images
                                $CI->db->where('item_id', 0);
                                $update_data = [
                                    'item_id' => $item_id,
                                    'type' => $type
                                ];
                                $CI->db->update($table_name, $update_data);
                                log_activity('Item Images: Linked ' . $CI->db->affected_rows() . ' unlinked images to item ID ' . $item_id . ' for ' . $type);
                            }
                        } catch (Exception $e) {
                            log_activity('Item Images: Error linking images - ' . $e->getMessage());
                        }
                    }
                }
            }
        }
    }
    
    // Also process image IDs for existing items (items array, not newitems)
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        foreach ($_POST['items'] as $post_index => $post_item) {
            if (isset($post_item['itemid']) && isset($post_item['item_image_ids']) && !empty($post_item['item_image_ids'])) {
                $line_item_id = (int)$post_item['itemid'];
                if ($line_item_id > 0) {
                    $image_ids = array_filter(array_map('intval', explode(',', $post_item['item_image_ids'])));
                    if (!empty($image_ids)) {
                        $table_name = db_prefix() . 'item_line_images';
                        try {
                            $columns = $CI->db->list_fields($table_name);
                            if (is_array($columns) && in_array('type', $columns)) {
                                $CI->db->reset_query();
                                $CI->db->where_in('id', $image_ids);
                                $CI->db->where('item_id', 0); // Only link unlinked images
                                $update_data = [
                                    'item_id' => $line_item_id,
                                    'type' => $type
                                ];
                                $CI->db->update($table_name, $update_data);
                                log_activity('Item Images: Linked ' . $CI->db->affected_rows() . ' images to existing item ID ' . $line_item_id . ' for ' . $type);
                            }
                        } catch (Exception $e) {
                            log_activity('Item Images: Error linking images - ' . $e->getMessage());
                        }
                    }
                }
            }
        }
    }
    
    // Link images with item_id = 0 to newly created items
    // Get all items for this invoice/proposal/estimate, ordered by item_order
    $CI->db->reset_query();
    $CI->db->where('rel_id', $rel_id);
    $CI->db->where('rel_type', $type);
    $CI->db->order_by('item_order', 'ASC');
    $items = $CI->db->get(db_prefix() . 'itemable')->result_array();
    
    if (empty($items)) {
        return;
    }

    /**
     * IMPORTANT:
     * On invoice/proposal/estimate add forms, items can already have images saved in tblitem_line_images with type='item'
     * (uploaded from Items page).
     *
     * User expectation: when saving an invoice, those existing item images should also be available under type=$type
     * so invoice pages that filter by type can still show them.
     *
     * Core Perfex does NOT store the original product item id in tblitemable (only description/rate/qty).
     * Therefore, the only reliable place to get the product item id is the POSTed newitems[*][itemid]
     * which we inject client-side when adding items to invoice.
     *
     * To support this, we copy (deduplicated by file_name) item images (type='item') into type=$type
     * for the same product item_id, based on POSTed newitems.
     */
    if (in_array($type, ['invoice', 'proposal', 'estimate'], true)) {
        $table_name = db_prefix() . 'item_line_images';
        try {
            $columns = $CI->db->list_fields($table_name);
            if (is_array($columns) && in_array('type', $columns, true)) {
                $user_id = (int) get_staff_user_id();

                /**
                 * Copy product item images (tblitem_line_images.type='item', item_id=<product_id>)
                 * to transaction images (type=$type) BUT store them against the created itemable row id.
                 *
                 * Reason: for invoices/proposals/estimates, the saved line item id is tblitemable.id.
                 * The user wants tblitem_line_images.item_id to reference tblitemable.id when type=$type.
                 */
                if (isset($_POST['newitems']) && is_array($_POST['newitems'])) {
                    // Map by order -> itemable.item_order
                    $itemableIdByOrder = [];
                    foreach ($items as $it) {
                        $ord = isset($it['item_order']) ? (int) $it['item_order'] : 0;
                        $iid = isset($it['id']) ? (int) $it['id'] : 0;
                        if ($ord > 0 && $iid > 0 && !isset($itemableIdByOrder[$ord])) {
                            $itemableIdByOrder[$ord] = $iid;
                        }
                    }

                    $fallback_index = 0;
                    foreach ($_POST['newitems'] as $post_item) {
                        $line_item_id = 0;
                        $posted_order = 0;
                        if (is_array($post_item) && isset($post_item['order'])) {
                            $posted_order = (int) $post_item['order'];
                        }

                        if ($posted_order > 0 && isset($itemableIdByOrder[$posted_order])) {
                            $line_item_id = (int) $itemableIdByOrder[$posted_order];
                        } elseif (isset($items[$fallback_index]['id'])) {
                            $line_item_id = (int) $items[$fallback_index]['id'];
                        }
                        $fallback_index++;

                        $product_item_id = isset($post_item['itemid']) ? (int) $post_item['itemid'] : 0;       // tblitems.id (DT=3)

                        if ($line_item_id <= 0 || $product_item_id <= 0) {
                            continue;
                        }

                        // Dedupe: existing transaction images for this line item id
                        $CI->db->reset_query();
                        $CI->db->select('file_name');
                        $CI->db->where('item_id', $line_item_id);
                        $CI->db->where('type', $type);
                        $existing = $CI->db->get($table_name)->result_array();
                        $existing_names = [];
                        if (is_array($existing)) {
                            foreach ($existing as $ex) {
                                if (!empty($ex['file_name'])) {
                                    $existing_names[$ex['file_name']] = true;
                                }
                            }
                        }

                        // Source: product images for the product item id
                        $CI->db->reset_query();
                        $CI->db->where('item_id', $product_item_id);
                        $CI->db->where('type', 'item');
                        $item_images = $CI->db->get($table_name)->result_array();
                        if (empty($item_images)) {
                            continue;
                        }

                        $copied = 0;
                        foreach ($item_images as $img) {
                            $file_name = isset($img['file_name']) ? $img['file_name'] : '';
                            if ($file_name === '' || isset($existing_names[$file_name])) {
                                continue;
                            }

                            $insert = [
                                'item_id'       => $line_item_id, // IMPORTANT: store against tblitemable.id
                                'type'          => $type,
                                'file_name'     => $file_name,
                                'original_name' => isset($img['original_name']) ? $img['original_name'] : '',
                                'file_size'     => isset($img['file_size']) ? $img['file_size'] : 0,
                                'file_type'     => isset($img['file_type']) ? $img['file_type'] : '',
                                'display_order' => isset($img['display_order']) ? (int) $img['display_order'] : 0,
                                'date_created'  => date('Y-m-d H:i:s'),
                                'created_by'    => $user_id,
                            ];

                            $CI->db->reset_query();
                            $CI->db->insert($table_name, $insert);
                            if ($CI->db->affected_rows() > 0) {
                                $existing_names[$file_name] = true;
                                $copied++;
                            }
                        }

                    }
                }
            }
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image: Failed copying item images to type=' . $type . ' - ' . $e->getMessage());
        }
    }
    
    // Get all images with item_id = 0 that were uploaded recently (within last 10 minutes)
    // These are images uploaded for new items before the invoice was saved
    // Using 10 minutes to be more precise and avoid matching images from other invoices
    $table_name = db_prefix() . 'item_line_images';
    $table_name_unprefixed = 'item_line_images';
    $CI->db->reset_query();
    $CI->db->where('item_id', 0);
    $CI->db->where('date_created >=', date('Y-m-d H:i:s', time() - 600)); // Last 10 minutes
    
    // Filter by current user if available (to avoid linking other users' images)
    $user_id = get_staff_user_id();
    if ($user_id) {
        $CI->db->where('created_by', $user_id);
    }
    
    // Filter by type if column exists (for new installations)
    $columns = $CI->db->list_fields($table_name);
    if (is_array($columns) && in_array('type', $columns)) {
        // Only get images that match the current type or don't have type set yet
        $CI->db->group_start();
        $CI->db->where('type', $type);
        $CI->db->or_where('type IS NULL', null, false);
        $CI->db->or_where('type', '');
        $CI->db->group_end();
    }
    
    $CI->db->order_by('date_created', 'ASC');
    $CI->db->order_by('display_order', 'ASC');
    $unlinked_images = $CI->db->get($table_name)->result_array();
    
    if (empty($unlinked_images)) {
        return;
    }
    
    // IMPROVED STRATEGY: Match images to items in order
    // Since images are uploaded in sequence for each item, we'll match them in order
    // This is more reliable than time-based clustering
    
    $total_images = count($unlinked_images);
    $total_items = count($items);
    
    if ($total_items > 0 && $total_images > 0) {
        // Simple strategy: Match images to items in order
        // Distribute images evenly across items - each item gets approximately the same number of images
        // Images are assigned in the order they were uploaded
        
        $images_per_item = floor($total_images / $total_items);
        $extra_images = $total_images % $total_items; // Remaining images after even distribution
        
        $image_index = 0;
        foreach ($items as $item_index => $item) {
            $item_id = $item['id'];
            $item_order = isset($item['item_order']) ? $item['item_order'] : ($item_index + 1);
            
            // Calculate how many images this item should get
            // First items get one extra image if there's a remainder
            $images_for_this_item = $images_per_item;
            if ($item_index < $extra_images) {
                $images_for_this_item++; // Give one extra image to first items
            }
            
            if ($images_for_this_item <= 0 || $image_index >= $total_images) {
                continue;
            }
            
            // Link images to this item
            for ($i = 0; $i < $images_for_this_item && $image_index < $total_images; $i++) {
                $image = $unlinked_images[$image_index];
                
                // Reset query builder to ensure clean state for each update
                $CI->db->reset_query();
                $CI->db->where('id', $image['id']);
                // Use unprefixed table name - CodeIgniter will add prefix automatically
                $update_data = ['item_id' => $item_id];
                // Update type if column exists
                $columns = $CI->db->list_fields($table_name);
                if (is_array($columns) && in_array('type', $columns)) {
                    $update_data['type'] = $type;
                }
                $update_result = $CI->db->update($table_name_unprefixed, $update_data);

                if (!$update_result) {
                    $db_error = $CI->db->error();
                    log_activity('Item Line Discount and Image: Failed to link image ID ' . $image['id'] . ' to item ' . $item_id . ' (order: ' . $item_order . '). Error: ' . json_encode($db_error));
                }
                
                $image_index++;
            }
        }
    }
}

/**
 * Add settings section to main settings page
 */
function Item_wise_image_upload_discount_coupon_manager_add_settings_section()
{
    if (!staff_can('view', 'settings')) {
        return;
    }

    $CI = &get_instance();
    
    // Add to 'other' section
    $CI->app->add_settings_section_child(
        'other',
        'item_wise_image_upload_discount_coupon_manager',
        [
            'name'       => _l('item_wise_image_upload_discount_coupon_manager_settings'),
            'view'       => 'item_wise_image_upload_discount_coupon_manager/settings_tab',
            'position'   => 25,
            'icon'       => 'fa-solid fa-image',
            'update_url' => admin_url('item_wise_image_upload_discount_coupon_manager/settings/save'),
        ]
    );
}

/**
 * Init menu items (if needed)
 */
function Item_wise_image_upload_discount_coupon_manager_init_menu_items()
{
    $CI = &get_instance();

    // Add coupon management menu item only when coupon is enabled
    if (is_admin()) {
        $enable_coupon = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_coupon') : '1';
        $enable_coupon = ($enable_coupon === '' || $enable_coupon === null) ? '1' : $enable_coupon;
        if ((string) $enable_coupon !== '1') {
            return;
        }

        $CI->app_menu->add_setup_menu_item('item_wise_image_upload_discount_coupon_manager_coupons', [
            'name' => _l('coupon_management'),
            'href' => admin_url('item_wise_image_upload_discount_coupon_manager/coupons'),
            'position' => 60,
        ]);
    }
}

/**
 * Extend App_items_table class to add images
 */
function Item_wise_image_upload_discount_coupon_manager_extend_items_table($class, $transaction, $type, $for)
{
    // Only extend for invoice, proposal, estimate
    if (!in_array($type, ['invoice', 'proposal', 'estimate'])) {
        return $class;
    }
    
    // Only extend for HTML and PDF views
    // Note: We allow extension for AJAX calls as well since the items table rendering
    // works fine in AJAX contexts and we need the discount column to show in invoice previews
    $CI = &get_instance();
    
    try {
        // Load helper
        $CI->load->helper(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/item_wise_image_upload_discount_coupon_manager');
        
        // Load the extended class file - use direct path
        $library_path = APP_MODULES_PATH . ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME . '/libraries/Item_wise_image_upload_discount_coupon_manager_Items_Table.php';
        
        if (!file_exists($library_path)) {
            // Try alternative using module_dir_path function
            if (function_exists('module_dir_path')) {
                $library_path = module_dir_path(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME, 'libraries/Item_wise_image_upload_discount_coupon_manager_Items_Table.php');
            }
        }
        
        if (!file_exists($library_path)) {
            return $class;
        }
        
        require_once($library_path);
        
        // Create wrapper class that extends App_items_table
        if (!class_exists('item_wise_image_upload_discount_coupon_manager_Items_Table')) {
            return $class;
        }
        
        $admin_preview = isset($class->admin_preview) ? $class->admin_preview : false;
        $extended_class = new Item_wise_image_upload_discount_coupon_manager_Items_Table($transaction, $type, $for, $admin_preview);
        return $extended_class;
        
    } catch (Exception $e) {
        // If anything fails, return original class to prevent breaking the invoice display
        log_activity('Item Line Discount and Image: Error extending items table - ' . $e->getMessage());
        return $class;
    } catch (Error $e) {
        // Catch fatal errors too
        log_activity('Item Line Discount and Image: Fatal error extending items table - ' . $e->getMessage());
        return $class;
    }
}

/**
 * Hook to display coupon in PDF totals
 */
hooks()->add_filter('invoice_html_pdf_data', 'item_wise_image_upload_discount_coupon_manager_display_coupon_pdf');
hooks()->add_filter('proposal_html_pdf_data', 'item_wise_image_upload_discount_coupon_manager_display_coupon_pdf');
hooks()->add_filter('estimate_html_pdf_data', 'item_wise_image_upload_discount_coupon_manager_display_coupon_pdf');

function Item_wise_image_upload_discount_coupon_manager_display_coupon_pdf($document)
{
    // Ensure coupon_code and coupon_discount fields exist
    if (!isset($document->coupon_code)) {
        $document->coupon_code = null;
    }
    if (!isset($document->coupon_discount)) {
        $document->coupon_discount = 0;
    }
    return $document;
}

/**
 * Hook to inject coupon in PDF totals
 * The pdf_info_and_table_separator hook runs in PDF view context
 * We'll include our coupon injection file which will inject coupon after discount
 * Since the hook runs before discount, we'll inject code that executes after discount
 */
hooks()->add_filter('pdf_info_and_table_separator', 'item_wise_image_upload_discount_coupon_manager_inject_pdf_coupon', 10, 1);

function Item_wise_image_upload_discount_coupon_manager_inject_pdf_coupon($separator)
{
    // This hook runs in the PDF view file context
    // We have access to $invoice, $proposal, $estimate, $tbltotal, $items_html variables
    // The hook runs before discount section, so we'll inject code that executes after discount
    // We'll inject PHP code that includes our coupon file right after discount section
    
    $coupon_file = module_dir_path(ITEM_WISE_IMAGE_UPLOAD_DISCOUNT_COUPON_MANAGER_MODULE_NAME) . 'views/pdf_coupon_inject.php';
    if (file_exists($coupon_file)) {
        // Inject coupon code that will execute after discount section
        // We'll inject code that checks for coupon and adds it to totals after discount
        // Since we're in view context, we can inject the coupon code directly
        
        // Check for invoice coupon
        if (isset($invoice) && !empty($invoice->coupon_code) && isset($invoice->coupon_discount) && (float)$invoice->coupon_discount > 0) {
            // Store coupon data to inject after discount
            $GLOBALS['pdf_coupon_invoice'] = [
                'code' => $invoice->coupon_code,
                'discount' => (float)$invoice->coupon_discount,
                'currency' => $invoice->currency_name
            ];
        }
        
        // Check for proposal coupon
        if (isset($proposal) && !empty($proposal->coupon_code) && isset($proposal->coupon_discount) && (float)$proposal->coupon_discount > 0) {
            $GLOBALS['pdf_coupon_proposal'] = [
                'code' => $proposal->coupon_code,
                'discount' => (float)$proposal->coupon_discount,
                'currency' => $proposal->currency_name
            ];
        }
        
        // Check for estimate coupon
        if (isset($estimate) && !empty($estimate->coupon_code) && isset($estimate->coupon_discount) && (float)$estimate->coupon_discount > 0) {
            $GLOBALS['pdf_coupon_estimate'] = [
                'code' => $estimate->coupon_code,
                'discount' => (float)$estimate->coupon_discount,
                'currency' => $estimate->currency_name
            ];
        }
        
        // Register shutdown function to inject coupon after discount section
        if (!isset($GLOBALS['item_line_discount_pdf_coupon_registered'])) {
            register_shutdown_function(function() use ($coupon_file) {
                // Include coupon file in view context
                if (file_exists($coupon_file)) {
                    include($coupon_file);
                }
            });
            $GLOBALS['item_line_discount_pdf_coupon_registered'] = true;
        }
    }
    
    return $separator;
}

/**
 * Hook to inject coupon in HTML view pages using hooks
 */
hooks()->add_action('after_total_summary_invoicehtml', 'item_wise_image_upload_discount_coupon_manager_inject_html_coupon');
hooks()->add_action('after_total_summary_estimatehtml', 'item_wise_image_upload_discount_coupon_manager_inject_html_coupon');

function Item_wise_image_upload_discount_coupon_manager_inject_html_coupon($document)
{
    if (!$document || !isset($document->coupon_code) || empty($document->coupon_code) || 
        !isset($document->coupon_discount) || (float)$document->coupon_discount <= 0) {
        return;
    }
    
    $coupon_code = $document->coupon_code;
    $coupon_discount = (float)$document->coupon_discount;
    
    echo '<tr class="coupon-row">
        <td>
            <span class="bold tw-text-neutral-700">' . _l('coupon_code') . ' (' . e($coupon_code) . '):</span>
        </td>
        <td class="coupon-discount">
            ' . e('-' . app_format_money($coupon_discount, $document->currency_name)) . '
        </td>
    </tr>';
}

/**
 * Hook to inject coupon in proposal view page
 */
hooks()->add_action('after_render_proposal_template', 'item_wise_image_upload_discount_coupon_manager_inject_proposal_coupon');

function Item_wise_image_upload_discount_coupon_manager_inject_proposal_coupon($proposal)
{
    if (!$proposal || !isset($proposal->coupon_code) || empty($proposal->coupon_code) || 
        !isset($proposal->coupon_discount) || (float)$proposal->coupon_discount <= 0) {
        return;
    }
    
    // Inject coupon row using JavaScript since proposal view doesn't have a hook for totals
    $coupon_code = $proposal->coupon_code;
    $coupon_discount = (float)$proposal->coupon_discount;
    
    echo '<script>
    (function() {
        if (typeof jQuery !== "undefined") {
            jQuery(document).ready(function($) {
                var $totalsTable = $(".table.text-right tbody").first();
                if ($totalsTable.length > 0 && $totalsTable.find(".coupon-row").length === 0) {
                    var $discountRow = $totalsTable.find("tr:has(.discount)").last();
                    if ($discountRow.length === 0) {
                        $discountRow = $totalsTable.find("tr#subtotal");
                    }
                    if ($discountRow.length > 0) {
                        var couponHtml = "<tr class=\"coupon-row\">";
                        couponHtml += "<td><span class=\"bold tw-text-neutral-700">' . _l('coupon_code') . ' (' . e($coupon_code) . '):</span></td>";
                        couponHtml += "<td class=\"coupon-discount">-' . app_format_money($coupon_discount, $proposal->currency_name) . '</td>";
                        couponHtml += "</tr>";
                        $discountRow.after(couponHtml);
                    }
                }
            });
        }
    })();
    </script>';
}

/**
 * Add JavaScript for view pages to inject images and coupon display
 */
function Item_wise_image_upload_discount_coupon_manager_view_page_scripts()
{
    // Only load on view pages (not edit pages)
    $CI = &get_instance();
    $uri = $CI->uri->uri_string();

    // Feature toggles (default enabled)
    $enable_coupon = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_coupon') : '1';
    $enable_discount = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount') : '1';
    $enable_images = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_images') : '1';

    $enable_coupon = ($enable_coupon === '' || $enable_coupon === null) ? '1' : $enable_coupon;
    $enable_discount = ($enable_discount === '' || $enable_discount === null) ? '1' : $enable_discount;
    $enable_images = ($enable_images === '' || $enable_images === null) ? '1' : $enable_images;
    
    // Check if we're on a view page (not edit page)
    $is_view_page = (
        (strpos($uri, '/invoices/invoice/') !== false && strpos($uri, '/edit') === false) ||
        (strpos($uri, '/proposals/proposal/') !== false && strpos($uri, '/edit') === false) ||
        (strpos($uri, '/estimates/estimate/') !== false && strpos($uri, '/edit') === false) ||
        strpos($uri, '/invoicehtml') !== false ||
        strpos($uri, '/proposalhtml') !== false ||
        strpos($uri, '/estimatehtml') !== false
    );
    
    if ($is_view_page) {
        $get_images_url = admin_url('item_wise_image_upload_discount_coupon_manager/get_images');
        echo '<script>
        (function() {
            window.Item_wise_image_upload_discount_coupon_manager_features = window.Item_wise_image_upload_discount_coupon_manager_features || {
                coupon: ' . (((string) $enable_coupon === '1') ? 'true' : 'false') . ',
                discount: ' . (((string) $enable_discount === '1') ? 'true' : 'false') . ',
                images: ' . (((string) $enable_images === '1') ? 'true' : 'false') . '
            };

            // This script is meant for read-only "view" pages.
            // On admin edit pages (e.g. /admin/invoices/invoice/55) there is an items form and
            // images are handled by the main module JS. Running this here causes duplicate/stale images.
            if (typeof jQuery !== "undefined") {
                var $ = jQuery;
                if ($("form#invoice-form, form#proposal-form, form#estimate-form, form._transaction_form").length) {
                    return;
                }
            }

            function injectCouponDisplay() {
                if (!window.Item_wise_image_upload_discount_coupon_manager_features || window.Item_wise_image_upload_discount_coupon_manager_features.coupon === false) {
                    return;
                }
                // Find the totals table
                var $totalsTable = $(".table.text-right tbody, table tbody").first();
                if ($totalsTable.length === 0) {
                    return;
                }
                
                // Check if coupon row already exists
                if ($totalsTable.find(".coupon-row").length > 0) {
                    return;
                }
                
                // Try to get coupon code and discount from page data
                var couponCode = "";
                var couponDiscount = 0;
                
                // Try to find coupon data in hidden inputs or data attributes
                var $couponInput = $("input[name=\"coupon_code\"]");
                var $couponDiscountInput = $("input[name=\"coupon_discount\"]");
                
                if ($couponInput.length > 0) {
                    couponCode = $couponInput.val() || "";
                }
                if ($couponDiscountInput.length > 0) {
                    couponDiscount = parseFloat($couponDiscountInput.val()) || 0;
                }
                
                // If not found, try to get from document data via AJAX
                if (!couponCode && typeof admin_url !== "undefined") {
                    var docId = null;
                    var docType = null;
                    
                    // Try to extract document ID and type from URL
                    var urlMatch = window.location.href.match(/\/(invoices|proposals|estimates)\/(invoice|proposal|estimate)\/(\d+)/);
                    if (urlMatch) {
                        docType = urlMatch[1].substring(0, urlMatch[1].length - 1); // Remove s
                        docId = urlMatch[3];
                    }
                    
                    if (docId && docType) {
                        // Get coupon data via AJAX
                        $.ajax({
                            url: admin_url + "item_wise_image_upload_discount_coupon_manager/get_coupon_info",
                            type: "POST",
                            data: {
                                rel_id: docId,
                                rel_type: docType
                            },
                            dataType: "json",
                            async: false,
                            success: function(response) {
                                if (response.success) {
                                    couponCode = response.coupon_code || "";
                                    couponDiscount = parseFloat(response.coupon_discount) || 0;
                                }
                            }
                        });
                    }
                }
                
                // If we have coupon data, inject it into the totals table
                if (couponCode && couponDiscount > 0) {
                    // Find the discount row or subtotal row to insert after
                    var $discountRow = $totalsTable.find("tr:has(.discount), tr#subtotal").last();
                    if ($discountRow.length === 0) {
                        $discountRow = $totalsTable.find("tr#subtotal");
                    }
                    
                    if ($discountRow.length > 0) {
                        var couponHtml = "<tr class=\"coupon-row\">";
                        couponHtml += "<td><span class=\"bold tw-text-neutral-700\">" + (typeof appLang !== "undefined" && appLang.coupon_code ? appLang.coupon_code : "Coupon Code") + " (" + couponCode + "):</span></td>";
                        couponHtml += "<td class=\"coupon-discount\">-" + (typeof format_money !== "undefined" ? format_money(couponDiscount) : couponDiscount.toFixed(2)) + "</td>";
                        couponHtml += "</tr>";
                        
                        $discountRow.after(couponHtml);
                    }
                }
            }
            
            function injectItemImages() {
                if (!window.Item_wise_image_upload_discount_coupon_manager_features || window.Item_wise_image_upload_discount_coupon_manager_features.images === false) {
                    return;
                }
                var getImagesUrl = "' . $get_images_url . '";
                // Try multiple table selectors to find invoice items table
                var $table = $(".invoice-items-preview, .proposal-items-preview, .estimate-items-preview, table[data-type=\'invoice\'], table[data-type=\'proposal\'], table[data-type=\'estimate\'], .table.has-calculations, table.items");
                
                // If not found, try to find table with itemid inputs
                if ($table.length === 0) {
                    $table = $("table:has(input[name*=\"[itemid]\"])");
                }
                
                if ($table.length === 0) {
                    return;
                }

                var processedCount = 0;
                
                $table.find("tbody tr").each(function() {
                    var $row = $(this);
                    
                    // Skip main template row
                    if ($row.hasClass("main")) {
                        return;
                    }
                    
                    var $descCell = $row.find("td.description");
                    
                    // If description cell not found, try to find by textarea or input
                    if ($descCell.length === 0) {
                        $descCell = $row.find("td:has(textarea[name*=\"[description]\"])").first();
                    }
                    if ($descCell.length === 0) {
                        $descCell = $row.find("td:has(input[name*=\"[description]\"])").first();
                    }
                    
                    if ($descCell.length === 0) {
                        return;
                    }
                    
                    // Reset images-loaded flag if row was re-added (for dynamic content)
                    // Only skip if images were loaded very recently (within last 2 seconds)
                    var lastLoaded = $descCell.data("images-loaded-time");
                    if ($descCell.data("images-loaded") && lastLoaded && (Date.now() - lastLoaded < 2000)) {
                        return;
                    }
                    
                    // Try to extract item ID from row - multiple methods
                    var itemId = $row.data("item-id") || $row.attr("data-item-id");
                    
                    // If not found, try to get from row class
                    if (!itemId) {
                        var rowClass = $row.attr("class") || "";
                        var match = rowClass.match(/item-(\d+)/);
                        if (match) {
                            itemId = match[1];
                        }
                    }
                    
                    // Try to get from hidden input in the row
                    if (!itemId) {
                        var $itemIdInput = $row.find("input[name*=\"[itemid]\"], input[name*=\"itemid\"], input[name^=\"newitems\"][name*=\"[itemid]\"], input[name^=\"items\"][name*=\"[itemid]\"]");
                        if ($itemIdInput.length > 0) {
                            itemId = $itemIdInput.val();
                        } else {
                            // Try alternative: look for any input with itemid in name
                            $itemIdInput = $row.find("input").filter(function() {
                                return $(this).attr("name") && $(this).attr("name").indexOf("itemid") !== -1;
                            });
                            if ($itemIdInput.length > 0) {
                                itemId = $itemIdInput.val();
                            }
                        }
                    }
                    
                    // Try to get from data attribute on description cell
                    if (!itemId) {
                        itemId = $descCell.data("item-id") || $descCell.attr("data-item-id");
                    }
                    
                    // Convert to number for comparison
                    var itemIdNum = parseInt(itemId) || 0;
                    
                    if (itemIdNum > 0) {
                        // Check if images are already displayed to avoid duplicates
                        if ($descCell.find(".item-line-images").length > 0) {
                            $descCell.data("images-loaded", true);
                            return;
                        }
                        
                        // Determine type based on current page context
                        var type = "item"; // Default to "item"
                        var currentUrl = window.location.href || window.location.pathname || "";
                        var currentPath = window.location.pathname || "";
                        
                        // Check if we are on invoice, proposal, or estimate page
                        if (currentUrl.indexOf("/invoices/") !== -1 || currentPath.indexOf("/invoices/") !== -1) {
                            type = "invoice";
                        } else if (currentUrl.indexOf("/proposals/") !== -1 || currentPath.indexOf("/proposals/") !== -1) {
                            type = "proposal";
                        } else if (currentUrl.indexOf("/estimates/") !== -1 || currentPath.indexOf("/estimates/") !== -1) {
                            type = "estimate";
                        }
                        
                        // Also check table class
                        if (type === "item" && $table.length > 0) {
                            var tableClass = $table.attr("class") || "";
                            if (tableClass.indexOf("invoice") !== -1) {
                                type = "invoice";
                            } else if (tableClass.indexOf("proposal") !== -1) {
                                type = "proposal";
                            } else if (tableClass.indexOf("estimate") !== -1) {
                                type = "estimate";
                            }
                        }
                        
                        // Prepare CSRF token
                        var ajaxData = { item_id: itemIdNum, type: type };
                        if (typeof csrfData !== "undefined" && csrfData && csrfData.token_name && csrfData.hash) {
                            ajaxData[csrfData.token_name] = csrfData.hash;
                        } else {
                            var $csrfInput = $("input[name*=\"csrf\"], input[name*=\"token\"]").first();
                            if ($csrfInput.length > 0) {
                                ajaxData[$csrfInput.attr("name")] = $csrfInput.val();
                            }
                        }
                        
                        // Load images via AJAX
                        $.ajax({
                            url: getImagesUrl,
                            type: "POST",
                            data: ajaxData,
                            dataType: "json",
                            success: function(response) {
                                if (response.success && response.images && response.images.length > 0) {
                                    // Remove any existing images first to avoid duplicates
                                    $descCell.find(".item-line-images").remove();
                                    
                                    // Remove duplicates based on image ID
                                    var seenIds = {};
                                    var uniqueImages = response.images.filter(function(image) {
                                        if (seenIds[image.id]) {
                                            return false;
                                        }
                                        seenIds[image.id] = true;
                                        return true;
                                    });
                                    
                                    var imagesHtml = "<div class=\"item-line-images\" style=\"margin-top: 10px; margin-bottom: 5px;\">";
                                    uniqueImages.forEach(function(image) {
                                        imagesHtml += "<div class=\"item-line-image-item\" style=\"display: inline-block; margin: 2px; position: relative;\">";
                                        imagesHtml += "<a href=\"" + image.url + "\" target=\"_blank\" data-lightbox=\"item-images-" + itemIdNum + "\">";
                                        imagesHtml += "<img src=\"" + (image.thumb_url || image.url) + "\" alt=\"" + (image.original_name || "Image") + "\" class=\"item-line-thumbnail\" style=\"width: 60px; height: 60px; object-fit: cover; border: 1px solid #ddd; border-radius: 4px; cursor: pointer;\">";
                                        imagesHtml += "</a>";
                                        imagesHtml += "</div>";
                                    });
                                    imagesHtml += "</div>";
                                    $descCell.append(imagesHtml);
                                    processedCount++;
                                }
                                $descCell.data("images-loaded", true);
                                $descCell.data("images-loaded-time", Date.now());
                            },
                            error: function(xhr, status, error) {
                                $descCell.data("images-loaded", true);
                                $descCell.data("images-loaded-time", Date.now());
                            }
                        });
                    } else {
                        $descCell.data("images-loaded", true);
                    }
                });
            }
            
            // Recalculate subtotal from displayed item amounts (to account for item-level discounts)
            function recalculateSubtotalFromItems() {
                var $table = $(".invoice-items-preview, .proposal-items-preview, .estimate-items-preview, table[data-type=\'invoice\'], table[data-type=\'proposal\'], table[data-type=\'estimate\']");
                
                if ($table.length === 0) {
                    return;
                }
                
                var calculatedSubtotal = 0;
                
                // Calculate subtotal from displayed item amounts
                $table.find("tbody tr").each(function() {
                    var $row = $(this);
                    var $amountCell = $row.find("td.amount");
                    
                    if ($amountCell.length > 0) {
                        // Extract numeric value from formatted money string
                        var amountText = $amountCell.text().trim();
                        // Remove currency symbols and formatting, keep numbers, dots, and minus signs
                        amountText = amountText.replace(/[^0-9.-]/g, "");
                        var amount = parseFloat(amountText) || 0;
                        if (!isNaN(amount)) {
                            calculatedSubtotal += amount;
                        }
                    }
                });
                
                // Update subtotal display if calculated value differs from displayed value
                if (calculatedSubtotal > 0) {
                    var $subtotalCell = $(".subtotal");
                    if ($subtotalCell.length > 0) {
                        // Extract current subtotal
                        var currentSubtotalText = $subtotalCell.text().trim();
                        currentSubtotalText = currentSubtotalText.replace(/[^0-9.-]/g, "");
                        var currentSubtotal = parseFloat(currentSubtotalText) || 0;
                        
                        // Only update if there is a difference (more than 0.01 to account for rounding)
                        if (Math.abs(calculatedSubtotal - currentSubtotal) > 0.01) {
                            // Format the new subtotal
                            if (typeof format_money !== "undefined") {
                                $subtotalCell.html(format_money(calculatedSubtotal));
                            } else if (typeof app !== "undefined" && typeof app.options !== "undefined") {
                                // Use accounting.js if available
                                if (typeof accounting !== "undefined") {
                                    $subtotalCell.text(accounting.formatMoney(calculatedSubtotal, "", app.options.decimal_places || 2));
                                } else {
                                    $subtotalCell.text(calculatedSubtotal.toFixed(2));
                                }
                            } else {
                                $subtotalCell.text(calculatedSubtotal.toFixed(2));
                            }
                            
                            // Also update total if subtotal changed
                            var $totalCell = $(".total");
                            if ($totalCell.length > 0) {
                                var currentTotalText = $totalCell.text().trim();
                                currentTotalText = currentTotalText.replace(/[^0-9.-]/g, "");
                                var currentTotal = parseFloat(currentTotalText) || 0;
                                
                                // Calculate new total (subtotal difference)
                                var subtotalDiff = calculatedSubtotal - currentSubtotal;
                                var newTotal = currentTotal + subtotalDiff;
                                
                                if (typeof format_money !== "undefined") {
                                    $totalCell.html(format_money(newTotal));
                                } else if (typeof accounting !== "undefined") {
                                    $totalCell.text(accounting.formatMoney(newTotal, "", app.options.decimal_places || 2));
                                } else {
                                    $totalCell.text(newTotal.toFixed(2));
                                }
                            }
                        }
                    }
                }
            }
            
            // Run on page load
            $(document).ready(function() {
                setTimeout(injectCouponDisplay, 500);
                setTimeout(injectCouponDisplay, 1000);
                setTimeout(injectCouponDisplay, 2000);
                setTimeout(injectItemImages, 500);
                setTimeout(injectItemImages, 1000);
                setTimeout(injectItemImages, 2000);
                setTimeout(injectItemImages, 3000);
                // Recalculate subtotal after items are rendered
                setTimeout(recalculateSubtotalFromItems, 1000);
                setTimeout(recalculateSubtotalFromItems, 2000);
                
                // Also call injectItemImages when items are added
                if (typeof add_item_to_table !== "undefined") {
                    var originalAddItemToTable = add_item_to_table;
                    window.add_item_to_table = function() {
                        var result = originalAddItemToTable.apply(this, arguments);
                        setTimeout(function() {
                            injectItemImages();
                        }, 200);
                        return result;
                    };
                }
                
                // Listen for item-added-to-preview event
                $(document).on("item-added-to-preview", function(event) {
                    setTimeout(function() {
                        injectItemImages();
                    }, 300);
                });
                
                // Listen for item-added-to-table event
                $(document).on("item-added-to-table", function(event) {
                    setTimeout(function() {
                        injectItemImages();
                    }, 500);
                });
            });
            
            // Also run after a delay in case table loads dynamically
            setTimeout(injectCouponDisplay, 1000);
            setTimeout(injectCouponDisplay, 2000);
            setTimeout(injectItemImages, 1000);
            setTimeout(injectItemImages, 2000);
            
            // Watch for table changes using MutationObserver
            if (typeof MutationObserver !== "undefined") {
                var observer = new MutationObserver(function(mutations) {
                    var shouldInject = false;
                    mutations.forEach(function(mutation) {
                        if (mutation.addedNodes.length > 0) {
                            for (var i = 0; i < mutation.addedNodes.length; i++) {
                                var node = mutation.addedNodes[i];
                                if (node.nodeType === 1) {
                                    if ($(node).hasClass("invoice-items-preview") || 
                                        $(node).hasClass("proposal-items-preview") || 
                                        $(node).hasClass("estimate-items-preview") ||
                                        $(node).find(".invoice-items-preview, .proposal-items-preview, .estimate-items-preview").length > 0) {
                                        shouldInject = true;
                                        break;
                                    }
                                }
                            }
                        }
                    });
                    if (shouldInject) {
                        setTimeout(injectItemImages, 300);
                        setTimeout(recalculateSubtotalFromItems, 500);
                    }
                });
                
                observer.observe(document.body, {
                    childList: true,
                    subtree: true
                });
            }
        })();
        </script>';
    }
}





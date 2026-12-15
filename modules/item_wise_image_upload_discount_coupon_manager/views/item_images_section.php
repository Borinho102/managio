<!-- Image Upload Section -->
<div class="form-group" id="item-images-section">
    <label class="control-label"><?= _l('item_wise_image_upload_discount_coupon_manager'); ?></label>
    <div class="item-images-upload-wrapper">
        <div class="item-images-preview" id="item-images-preview" style="margin-bottom: 10px;">
            <!-- Images will be displayed here -->
        </div>
        <div class="item-images-upload-controls">
            <input type="file" 
                   id="item-images-upload" 
                   name="item_images[]" 
                   multiple 
                   accept="image/*" 
                   style="display: none;">
            <button type="button" 
                    class="btn btn-default btn-sm" 
                    id="item-images-upload-btn">
                <i class="fa fa-upload"></i> <?= _l('item_wise_image_upload_discount_coupon_manager_upload'); ?>
            </button>
            <span class="help-block"><?= _l('item_wise_image_upload_discount_coupon_manager_upload'); ?></span>
        </div>
    </div>
</div>
<input type="hidden" name="uploaded_image_ids" id="uploaded_image_ids" value="">



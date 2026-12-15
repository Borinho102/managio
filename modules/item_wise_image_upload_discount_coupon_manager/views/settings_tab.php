<?php defined('BASEPATH') or exit('No direct script access allowed'); 

// Get current option values
$enable_coupon = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_coupon') : '1';
$enable_item_discount = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount') : '1';
$enable_item_images = function_exists('get_option') ? get_option('item_wise_image_upload_discount_coupon_manager_enable_item_images') : '1';

// Default enabled when option not set
$enable_coupon = ($enable_coupon === '' || $enable_coupon === null) ? '1' : $enable_coupon;
$enable_item_discount = ($enable_item_discount === '' || $enable_item_discount === null) ? '1' : $enable_item_discount;
$enable_item_images = ($enable_item_images === '' || $enable_item_images === null) ? '1' : $enable_item_images;

$enable_coupon = (string) $enable_coupon === '1';
$enable_item_discount = (string) $enable_item_discount === '1';
$enable_item_images = (string) $enable_item_images === '1';
?>

<div class="row">
    <div class="col-md-12">
        <h4 class="no-margin"><?php echo _l('item_wise_image_upload_discount_coupon_manager_settings'); ?></h4>
        <hr class="hr-panel-heading" />

        <div class="checkbox checkbox-primary">
            <input type="checkbox" name="enable_coupon" id="enable_coupon" value="1" <?php echo $enable_coupon ? 'checked' : ''; ?>>
            <label for="enable_coupon"><?php echo _l('item_wise_image_upload_discount_coupon_manager_enable_coupon'); ?></label>
        </div>

        <div class="checkbox checkbox-primary">
            <input type="checkbox" name="enable_item_discount" id="enable_item_discount" value="1" <?php echo $enable_item_discount ? 'checked' : ''; ?>>
            <label for="enable_item_discount"><?php echo _l('item_wise_image_upload_discount_coupon_manager_enable_item_discount'); ?></label>
        </div>

        <div class="checkbox checkbox-primary">
            <input type="checkbox" name="enable_item_images" id="enable_item_images" value="1" <?php echo $enable_item_images ? 'checked' : ''; ?>>
            <label for="enable_item_images"><?php echo _l('item_wise_image_upload_discount_coupon_manager_enable_item_images'); ?></label>
        </div>
    </div>
</div>



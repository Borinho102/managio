<?php
defined('BASEPATH') or exit('No direct script access allowed');
?>

<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="no-margin"><?php echo _l('item_wise_image_upload_discount_coupon_manager_settings'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <?php echo form_open(admin_url('item_wise_image_upload_discount_coupon_manager/settings')); ?>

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

                        <hr />
                        <button type="submit" class="btn btn-primary"><?php echo _l('submit'); ?></button>

                        <?php echo form_close(); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>




<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <?php $this->load->view('admin/includes/alerts'); ?>
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="no-margin"><?php echo $title; ?></h4>
                        <hr class="hr-panel-heading" />
                        <?php echo form_open($this->uri->uri_string()); ?>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="code"><?php echo _l('coupon_code'); ?> <span class="text-danger">*</span></label>
                                    <input type="text" id="code" name="code" class="form-control" value="<?php echo isset($coupon) ? htmlspecialchars($coupon['code']) : ''; ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="discount_type"><?php echo _l('discount_type'); ?> <span class="text-danger">*</span></label>
                                    <select id="discount_type" name="discount_type" class="selectpicker" data-width="100%">
                                        <option value="percent" <?php echo (isset($coupon) && $coupon['discount_type'] === 'percent') ? 'selected' : ''; ?>><?php echo _l('coupon_discount_type_percent'); ?></option>
                                        <option value="fixed" <?php echo (isset($coupon) && $coupon['discount_type'] === 'fixed') ? 'selected' : ''; ?>><?php echo _l('coupon_discount_type_fixed'); ?></option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="discount_value"><?php echo _l('discount_value'); ?> <span class="text-danger">*</span></label>
                                    <input type="number" id="discount_value" name="discount_value" class="form-control" step="0.01" min="0" value="<?php echo isset($coupon) ? $coupon['discount_value'] : ''; ?>" required>
                                    <small class="help-block"><?php echo _l('coupon_discount_value_help'); ?></small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="min_amount"><?php echo _l('min_amount'); ?></label>
                                    <input type="number" id="min_amount" name="min_amount" class="form-control" step="0.01" min="0" value="<?php echo isset($coupon) ? $coupon['min_amount'] : '0'; ?>">
                                    <small class="help-block"><?php echo _l('coupon_min_amount_help'); ?></small>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="max_uses"><?php echo _l('max_uses'); ?></label>
                                    <input type="number" id="max_uses" name="max_uses" class="form-control" min="0" value="<?php echo isset($coupon) ? $coupon['max_uses'] : ''; ?>">
                                    <small class="help-block"><?php echo _l('coupon_max_uses_help'); ?></small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="valid_from"><?php echo _l('valid_from'); ?></label>
                                    <input type="date" id="valid_from" name="valid_from" class="form-control" value="<?php echo isset($coupon) && $coupon['valid_from'] ? $coupon['valid_from'] : ''; ?>">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="valid_until"><?php echo _l('valid_until'); ?></label>
                                    <input type="date" id="valid_until" name="valid_until" class="form-control" value="<?php echo isset($coupon) && $coupon['valid_until'] ? $coupon['valid_until'] : ''; ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="active"><?php echo _l('active'); ?></label>
                                    <div class="checkbox checkbox-primary">
                                        <input type="checkbox" id="active" name="active" value="1" <?php echo (isset($coupon) && $coupon['active']) ? 'checked' : 'checked'; ?>>
                                        <label for="active"><?php echo _l('active'); ?></label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="description"><?php echo _l('description'); ?></label>
                                    <textarea id="description" name="description" class="form-control" rows="3"><?php echo isset($coupon) ? htmlspecialchars($coupon['description']) : ''; ?></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="btn-bottom-toolbar text-right">
                            <button type="submit" class="btn btn-info"><?php echo _l('submit'); ?></button>
                            <a href="<?php echo admin_url('item_wise_image_upload_discount_coupon_manager/coupons'); ?>" class="btn btn-default"><?php echo _l('cancel'); ?></a>
                        </div>
                        <?php echo form_close(); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>




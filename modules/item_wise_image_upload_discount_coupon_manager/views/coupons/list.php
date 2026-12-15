<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <?php $this->load->view('admin/includes/alerts'); ?>
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="clearfix">
                            <h4 class="no-margin pull-left"><?php echo $title; ?></h4>
                            <a href="<?php echo admin_url('item_wise_image_upload_discount_coupon_manager/coupon'); ?>" class="btn btn-info pull-right">
                                <i class="fa fa-plus"></i> <?php echo _l('new_coupon'); ?>
                            </a>
                        </div>
                        <hr class="hr-panel-heading" />
                        <div class="table-responsive">
                            <table class="table dt-table table-coupons" data-order-col="1" data-order-type="desc">
                                <thead>
                                    <tr>
                                        <th><?php echo _l('coupon_code'); ?></th>
                                        <th><?php echo _l('discount'); ?></th>
                                        <th><?php echo _l('min_amount'); ?></th>
                                        <th><?php echo _l('valid_from'); ?></th>
                                        <th><?php echo _l('valid_until'); ?></th>
                                        <th><?php echo _l('used_count'); ?></th>
                                        <th><?php echo _l('max_uses'); ?></th>
                                        <th><?php echo _l('status'); ?></th>
                                        <th><?php echo _l('options'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coupons as $coupon) { ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($coupon['code']); ?></strong></td>
                                            <td>
                                                <?php 
                                                if ($coupon['discount_type'] === 'percent') {
                                                    echo $coupon['discount_value'] . '%';
                                                } else {
                                                    echo app_format_money($coupon['discount_value'], $base_currency);
                                                }
                                                ?>
                                            </td>
                                            <td><?php echo $coupon['min_amount'] > 0 ? app_format_money($coupon['min_amount'], $base_currency) : '-'; ?></td>
                                            <td><?php echo $coupon['valid_from'] ? _d($coupon['valid_from']) : '-'; ?></td>
                                            <td><?php echo $coupon['valid_until'] ? _d($coupon['valid_until']) : '-'; ?></td>
                                            <td><?php echo $coupon['used_count']; ?></td>
                                            <td><?php echo $coupon['max_uses'] ? $coupon['max_uses'] : _l('unlimited'); ?></td>
                                            <td>
                                                <?php if ($coupon['active']) { ?>
                                                    <span class="label label-success"><?php echo _l('active'); ?></span>
                                                <?php } else { ?>
                                                    <span class="label label-default"><?php echo _l('inactive'); ?></span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <a href="<?php echo admin_url('item_wise_image_upload_discount_coupon_manager/coupon/' . $coupon['id']); ?>" class="btn btn-default btn-icon" data-toggle="tooltip" title="<?php echo _l('edit'); ?>">
                                                    <i class="fa-regular fa-pen-to-square"></i>
                                                </a>
                                                <a href="<?php echo admin_url('item_wise_image_upload_discount_coupon_manager/delete_coupon/' . $coupon['id']); ?>" class="btn btn-icon _delete" data-toggle="tooltip" title="<?php echo _l('delete'); ?>" onclick="return confirm('<?php echo _l('confirm_action_prompt'); ?>');">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>




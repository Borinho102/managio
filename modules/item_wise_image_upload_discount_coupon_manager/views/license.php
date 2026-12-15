<?php defined('BASEPATH') or exit('No direct script access allowed');

$module = isset($module) ? (string) $module : module_license_detect_module();
if ($module !== '') {
    $CI = &get_instance();
    $CI->load->helper($module . '/license');
    module_license_merge_lang($module);
}

?>

<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-8 col-md-offset-2">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="no-margin"><?php echo e(module_license_l('module_license_page_title', $module)); ?></h4>
                        <p class="text-muted mtop15"><?php echo e(module_license_l('module_license_page_intro', $module)); ?></p>

                        <?php if (!empty($alerts) && is_array($alerts)) {
                            foreach ($alerts as $alert) {
                                if (empty($alert['type']) || empty($alert['message'])) {
                                    continue;
                                }
                                $alertType = in_array($alert['type'], ['danger', 'warning', 'success', 'info'], true) ? $alert['type'] : 'danger';
                                ?>
                        <div class="alert alert-<?php echo e($alertType); ?> alert-dismissible mtop15" role="alert">
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            <?php echo nl2br(e($alert['message'])); ?>
                        </div>
                        <?php }
                        } ?>

                        <hr class="hr-panel-heading" />

                        <?php if (!empty($license_active)) { ?>
                            <div class="alert alert-success">
                                <i class="fa fa-check-circle"></i>
                                <?php echo e(module_license_l('module_license_active_label', $module)); ?>
                            </div>
                            <?php if (!empty($purchase_code_masked)) { ?>
                                <p><strong><?php echo e(module_license_l('module_license_purchase_code', $module)); ?>:</strong> <?php echo e($purchase_code_masked); ?></p>
                            <?php } ?>
                            <?php echo form_open(module_license_admin_url($module, 'remove')); ?>
                            <button type="submit" class="btn btn-default" onclick="return confirm('<?php echo e(module_license_l('module_license_remove_confirm', $module)); ?>');">
                                <?php echo e(module_license_l('module_license_remove', $module)); ?>
                            </button>
                            <?php echo form_close(); ?>
                            <p class="mtop20">
                                <a href="<?php echo admin_url('modules'); ?>" class="btn btn-primary"><?php echo e(module_license_l('module_license_back_modules', $module)); ?></a>
                            </p>
                        <?php } else { ?>
                            <?php echo form_open(module_license_admin_url($module, 'verify')); ?>
                            <?php echo render_input('purchase_code', 'module_license_purchase_code', '', 'text', ['placeholder' => module_license_l('module_license_purchase_placeholder', $module)]); ?>
                            <button type="submit" class="btn btn-success mtop15"><?php echo e(module_license_l('module_license_activate', $module)); ?></button>
                            <?php echo form_close(); ?>
                            <p class="mtop20">
                                <a href="<?php echo admin_url('modules'); ?>"><?php echo e(module_license_l('module_license_back_modules', $module)); ?></a>
                            </p>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>

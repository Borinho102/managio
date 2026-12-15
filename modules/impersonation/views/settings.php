<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>

<div class="row">
    <div class="col-md-12">
        <?php render_yes_no_option('impersonation_disable',  _l('impersonation_disable')); ?>
    </div>
    <div class="col-md-12">
        <?php render_yes_no_option('impersonation_enabled_customers',  _l('impersonation_enabled_customers')); ?>
    </div>
    <div class="col-md-12">
        <?php render_yes_no_option('impersonation_enabled_staff',  _l('impersonation_enabled_staff')); ?>
    </div>
    <div class="col-md-12">
        <?php render_yes_no_option('impersonation_enabled_quick_impersonation',  _l('impersonation_enabled_quick_impersonation')); ?>
    </div>
</div>
<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Module Name: Impersonation
 * Description: Login seamlessly as any staff or customer.
 * Version: 2.0.1
 * Requires at least: 3.1.0
 * Author: CodeOnString
 * Author URI: https://codecanyon.net/user/codeonstring
 */

require_once __DIR__ .'/vendor/autoload.php';

define('IMPERSONATION_MODULE_NAME', 'impersonation');
define('IMPERSONATION_MODULE_PATH', module_dir_path(IMPERSONATION_MODULE_NAME));

hooks()->add_action('admin_init', 'impersonation_module_init');
hooks()->add_action('admin_init', 'impersonation_register_permissions');
hooks()->add_filter('module_impersonation_action_links', 'module_impersonation_action_links');
hooks()->add_action('admin_navbar_start', 'impersonation_navbar_button_admin');
hooks()->add_action('customers_navigation_start', 'impersonation_navbar_button_customer');
hooks()->add_action('app_admin_footer', 'impersonation_modal_html');
hooks()->add_action('app_admin_head', function () {
    echo '<link href="' . module_dir_url('impersonation', 'assets/style.css') . '" rel="stylesheet" type="text/css">';
});
hooks()->add_action('app_customers_head', function () {
    echo '<link href="' . module_dir_url('impersonation', 'assets/style.css') . '" rel="stylesheet" type="text/css">';
});

function impersonation_module_init()
{
    $CI = &get_instance();

    // add settings section
    $CI->app->add_settings_section_child(
            'configuration',
            'impersonation',
            [
                'name'     => _l('impersonation'),
                'view'     => 'impersonation/settings',
                'position' => 40,
                'icon'     => 'fa-solid fa-people-arrows',
            ]
    );

    if (staff_can('view_log', IMPERSONATION_MODULE_NAME))
    {
        // add item to menu sidebar
        $CI->app_menu->add_sidebar_menu_item(IMPERSONATION_MODULE_NAME, [
            'slug'     => IMPERSONATION_MODULE_NAME,
            'name'     => _l('impersonation_log'),
            'icon'     => 'fa-solid fa-people-arrows',
            'position' => 50,
            'href'     => admin_url('impersonation/log'),
        ]);
    }

    register_activation_hook(IMPERSONATION_MODULE_NAME, 'impersonation_install');
    register_uninstall_hook(IMPERSONATION_MODULE_NAME, 'impersonation_uninstall');
}

function impersonation_register_permissions()
{
    $capabilities = [];
    $capabilities['capabilities'] = [
        'view_log' => _l('impersonation_view_log'),
        'can_impersonate' => _l('impersonation_can_impersonate'),
        'can_clear_log' => _l('impersonation_can_clear_log'),
    ];

    register_staff_capabilities(IMPERSONATION_MODULE_NAME, $capabilities, _l('impersonation'));
}

function module_impersonation_action_links($actions)
{
    if (get_instance()->app_modules->is_active('impersonation'))
    {
        $actions[] = '<a href="' . admin_url('settings?group=impersonation') . '">' . _l('settings') . '</a>';
        $actions[] = '<a href="' . admin_url('impersonation/log') . '">' . _l('impersonation_view_log') . '</a>';
    }

    return $actions;
}

function impersonation_navbar_button_admin()
{
    if(is_admin() || (int)get_option('impersonation_disable') == 0)
    {
        $CI = &get_instance();
        if ($CI->session->has_userdata('original_user'))
        {
            echo '<li class="nav-item">
            <a class="nav-link blinking-impersonation"
                href="' . admin_url('impersonation/stop_impersonation') . '">
                <span class="tw-flex tw-items-center tw-gap-x-2">
                    <i class="fa fa-stop-circle"></i>
                    <span>' . _l('impersonation_stop') . '</span>
                </span>
            </a>
          </li>';
        }
        else
        {
            if((int)get_option('impersonation_disable') == 0) {
                if (staff_can('can_impersonate', IMPERSONATION_MODULE_NAME)) {
                    echo '<li class="nav-item">
                    <a class="nav-link" href="#" data-toggle="modal" data-target="#impersonateModal" title="' . _l('impersonate_user') . '">
                        <span class="tw-flex tw-items-center tw-gap-x-2">
                            <i class="fa fa-people-arrows"></i>
                            <span>' . _l('impersonate') . '</span>
                        </span>
                    </a>
                  </li>';
                }
            }
        }
    }
}

function impersonation_navbar_button_customer()
{
    $CI = &get_instance();
    if ($CI->session->has_userdata('original_user')){
        echo '<li class="customers-nav-item-stop-impersonation">
                <a href="' . site_url('impersonation/clientimpersonation/stop_impersonation') . '" class="blinking-impersonation">
                <i class="fa fa-stop-circle"></i>'._l('impersonation_stop').'
            </a>
        </li>';
    }
}

function impersonation_modal_html()
{
    if((int)get_option('impersonation_disable') == 1 || !staff_can('can_impersonate', IMPERSONATION_MODULE_NAME))
    {
        return;
    }

    $impersonation_staff_enabled    = (int)get_option('impersonation_enabled_staff');
    $impersonation_customers_enabled = (int)get_option('impersonation_enabled_customers');

    // Logic to determine whether to show dropdown or hidden field
    $show_user_type_dropdown = ($impersonation_staff_enabled && $impersonation_customers_enabled);

    // Determine default type if only one is enabled
    $default_user_type = '';
    if (!$show_user_type_dropdown) {
        if ($impersonation_staff_enabled) {
            $default_user_type = 'staff';
        } elseif ($impersonation_customers_enabled) {
            $default_user_type = 'customer';
        }
    }

    $current_url = $_SERVER['REQUEST_URI'];
    if(preg_match('/clients\/client/', $current_url) && (int)get_option('impersonation_enabled_quick_impersonation') == 1)
    {
    ?>
        <script>
            $(function ()
            {
                setTimeout(function(){
                    $('.has-row-options > td > .row-options').each(function () {
                        let firstA = $(this).find('a').first();
                        let onclickVal = firstA.attr('onclick');

                        // Extract the 2nd argument inside contact(x,y)
                        let match = onclickVal.match(/contact\(\s*\d+\s*,\s*(\d+)\s*\)/);

                        if (match) {
                            let data = match[1];

                            // Now append your own <a> with that ID
                            $(this).append(' | <a href="javascript:void(0);" class="quick-impersonation" data-id="' + data + '" data-type="customer"><?= _l('impersonate'); ?></a>');
                        }
                    });
                }, 1500);
            });
        </script>
    <?php
    }
    if(preg_match('/admin\/staff/', $current_url) && (int)get_option('impersonation_enabled_quick_impersonation') == 1)
    {
    ?>
        <script>
            $(function ()
            {
                setTimeout(function(){
                    $('.has-row-options > td > .row-options').each(function () {

                        let firstA = $(this).find('a').first();
                        let hrefVal = firstA.attr('href');        // e.g. "admin/staff/member/1"

                        // Extract last number in the URL
                        let match = hrefVal.match(/(\d+)(?!.*\d)/);

                        if (match) {
                            let data = match[1]; // this will be "1"

                            // Append your custom anchor
                            $(this).append(
                                ' | <a href="javascript:void(0);" class="quick-impersonation" data-id="' +
                                data + '" data-type="staff"><?= _l('impersonate'); ?></a>'
                            );
                        }
                    });
                }, 1500);
            });
        </script>
    <?php } ?>
    <!-- Impersonation Modal Trigger Button -->
    <script>
        $(function ()
        {
            <?php if (!$show_user_type_dropdown): ?>
            setTimeout(function() { fetchImpersonatingUser(); }, 3000);
            <?php endif; ?>
            $('body').append(`
                <div class="modal fade" id="impersonateModal" tabindex="-1" role="dialog" aria-labelledby="impersonateModalLabel">
                    <div class="modal-dialog" role="document">
                        <div class="modal-content">

                            <div class="modal-header">
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">×</span>
                                </button>
                                <h4 class="modal-title">
                                    <span><?= _l('impersonate_user') ?></span>
                                </h4>
                            </div>

                            <div class="modal-body">
                                <?php if ($show_user_type_dropdown): ?>
                                    <div class="form-group">
                                        <label for="impersonate_type"><?= _l('impersonation_user_type') ?></label>
                                        <select id="impersonate_type" name="impersonate_type" class="form-control selectpicker">
                                            <option value=""><?= _l('impersonation_select_user_type') ?></option>
                                            <?php if ($impersonation_staff_enabled): ?>
                                                <option value="staff"><?= _l('impersonation_staff') ?></option>
                                            <?php endif; ?>
                                            <?php if ($impersonation_customers_enabled): ?>
                                                <option value="customer"><?= _l('impersonation_customer') ?></option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                <?php else: ?>
                                    <input type="hidden" id="impersonate_type" name="impersonate_type" value="<?= $default_user_type ?>">
                                <?php endif; ?>

                                <div class="form-group">
                                    <label for="impersonate_user"><?= _l('impersonation_user') ?></label>
                                    <select id="impersonate_user" name="impersonate_user" class="form-control selectpicker" data-live-search="true">
                                        <option value=""><?= _l('impersonation_select_user') ?></option>
                                    </select>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal"><?= _l('impersonation_cancel') ?></button>
                                <button type="button" id="impersonate-btn" class="btn btn-primary"><?= _l('impersonate') ?></button>
                            </div>

                        </div>
                    </div>
                </div>
            `);

            $('#impersonate_type').on('change', function ()
            {
                fetchImpersonatingUser();
            });

            function fetchImpersonatingUser()
            {
                var type = $('#impersonate_type').val();
                var $userSelect = $('#impersonate_user');

                $userSelect.html('<option value=""><?= _l('impersonation_loading') ?></option>');

                if (!type) {
                    $userSelect.empty().append('<option value=""><?= _l('impersonation_select_user') ?></option>');
                    return;
                }

                $.post(admin_url + 'impersonation/get_users_by_type', { type: type }, function (data) {
                    $userSelect.empty().append('<option value=""><?= _l('impersonation_select_user') ?></option>');

                    data.forEach(function (user) {
                        let label = '';

                        if (type === 'staff')
                        {
                            label = user.name;
                            $userSelect.append('<option value="' + user.id + '">' + label + '</option>');
                        }
                        else if (type === 'customer')
                        {
                            label = user.firstname + ' ' + user.lastname + ' (' + user.company + ')';
                            $userSelect.append('<option value="' + user.id + '">' + label + '</option>');
                        }
                    });

                    $userSelect.selectpicker('refresh');
                }, 'json');
            }

            $('#impersonate-btn').on('click', function ()
            {
                const userType = $('#impersonate_type').val();
                const userId = $('#impersonate_user').val();

                if (!userType || !userId)
                {
                    alert('<?= _l('impersonation_empty_filed_error') ?>');
                    return;
                }

                var $this = $(this);
                $this.prop('disabled',true);
                $this.text('<?= _l('impersonation_processing') ?>');

                $.post(admin_url + 'impersonation/impersonate', {
                    impersonate_type: userType,
                    impersonate_user: userId
                }, function (response) {
                    if (response.status)
                    {
                        window.location.href = response.redirect;
                    }
                    else
                    {
                        $this.text('Impersonate');
                        $this.prop('disabled',false);
                        alert(response.message || 'Something went wrong!');
                    }
                }, 'json');
            });

            $(document).on('click','.quick-impersonation',function()
            {
                var userId = $(this).data('id');
                var userType = $(this).data('type');

                if (!userType || !userId)
                {
                    alert('<?= _l('impersonation_empty_filed_error') ?>');
                    return;
                }

                var $this = $(this);
                $this.prop('disabled',true);
                $this.text('<?= _l('impersonation_processing') ?>');

                $.post(admin_url + 'impersonation/impersonate', {
                    impersonate_type: userType,
                    impersonate_user: userId
                }, function (response) {
                    if (response.status)
                    {
                        window.location.href = response.redirect;
                    }
                    else
                    {
                        $this.text('Impersonate');
                        $this.prop('disabled',false);
                        alert(response.message || 'Something went wrong!');
                    }
                }, 'json');
            });
        });
    </script>
    <?php
}

register_language_files(IMPERSONATION_MODULE_NAME, [IMPERSONATION_MODULE_NAME]);
$CI = &get_instance();
if ($CI->session->has_userdata('original_user') && $CI->session->has_userdata('impersonation_log_id'))
{
    require_once(IMPERSONATION_MODULE_PATH . 'activity_log_helper.php');
}
require_once(IMPERSONATION_MODULE_PATH . 'install.php');
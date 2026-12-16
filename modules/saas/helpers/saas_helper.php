<?php defined('BASEPATH') or exit('No direct script access allowed');
define('SAAS_UPDATE_URL', 'https://update.uniquecoder.com/');
define('SAAS_ITEM_ID', '47254047');

function is_super_admin($staffid = '')
{
    /**
     * Checking for current user?
     */
    if (!is_numeric($staffid)) {
        if (isset($GLOBALS['current_user'])) {
            // check if current user admin === 1 and role === 4 (super admin)
            return $GLOBALS['current_user']->admin == 1 && $GLOBALS['current_user']->role == 4;
        }
        $staffid = get_staff_user_id();
    }

    $CI = &get_instance();
    if ($cache = $CI->app_object_cache->get('is-super-admin-' . $staffid)) {
        return $cache === 'yes';
    }

    $CI->db->select('1')
        ->where('admin', 1)
        ->where('role', 4)
        ->where('staffid', $staffid);

    $result = $CI->db->count_all_results(db_prefix() . 'staff') > 0 ? true : false;

    $CI->app_object_cache->add('is-super-admin-' . $staffid, $result ? 'yes' : 'no');

    return is_super_admin($staffid);
}

function all_super_admins()
{
    $CI = &get_instance();
    $CI->db->select('staffid')
        ->where('admin', 1)
        ->where('role', 4);

    $result = $CI->db->get(db_prefix() . 'staff')->result_array();
    $staffids = [];
    foreach ($result as $row) {
        $staffids[] = $row['staffid'];
    }
    return $staffids;
}

function is_super_admin_login($staffid)
{
    $CI = &get_instance();
    $CI->db->select('1')
        ->where('admin', 1)
        ->where('role', 4)
        ->where('staffid', $staffid);

    $result = $CI->db->count_all_results(db_prefix() . 'staff') > 0 ? true : false;
    return $result;
}

function saas_url($url = null)
{
    $saasURI = 'saas';

    if ($url == '' || $url == '/') {
        if ($url == '/') {
            $url = '';
        }

        return site_url($saasURI) . '/';
    }

    return site_url($saasURI . '/' . $url);
}

function init_saas_head($aside = true)
{
    $CI = &get_instance();
    $CI->load->view('saas/includes/head');
    $CI->load->view('saas/includes/header', ['startedTimers' => $CI->misc_model->get_staff_started_timers()]);

    if ($aside == true) {
        $CI->load->view('saas/includes/aside');
    }
}

/**
 * PayIn columns/options live on the master database only.
 */
function saas_is_master_instance()
{
    return function_exists('subdomain') && empty(subdomain());
}

/**
 * Custom PDF catalog row + Invest Logistic assignment.
 */
function saas_ensure_custom_pdf_catalog()
{
    $CI = &get_instance();
    $db = function_exists('saas_master_db') ? saas_master_db() : $CI->db;
    if (empty($db) || !$db->table_exists('tbl_saas_package_module')) {
        return;
    }

    $row = $db->get_where('tbl_saas_package_module', ['module_name' => 'custom_pdf'])->row();
    if (empty($row)) {
        $insert = [
            'module_name' => 'custom_pdf',
            'price'       => 0,
        ];
        if ($db->field_exists('module_title', 'tbl_saas_package_module')) {
            $insert['module_title'] = 'Custom PDF';
        }
        if ($db->field_exists('status', 'tbl_saas_package_module')) {
            $insert['status'] = 'published';
        }
        $db->insert('tbl_saas_package_module', $insert);
    }
}

/**
 * Keep Custom PDF active on tenants whose subscription includes the module.
 */
function saas_ensure_tenant_custom_pdf_module()
{
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    try {
        if (!function_exists('subdomain') || empty(subdomain())) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    $subs = function_exists('get_company_subscription') ? get_company_subscription(null, 'running') : null;
    if (empty($subs) || empty($subs->modules)) {
        return;
    }

    $modules = @unserialize($subs->modules);
    if (!is_array($modules) || !in_array('custom_pdf', $modules, true)) {
        return;
    }

    $CI = &get_instance();
    if (empty($CI->db) || !$CI->db->table_exists(db_prefix() . 'modules')) {
        return;
    }

    $row = $CI->db->where('module_name', 'custom_pdf')->get(db_prefix() . 'modules')->row();
    if (empty($row)) {
        $mod = $CI->app_modules->get('custom_pdf');
        $CI->db->insert(db_prefix() . 'modules', [
            'module_name'       => 'custom_pdf',
            'installed_version' => $mod['headers']['version'] ?? '1.1.2',
            'active'            => 1,
        ]);
        if (function_exists('saas_provision_module_database')) {
            saas_provision_module_database('custom_pdf');
        }
    } elseif ((int) $row->active !== 1) {
        $CI->db->where('module_name', 'custom_pdf')->update(db_prefix() . 'modules', ['active' => 1]);
    }

    if (function_exists('custom_pdf_ensure_upload_dirs')) {
        custom_pdf_ensure_upload_dirs();
    } else {
        $root = FCPATH . 'uploads/tenants/' . subdomain() . '/custom_pdf/';
        if (!is_dir($root)) {
            mkdir($root, 0755, true);
        }
    }
}

/**
 * Assign and activate Custom PDF for Invest Logistic.
 */
function saas_enable_custom_pdf_for_invest_logistic()
{
    if (function_exists('saas_is_master_instance') && !saas_is_master_instance()) {
        return;
    }

    saas_ensure_custom_pdf_catalog();

    $CI = &get_instance();
    $db = function_exists('saas_master_db') ? saas_master_db() : $CI->db;
    if (empty($db) || !$db->table_exists('tbl_saas_companies')) {
        return;
    }

    $company = $db->get_where('tbl_saas_companies', ['domain' => 'invest-logistic'])->row();
    if (empty($company) || empty($company->id)) {
        return;
    }

    $history = null;
    if ($db->table_exists('tbl_saas_companies_history')) {
        $history = $db->where('companies_id', $company->id)
            ->where('active', 1)
            ->order_by('id', 'desc')
            ->get('tbl_saas_companies_history')
            ->row();
    }

    $addModule = function ($serialized) {
        $modules = @unserialize((string) $serialized);
        if (!is_array($modules)) {
            $modules = [];
        }
        if (!in_array('custom_pdf', $modules, true)) {
            $modules[] = 'custom_pdf';
        }

        return serialize(array_values(array_unique($modules)));
    };

    if (!empty($history) && isset($history->modules)) {
        $db->where('id', $history->id)->update('tbl_saas_companies_history', [
            'modules' => $addModule($history->modules),
        ]);
    }

    if ($db->field_exists('modules', 'tbl_saas_companies')) {
        $db->where('id', $company->id)->update('tbl_saas_companies', [
            'modules' => $addModule($company->modules ?? ''),
        ]);
    }

    if (empty($company->db_name) || !function_exists('config_db')) {
        return;
    }

    $tenantDb = config_db($company->db_name);
    if (empty($tenantDb) || $tenantDb === false) {
        return;
    }

    $prefix = db_prefix();
    $modTable = $prefix . 'modules';
    if (!$tenantDb->table_exists($modTable)) {
        return;
    }

    $mod = $tenantDb->where('module_name', 'custom_pdf')->get($modTable)->row();
    if (empty($mod)) {
        $tenantDb->insert($modTable, [
            'module_name'       => 'custom_pdf',
            'installed_version' => '1.1.2',
            'active'            => 1,
        ]);
    } else {
        $tenantDb->where('module_name', 'custom_pdf')->update($modTable, ['active' => 1]);
    }

    $root = FCPATH . 'uploads/tenants/invest-logistic/custom_pdf/';
    foreach (['', 'contract', 'invoice', 'proposals', 'credit_note', 'estimate', 'payment', 'statement', 'project_data'] as $dir) {
        $path = $root . ($dir !== '' ? $dir . '/' : '');
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        $index = rtrim($path, '/') . '/index.html';
        if (!is_file($index)) {
            file_put_contents($index, '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><p>Directory access is forbidden.</p></body></html>');
        }
    }
}

/**
 * Keep the PayIn invoice gateway available on every tenant, even when the
 * package allowed-modules list does not include it.
 */
function saas_ensure_tenant_payin_module()
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;

    if (!function_exists('subdomain') || empty(subdomain())) {
        return;
    }

    $CI = &get_instance();
    if (empty($CI->db) || !$CI->db->table_exists(db_prefix() . 'modules')) {
        return;
    }

    $row = $CI->db->get_where(db_prefix() . 'modules', ['module_name' => 'payin'])->row();
    if (empty($row)) {
        $CI->db->insert(db_prefix() . 'modules', [
            'module_name'       => 'payin',
            'installed_version' => '1.0.0',
            'active'            => 1,
        ]);
    } elseif ((int) $row->active !== 1) {
        $CI->db->where('module_name', 'payin')->update(db_prefix() . 'modules', ['active' => 1]);
    }

    if (!defined('PAYIN_MODULE_NAME')) {
        $file = APP_MODULES_PATH . 'payin/payin.php';
        if (is_file($file)) {
            include_once $file;
        }
    }
}

function saas_seed_tenant_payin_gateway_options()
{
    if (!function_exists('subdomain') || empty(subdomain()) || !function_exists('add_option')) {
        return;
    }

    $company = function_exists('get_company_subscription') ? get_company_subscription() : null;
    $base = function_exists('ConfigItems') ? trim((string) ConfigItems('payin_api_base_url')) : '';

    $defaults = [
        'paymentmethod_payin_label'              => 'PayIn Wallet',
        'paymentmethod_payin_currencies'         => 'XAF',
        'paymentmethod_payin_enable_wallet'      => '1',
        'paymentmethod_payin_enable_pawapay'     => '1',
        'paymentmethod_payin_initialized'        => '1',
        'paymentmethod_payin_default_selected'   => get_option('paymentmethod_payin_default_selected') ?: '0',
    ];
    if ($base !== '') {
        $defaults['paymentmethod_payin_api_base_url'] = $base;
    }
    if (!empty($company->payin_user_id)) {
        $defaults['paymentmethod_payin_payin_user_id'] = (string) $company->payin_user_id;
    }
    if (!empty($company->payin_merchant_id)) {
        $defaults['paymentmethod_payin_payin_merchant_id'] = (string) $company->payin_merchant_id;
    }

    foreach ($defaults as $name => $value) {
        $current = get_option($name);
        if ($current === false || $current === '') {
            add_option($name, $value);
            if (get_option($name) === false || get_option($name) === '') {
                update_option($name, $value);
            }
        }
    }

    if (get_option('paymentmethod_payin_active') === false || get_option('paymentmethod_payin_active') === '') {
        add_option('paymentmethod_payin_active', '0');
    }
}

/**
 * Ensure Mailbox stays active + menu-visible on tenants that include it
 * in their subscription. Company details can list Mailbox while the tenant
 * DB still has it inactive (license auto-deactivate) or mailbox_enabled=0
 * (install skipped during SaaS provision).
 */
function saas_ensure_tenant_mailbox_module()
{
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    try {
        if (!function_exists('subdomain') || empty(subdomain())) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    $subs = function_exists('get_company_subscription') ? get_company_subscription(null, 'running') : null;
    if (empty($subs) || empty($subs->modules)) {
        return;
    }

    $modules = @unserialize($subs->modules);
    if (!is_array($modules) || !in_array('mailbox', $modules, true)) {
        return;
    }

    $CI = &get_instance();
    if (empty($CI->app_modules)) {
        return;
    }

    // Reactivate if a prior license gate turned it off.
    $row = $CI->db->where('module_name', 'mailbox')->get(db_prefix() . 'modules')->row();
    if (empty($row)) {
        $mod = $CI->app_modules->get('mailbox');
        $CI->db->insert(db_prefix() . 'modules', [
            'module_name'       => 'mailbox',
            'installed_version' => $mod['headers']['version'] ?? '1.0.0',
            'active'            => 1,
        ]);
        if (function_exists('saas_provision_module_database')) {
            saas_provision_module_database('mailbox');
        }
    } elseif ((int) $row->active !== 1) {
        $CI->db->where('module_name', 'mailbox')->update(db_prefix() . 'modules', ['active' => 1]);
        if (function_exists('saas_provision_module_database')) {
            saas_provision_module_database('mailbox');
        }
    }

    if (function_exists('update_option') && get_option('mailbox_enabled') !== '1') {
        update_option('mailbox_enabled', '1');
    }

    // Tables missing => run install once so /admin/mailbox does not 500.
    if (!$CI->db->table_exists(db_prefix() . 'mail_inbox')
        && function_exists('saas_provision_module_database')) {
        saas_provision_module_database('mailbox');
    }
}

/**
 * Idempotent PayIn schema for SaaS 1.2.7.
 * Safe to call on every master admin request so the upgrade no longer depends
 * on the SaaS interstitial or Setup → Modules → Upgrade Database.
 */
function saas_ensure_payin_schema()
{
    if (!saas_is_master_instance()) {
        return false;
    }

    $CI = &get_instance();
    if (empty($CI->db) || !$CI->db->table_exists('tbl_saas_companies')) {
        return false;
    }

    if (!$CI->db->field_exists('payin_user_id', 'tbl_saas_companies')) {
        $CI->db->query('ALTER TABLE `tbl_saas_companies` ADD `payin_user_id` INT NULL DEFAULT NULL');
    }
    if (!$CI->db->field_exists('payin_merchant_id', 'tbl_saas_companies')) {
        $CI->db->query('ALTER TABLE `tbl_saas_companies` ADD `payin_merchant_id` INT NULL DEFAULT NULL');
    }
    if (!$CI->db->field_exists('payin_provisioned_at', 'tbl_saas_companies')) {
        $CI->db->query('ALTER TABLE `tbl_saas_companies` ADD `payin_provisioned_at` DATETIME NULL DEFAULT NULL');
    }

    if ($CI->db->table_exists('tbl_saas_payment_methods')) {
        $exists = $CI->db->get_where('tbl_saas_payment_methods', ['gateway_name' => 'payin'])->row();
        if (empty($exists)) {
            $CI->db->query("INSERT INTO `tbl_saas_payment_methods`
                (`gateway_name`, `icon`, `field_1`, `field_2`, `field_3`, `field_4`, `field_5`,
                 `link`, `fixed_fee`, `percentage_fee`, `modal`, `status`, `created_at`, `updated_at`)
            VALUES (
                'payin',
                '<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 48 48\" width=\"60px\" height=\"60px\">
                    <rect width=\"48\" height=\"48\" rx=\"8\" fill=\"#0F766E\"/>
                    <text x=\"50%\" y=\"55%\" dominant-baseline=\"middle\" text-anchor=\"middle\"
                          font-family=\"Arial,sans-serif\" font-weight=\"bold\" font-size=\"11\"
                          fill=\"#fff\">PayIn</text>
                </svg>',
                'payin_api_base_url',
                'payin_client_id',
                'payin_client_secret|password',
                'payin_enable_wallet|checkbox',
                'payin_enable_pawapay|checkbox',
                NULL,
                NULL,
                NULL,
                'No',
                'active',
                NOW(),
                NOW()
            );");
        }
    }

    if ($CI->db->table_exists('tbl_saas_packages') && !$CI->db->field_exists('currency', 'tbl_saas_packages')) {
        $CI->db->query("ALTER TABLE `tbl_saas_packages` ADD `currency` VARCHAR(10) NULL DEFAULT NULL");
    }

    if (function_exists('add_option')) {
        add_option('saas_default_currency', 'XAF');
        if (get_option('saas_payin_perfex_gateway_bootstrapped') != '1') {
            add_option('paymentmethod_payin_active', '1');
            update_option('paymentmethod_payin_active', '1');
            add_option('saas_payin_perfex_gateway_bootstrapped', '1');
        }
    }

    $options = [
        'payin_api_base_url'   => '',
        'payin_client_id'      => '',
        'payin_client_secret'  => '',
        'payin_enable_wallet'  => '1',
        'payin_enable_pawapay' => '1',
        'payin_sso_key'        => 'managio',
        'payin_sso_secret'     => '',
    ];

    foreach ($options as $name => $value) {
        if (function_exists('add_option')) {
            add_option($name, $value);
            continue;
        }
        $existing = $CI->db->get_where(db_prefix() . 'options', ['name' => $name])->row();
        if (empty($existing)) {
            $CI->db->insert(db_prefix() . 'options', [
                'name'     => $name,
                'value'    => $value,
                'autoload' => 1,
            ]);
        }
    }

    return true;
}

/**
 * Ensure flutex_admin_api staff columns exist on a single tenant database.
 */
function saas_ensure_flutex_staff_columns($db_name)
{
    if (empty($db_name) || !is_string($db_name)) {
        return false;
    }

    if (!function_exists('config_db')) {
        return false;
    }

    $tenantDb = config_db($db_name);
    if (empty($tenantDb) || $tenantDb === false) {
        log_message('error', '[saas_ensure_flutex_staff_columns] cannot connect db=' . $db_name);
        return false;
    }

    $staffTable = db_prefix() . 'staff';
    if (!$tenantDb->table_exists($staffTable)) {
        return false;
    }

    if (!$tenantDb->field_exists('flutex_api_key', $staffTable)) {
        $tenantDb->query('ALTER TABLE `' . $staffTable . '` ADD `flutex_api_key` TEXT NULL DEFAULT NULL AFTER `password`');
    }
    if (!$tenantDb->field_exists('fcm_token', $staffTable)) {
        $tenantDb->query('ALTER TABLE `' . $staffTable . '` ADD `fcm_token` TEXT NULL DEFAULT NULL AFTER `flutex_api_key`');
    }

    return true;
}

/**
 * Per-currency module pricing table (master database only).
 * Idempotently creates it so that saving module prices never silently fails
 * when the module database upgrade has not been run yet.
 */
function saas_ensure_module_prices_schema()
{
    if (!saas_is_master_instance()) {
        return false;
    }

    $CI = &get_instance();
    if (empty($CI->db)) {
        return false;
    }

    $table = db_prefix() . 'saas_package_module_prices';
    if ($CI->db->table_exists($table)) {
        return true;
    }

    try {
        $CI->db->query("CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `package_module_price_id` INT NOT NULL AUTO_INCREMENT,
            `package_module_id` INT NOT NULL,
            `currency` VARCHAR(10) NOT NULL,
            `billing_cycle` VARCHAR(50) NULL DEFAULT NULL,
            `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            PRIMARY KEY (`package_module_price_id`),
            KEY `idx_saas_pmp_module` (`package_module_id`),
            KEY `idx_saas_pmp_currency` (`currency`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;");

        return $CI->db->table_exists($table);
    } catch (Throwable $e) {
        log_message('error', '[saas] saas_ensure_module_prices_schema error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Ensure flutex_admin_api staff columns on all tenant databases (including seed).
 */
function saas_ensure_flutex_staff_schema()
{
    if (!saas_is_master_instance()) {
        return false;
    }

    $CI = &get_instance();
    if (empty($CI->db) || !$CI->db->table_exists('tbl_saas_companies')) {
        return false;
    }

    $companies = $CI->db
        ->select('db_name')
        ->from('tbl_saas_companies')
        ->where('db_name IS NOT NULL', null, false)
        ->where('db_name !=', '')
        ->get()
        ->result();

    if (empty($companies)) {
        return true;
    }

    foreach ($companies as $company) {
        saas_ensure_flutex_staff_columns($company->db_name);
    }

    return true;
}

/**
 * Default SaaS welcome email body (includes login credentials).
 */
function saas_welcome_email_message()
{
    return 'Dear {name},<br/><br/>
Thank you for registering on the <b>{companyname}</b> platform. We are happy to have you on board.<br/><br/>
Please keep your account credentials safe:<br/><br/>
<b>Company URL:</b> <a href="{company_url}">{company_url}</a><br/>
<b>Admin URL:</b> <a href="{admin_url}">{admin_url}</a><br/>
<b>Subdomain:</b> {domain}<br/>
<b>Email / Username:</b> {email}<br/>
<b>Password:</b> {password}<br/>
<b>Phone:</b> {mobile}<br/>
<b>Package:</b> {package_name}<br/><br/>
You can log in using the Admin URL above with your email and password.<br/><br/>
Please let us know if you have any questions or concerns. We are always happy to help.<br/><br/>
Best regards,<br/>
{email_signature}<br/>
(This is an automated email, so please do not reply to this.)';
}

/**
 * Default SaaS credentials email body.
 */
function saas_credentials_email_message()
{
    return 'Dear {name},<br/><br/>
<strong>IMPORTANT — Your login details</strong><br/><br/>
Thank you for registering on the <b>{companyname}</b> platform.<br/><br/>
Please save this email. Below are the credentials you need to access your account:<br/><br/>
<b>Company URL:</b> <a href="{company_url}">{company_url}</a><br/>
<b>Admin URL:</b> <a href="{admin_url}">{admin_url}</a><br/>
<b>Subdomain:</b> {domain}<br/>
<b>Email / Username:</b> {email}<br/>
<b>Password:</b> {password}<br/>
<b>Phone:</b> {mobile}<br/>
<b>Address:</b> {address}<br/>
<b>Package:</b> {package_name}<br/><br/>
You can log in using the Admin URL above with your email and password.<br/><br/>
Best regards,<br/>
{email_signature}<br/>
(This is an automated email, so please do not reply to this.)';
}

/**
 * Ensure SaaS welcome/credentials templates exist and are active
 * (works on public registration — no admin Upgrade click required).
 */
function saas_ensure_credentials_email_template()
{
    static $ensured = false;
    if ($ensured) {
        return true;
    }

    if (!function_exists('saas_is_master_instance') || !saas_is_master_instance()) {
        return false;
    }

    if (!function_exists('get_row') || !function_exists('create_email_template') || !function_exists('db_prefix')) {
        return false;
    }

    $CI = &get_instance();
    $table = db_prefix() . 'emailtemplates';

    $templates = [
        'saas-welcome-mail' => [
            'subject' => 'Welcome aboard',
            'name'    => 'SaaS Welcome Email',
            'message' => saas_welcome_email_message(),
        ],
        'saas-credentials-mail' => [
            // Distinct subject so providers do not collapse this with the welcome mail.
            'subject' => 'Your login details — keep this email',
            'name'    => 'SaaS Account Credentials',
            'message' => saas_credentials_email_message(),
        ],
        'saas-token-activate-account' => [
            'subject' => 'Activate your account',
            'name'    => 'SaaS Token Activate Account',
            'message' => 'Dear {name},<br/><br/>
Thank you for registering on the <b>{companyname}</b> platform. We are happy to have you on board.<br/><br/>
To verify your account please use activation code: {activation_token}<br/><br/>
<a href="{activation_url}">Activate your account</a><br/><br/>
Best regards,<br/>
{email_signature}',
        ],
        'saas-assign-new-package' => [
            'subject' => 'New Package',
            'name'    => 'SaaS Assign New Package',
            'message' => 'Dear {name},<br/><br/>
We have assigned a new package to your account.<br/><br/>
<b>Package:</b> {package_name}<br/><br/>
Best regards,<br/>
{email_signature}',
        ],
        'saas-company-expiration-email' => [
            'subject' => '[Attention needed] - Company Expiration Reminder',
            'name'    => 'Company Expiration Email',
            'message' => 'Dear {name},<br/><br/>
Your company will expire on {expiration_date}. Please renew to avoid interruption.<br/><br/>
<a href="{company_url}">Renew your company</a><br/><br/>
Best regards,<br/>
{email_signature}',
        ],
        'saas-inactive-company-email' => [
            'subject' => '[Attention] - your company is inactive',
            'name'    => 'Inactive Company Email',
            'message' => 'Dear {name},<br/><br/>
Your company expired on {expiration_date} and is now inactive. Please renew to restore access.<br/><br/>
<a href="{company_url}">Renew your company</a><br/><br/>
Best regards,<br/>
{email_signature}',
        ],
    ];

    $password_block = '<br/><br/>
Here are your account credentials. Please keep them safe:<br/><br/>
<b>Company URL:</b> <a href="{company_url}">{company_url}</a><br/>
<b>Admin URL:</b> <a href="{admin_url}">{admin_url}</a><br/>
<b>Subdomain:</b> {domain}<br/>
<b>Email / Username:</b> {email}<br/>
<b>Password:</b> {password}<br/>
<b>Package:</b> {package_name}<br/>';

    $ok = true;
    foreach ($templates as $slug => $tpl) {
        $exists = get_row($table, ['slug' => $slug, 'language' => 'english']);
        if (empty($exists)) {
            $exists = get_row($table, ['slug' => $slug]);
        }
        if (empty($exists)) {
            create_email_template($tpl['subject'], $tpl['message'], 'saas', $tpl['name'], $slug);
            $exists = get_row($table, ['slug' => $slug, 'language' => 'english']);
            if (empty($exists)) {
                $exists = get_row($table, ['slug' => $slug]);
            }
        }

        if (empty($exists)) {
            log_message('error', '[saas] email template could not be created: ' . $slug);
            $ok = false;
            continue;
        }

        // Keep credentials subject distinct (dedupe-safe) without wiping custom subjects.
        if ($slug === 'saas-credentials-mail') {
            $CI->db->where('slug', $slug);
            $CI->db->where('subject', 'Your account credentials');
            $CI->db->update($table, ['subject' => $tpl['subject']]);
        }

        // Older / empty language variants omitted login credentials — fix ALL languages.
        if ($slug === 'saas-welcome-mail' || $slug === 'saas-credentials-mail') {
            $rows = $CI->db->where('slug', $slug)->get($table)->result();
            foreach ($rows as $row) {
                $message = (string) ($row->message ?? '');
                $update = [];
                if (trim($message) === '') {
                    $update['message'] = $tpl['message'];
                } elseif (strpos($message, '{password}') === false) {
                    $update['message'] = rtrim($message) . $password_block;
                }
                if (!empty($update)) {
                    $CI->db->where('emailtemplateid', $row->emailtemplateid)->update($table, $update);
                }
            }
        }

        $CI->db->where('slug', $slug);
        $CI->db->where('active', 0);
        $CI->db->update($table, ['active' => 1]);
    }

    // Keep Perfex client welcome template active for /authentication/register.
    if ($CI->db->table_exists($table)) {
        $CI->db->where('slug', 'new-client-created');
        $CI->db->where('active', 0);
        $CI->db->update($table, ['active' => 1]);
    }

    $ensured = $ok;

    return $ok;
}

/**
 * Send credentials (first) + welcome emails after SaaS registration.
 * Never throws — signup must succeed even if mail fails.
 *
 * @param int         $company_id
 * @param string|null $plain_password
 * @return bool True if credentials email was sent (template or plain fallback)
 */
function saas_send_signup_emails($company_id, $plain_password = null)
{
    $credentials_sent = false;

    try {
        if (function_exists('saas_ensure_credentials_email_template')) {
            saas_ensure_credentials_email_template();
        }

        $CI = &get_instance();
        if (empty($CI->saas_model)) {
            $CI->load->model('saas/saas_model');
        }

        // Credentials first — most important; welcome success must not skip this.
        if (method_exists($CI->saas_model, 'send_credentials_email')) {
            $credentials_sent = (bool) $CI->saas_model->send_credentials_email($company_id, true, $plain_password);
        }

        if (!$credentials_sent) {
            $credentials_sent = (bool) saas_send_plain_credentials_email($company_id, $plain_password);
            if (!$credentials_sent) {
                log_message('error', '[saas] credentials email failed for company_id=' . $company_id);
            }
        }

        // Welcome is informational; failure must not block credentials (already handled).
        if (method_exists($CI->saas_model, 'send_welcome_email')) {
            try {
                $CI->saas_model->send_welcome_email($company_id, true, $plain_password);
            } catch (Throwable $e) {
                log_message('error', '[saas] welcome email after credentials: ' . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        log_message('error', '[saas] saas_send_signup_emails: ' . $e->getMessage());
        try {
            $credentials_sent = (bool) saas_send_plain_credentials_email($company_id, $plain_password);
        } catch (Throwable $e2) {
            log_message('error', '[saas] fallback credentials email failed: ' . $e2->getMessage());
        }
    }

    return $credentials_sent;
}

/**
 * Last-resort credentials email that does not depend on Perfex templates.
 *
 * @param int|object  $company
 * @param string|null $plain_password
 * @return bool
 */
function saas_send_plain_credentials_email($company, $plain_password = null)
{
    if (is_numeric($company)) {
        $company = function_exists('get_row') ? get_row('tbl_saas_companies', ['id' => $company]) : null;
    }
    if (empty($company) || empty($company->email)) {
        log_message('error', '[saas] plain credentials email missing company/email');
        return false;
    }

    $CI = &get_instance();
    $CI->load->config('email');

    $company_url = function_exists('companyUrl') ? companyUrl($company->domain ?? '') : base_url();
    $admin_url = rtrim($company_url, '/') . '/admin';
    $password = ($plain_password !== null && $plain_password !== '') ? $plain_password : ($company->password ?? '');
    $name = $company->name ?? '';
    $from_email = get_option('smtp_email');
    if (empty($from_email) || (function_exists('valid_email') && !valid_email($from_email))) {
        log_message('error', '[saas] plain credentials email: smtp_email is not configured on master');
        return false;
    }
    $from_name = get_option('companyname') ?: 'CRM';

    $message = 'Dear ' . html_escape($name) . ',<br/><br/>'
        . 'Thank you for registering. Here are your account credentials:<br/><br/>'
        . '<b>Company URL:</b> <a href="' . html_escape($company_url) . '">' . html_escape($company_url) . '</a><br/>'
        . '<b>Admin URL:</b> <a href="' . html_escape($admin_url) . '">' . html_escape($admin_url) . '</a><br/>'
        . '<b>Email / Username:</b> ' . html_escape($company->email) . '<br/>'
        . '<b>Password:</b> ' . html_escape($password) . '<br/><br/>'
        . 'You can log in using the Admin URL above with your email and password.<br/><br/>'
        . 'Best regards,<br/>' . html_escape($from_name);

    $CI->email->clear(true);
    $CI->email->from($from_email, $from_name);
    $CI->email->to($company->email);
    $CI->email->subject('Your login details — keep this email');
    $CI->email->message($message);

    $ok = (bool) $CI->email->send(true);
    if (!$ok) {
        log_message('error', '[saas] plain credentials email failed for ' . $company->email);
    } else {
        log_activity('Email Sent To [Email: ' . $company->email . ', Template: SaaS credentials fallback]');
    }

    return $ok;
}

/**
 * Email option keys copied from master to tenant databases.
 */
function saas_master_email_option_keys()
{
    return [
        'mail_engine',
        'email_protocol',
        'smtp_host',
        'smtp_port',
        'smtp_email',
        'smtp_username',
        'smtp_password',
        'smtp_encryption',
        'smtp_email_charset',
        'microsoft_mail_client_id',
        'microsoft_mail_client_secret',
        'microsoft_mail_azure_tenant_id',
        'microsoft_mail_refresh_token',
        'google_mail_client_id',
        'google_mail_client_secret',
        'google_mail_refresh_token',
        'zeptomail_api_key',
        'email_header',
        'email_footer',
        'email_signature',
        'bcc_emails',
    ];
}

/**
 * Build mailer config from posted SMTP settings (for test sends without saving).
 *
 * @param array $settings Posted settings[...] from the email form
 * @return array|null
 */
function saas_build_email_config_from_post(array $settings)
{
    if (empty($settings)) {
        return null;
    }

    $CI = &get_instance();
    $pick = static function ($key, $fallback = '') use ($settings) {
        if (array_key_exists($key, $settings) && $settings[$key] !== null && $settings[$key] !== '') {
            return $settings[$key];
        }

        return get_option($key) ?: $fallback;
    };

    $mailEngine = $pick('mail_engine', 'phpmailer');
    $protocol   = $pick('email_protocol', 'smtp');

    $config = [
        'useragent' => $mailEngine,
        'protocol'  => $protocol === 'zeptomail' ? 'smtp' : $protocol,
        'mailpath'  => '/usr/bin/sendmail',
        'wordwrap'  => true,
        'mailtype'  => 'html',
        'validate'  => false,
        'priority'  => 3,
        'newline'   => "\r\n",
        'crlf'      => "\r\n",
        'encoding'  => '8bit',
        'smtp_timeout' => 30,
        'smtp_debug'   => 0,
        'smtp_auto_tls' => false,
        'smtp_conn_options' => [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ],
    ];

    $charset = strtoupper((string) $pick('smtp_email_charset', 'utf-8'));
    if ($charset === '' || strcasecmp($charset, 'utf8') === 0) {
        $charset = 'utf-8';
    }
    $config['charset'] = $charset;

    if ($protocol === 'zeptomail') {
        $config['smtp_host']   = 'smtp.zeptomail.com';
        $config['smtp_port']   = 587;
        $config['smtp_user']   = 'emailapikey';
        $config['smtp_crypto'] = 'tls';
        $rawKey = array_key_exists('zeptomail_api_key', $settings) && $settings['zeptomail_api_key'] !== ''
            ? $settings['zeptomail_api_key']
            : get_option('zeptomail_api_key');
        if (array_key_exists('zeptomail_api_key', $settings) && $settings['zeptomail_api_key'] !== '') {
            $pass = trim((string) $settings['zeptomail_api_key']);
        } else {
            $decKey = !empty($rawKey) ? $CI->encryption->decrypt($rawKey) : '';
            if ($decKey === false || $decKey === null || $decKey === '') {
                log_message('error', '[saas] zeptomail_api_key decrypt failed or empty');
                $pass = '';
            } else {
                $pass = trim((string) $decKey);
            }
        }
        if ($pass !== '' && stripos($pass, 'zoho-enczapikey') === 0) {
            $pass = trim(substr($pass, strlen('zoho-enczapikey')));
        }
        $config['smtp_pass']         = $pass;
        $config['zeptomail_api_key'] = $config['smtp_pass'];
    } else {
        $config['smtp_host'] = trim((string) $pick('smtp_host'));
        $config['smtp_port'] = trim((string) $pick('smtp_port'));
        $config['smtp_crypto'] = $pick('smtp_encryption');
        $username = trim((string) $pick('smtp_username'));
        $config['smtp_user'] = $username !== '' ? $username : trim((string) $pick('smtp_email'));

        if (array_key_exists('smtp_password', $settings) && $settings['smtp_password'] !== '') {
            $config['smtp_pass'] = $settings['smtp_password'];
        } else {
            $stored = get_option('smtp_password');
            $dec    = !empty($stored) ? $CI->encryption->decrypt($stored) : '';
            if ($dec === false || $dec === null) {
                log_message('error', '[saas] smtp_password decrypt failed');
                $config['smtp_pass'] = '';
            } else {
                $config['smtp_pass'] = (string) $dec;
            }
        }

        $config['zeptomail_api_key'] = $CI->encryption->decrypt(get_option('zeptomail_api_key'));
    }

    if ($protocol === 'microsoft') {
        $config['client_id']     = $pick('microsoft_mail_client_id');
        if (array_key_exists('microsoft_mail_client_secret', $settings) && $settings['microsoft_mail_client_secret'] !== '') {
            $config['client_secret'] = $settings['microsoft_mail_client_secret'];
        } else {
            $config['client_secret'] = $CI->encryption->decrypt(get_option('microsoft_mail_client_secret'));
        }
        $config['tenant_id']     = $pick('microsoft_mail_azure_tenant_id');
        $config['refresh_token'] = $pick('microsoft_mail_refresh_token');
    }

    if ($protocol === 'google') {
        $config['client_id']     = $pick('google_mail_client_id');
        if (array_key_exists('google_mail_client_secret', $settings) && $settings['google_mail_client_secret'] !== '') {
            $config['client_secret'] = $settings['google_mail_client_secret'];
        } else {
            $config['client_secret'] = $CI->encryption->decrypt(get_option('google_mail_client_secret'));
        }
        $config['refresh_token'] = $pick('google_mail_refresh_token');
    }

    return $config;
}

/**
 * Send a test email using current or posted SMTP settings.
 *
 * @param string     $to
 * @param array|null $postedSettings
 * @return array{success:bool,debug?:string}
 */
function saas_send_smtp_test_email($to, $postedSettings = null)
{
    $CI = &get_instance();
    if (empty($to) || (function_exists('valid_email') && !valid_email($to))) {
        return ['success' => false, 'debug' => 'Invalid recipient email address.'];
    }

    $header  = array_key_exists('email_header', (array) $postedSettings)
        ? ($postedSettings['email_header'] ?? '')
        : get_option('email_header');
    $footer  = array_key_exists('email_footer', (array) $postedSettings)
        ? ($postedSettings['email_footer'] ?? '')
        : get_option('email_footer');
    $fromEmail = !empty($postedSettings['smtp_email'])
        ? $postedSettings['smtp_email']
        : get_option('smtp_email');
    if (empty($fromEmail) || (function_exists('valid_email') && !valid_email($fromEmail))) {
        return ['success' => false, 'debug' => 'SMTP email address (From) is not configured.'];
    }

    $template = new StdClass();
    $template->message  = $header . 'This is a test SMTP email from Managio.<br />If you received this message, your SMTP settings are configured correctly.' . $footer;
    $template->fromname = get_option('companyname') !== '' ? get_option('companyname') : 'Managio';
    $template->subject  = 'SMTP Setup Testing';
    $template          = parse_email_template($template);

    hooks()->do_action('before_send_test_smtp_email');

    $CI->load->config('email');
    $config = is_array($postedSettings) ? saas_build_email_config_from_post($postedSettings) : null;
    if (!empty($config)) {
        $CI->email->initialize($config);
    } else {
        $CI->email->initialize();
    }

    $GLOBALS['debug'] = '';
    if (get_option('mail_engine') === 'phpmailer' || (!empty($config['useragent']) && $config['useragent'] === 'phpmailer')) {
        $CI->email->set_debug_output(function ($err) {
            if (!isset($GLOBALS['debug'])) {
                $GLOBALS['debug'] = '';
            }
            $GLOBALS['debug'] .= $err . '<br />';
            return $err;
        });
        $CI->email->set_smtp_debug(3);
    }

    $CI->email->clear(true);
    $CI->email->set_newline(config_item('newline'));
    $CI->email->set_crlf(config_item('crlf'));
    $CI->email->from($fromEmail, $template->fromname);
    $CI->email->to($to);

    $bcc = !empty($postedSettings['bcc_emails']) ? $postedSettings['bcc_emails'] : get_option('bcc_emails');
    if (!empty($bcc)) {
        $CI->email->bcc($bcc);
    }

    $CI->email->subject($template->subject);
    $CI->email->message($template->message);

    $sent = (bool) $CI->email->send(true);
    if ($sent) {
        hooks()->do_action('smtp_test_email_success');
        return ['success' => true];
    }

    hooks()->do_action('smtp_test_email_failed');
    $debug = $CI->email->print_debugger() . (isset($GLOBALS['debug']) ? $GLOBALS['debug'] : '');

    return [
        'success' => false,
        'debug'   => $debug,
        'hint'    => saas_smtp_test_error_hint($debug),
    ];
}

/**
 * Human-readable hint for common SMTP test failures (Zoho, Gmail, etc.).
 */
function saas_smtp_test_error_hint($debug)
{
    $debug = strip_tags((string) $debug);
    $lower = strtolower($debug);

    if (strpos($lower, 'unusual sending activity') !== false || strpos($lower, 'unblockme') !== false) {
        return _l('smtp_test_hint_zoho_blocked');
    }

    if (strpos($lower, 'authentication failed') !== false || strpos($lower, '535') !== false) {
        if (strpos($lower, 'zeptomail') !== false || get_option('email_protocol') === 'zeptomail') {
            return _l('smtp_test_hint_zeptomail_auth_failed');
        }

        return _l('smtp_test_hint_auth_failed');
    }

    if (strpos($lower, 'could not connect') !== false || strpos($lower, 'connection refused') !== false) {
        return _l('smtp_test_hint_connection_failed');
    }

    if (strpos($lower, 'data not accepted') !== false && strpos($lower, 'authentication successful') !== false) {
        return _l('smtp_test_hint_provider_rejected');
    }

    return _l('smtp_test_hint_generic');
}

/**
 * Whether the current instance has usable mail settings for its protocol.
 */
function saas_tenant_email_settings_ready()
{
    $protocol = (string) get_option('email_protocol');
    $from     = trim((string) get_option('smtp_email'));
    if ($from === '') {
        return false;
    }

    if ($protocol === 'zeptomail') {
        $key = get_option('zeptomail_api_key');

        return $key !== '' && $key !== null && $key !== false;
    }

    if (in_array($protocol, ['microsoft', 'google'], true)) {
        return true;
    }

    if ($protocol === 'mail' || $protocol === 'sendmail') {
        return true;
    }

    // Classic SMTP
    return trim((string) get_option('smtp_host')) !== ''
        && trim((string) get_option('smtp_password')) !== '';
}

/**
 * Fingerprint of master email options (stored on master DB).
 */
function saas_compute_email_settings_fingerprint_from_values(array $values)
{
    $parts = [];
    foreach (saas_master_email_option_keys() as $name) {
        $parts[] = $name . '=' . (string) ($values[$name] ?? '');
    }

    return md5(implode('|', $parts));
}

/**
 * Read master email option values (name => value).
 *
 * @return array<string,string>
 */
function saas_get_master_email_option_values()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    if (!function_exists('config_db')) {
        return $cache;
    }

    $masterDb = config_db(null, true);
    if (empty($masterDb)) {
        return $cache;
    }

    $optionsTable = db_prefix() . 'options';
    if (!$masterDb->table_exists($optionsTable)) {
        return $cache;
    }

    foreach (saas_master_email_option_keys() as $name) {
        $row = $masterDb->get_where($optionsTable, ['name' => $name])->row();
        $cache[$name] = (!empty($row) && $row->value !== null) ? (string) $row->value : '';
    }

    return $cache;
}

/**
 * Refresh Perfex option cache for the current request after raw DB writes.
 *
 * @param array<string,string> $values
 */
function saas_refresh_option_cache(array $values)
{
    if (empty($values)) {
        return;
    }

    static $map = [];
    static $registered = false;
    $map = array_merge($map, $values);

    if ($registered) {
        return;
    }
    $registered = true;

    hooks()->add_filter('get_option', function ($val, $name) use (&$map) {
        if (array_key_exists($name, $map)) {
            return $map[$name];
        }

        return $val;
    }, 1);
}

/**
 * Persist / refresh master email fingerprint option after SMTP changes.
 */
function saas_update_master_email_settings_fingerprint()
{
    if (!function_exists('saas_is_master_instance') || !saas_is_master_instance()) {
        return;
    }

    $values = [];
    foreach (saas_master_email_option_keys() as $name) {
        $values[$name] = (string) get_option($name);
    }
    $fp = saas_compute_email_settings_fingerprint_from_values($values);
    update_option('saas_email_settings_fingerprint', $fp);
}

/**
 * Copy master SMTP/email settings into a tenant database.
 */
function saas_sync_master_email_settings_to_tenant($db_name = null, $only_if_empty = true)
{
    $CI = &get_instance();

    if (empty($db_name)) {
        if (function_exists('is_subdomain') && is_subdomain() && !empty($CI->db->database)) {
            $db_name = $CI->db->database;
        } else {
            return false;
        }
    }

    if (!function_exists('config_db')) {
        return false;
    }

    $masterDb = config_db(null, true);
    if (empty($masterDb)) {
        return false;
    }

    $isCurrentTenant = (!empty($CI->db->database) && $CI->db->database === $db_name);
    $tenantDb = $isCurrentTenant ? $CI->db : config_db($db_name);
    if (empty($tenantDb)) {
        return false;
    }

    $optionsTable = db_prefix() . 'options';
    if (!$tenantDb->table_exists($optionsTable)) {
        return false;
    }

    $synced = 0;
    $applied = [];
    foreach (saas_master_email_option_keys() as $name) {
        $masterRow = $masterDb->get_where($optionsTable, ['name' => $name])->row();
        $masterVal = (!empty($masterRow) && $masterRow->value !== null) ? (string) $masterRow->value : '';

        // Force mode: clear stale tenant secrets when master has no value for that key.
        if ($masterVal === '') {
            if (!$only_if_empty) {
                $tenantRow = $tenantDb->get_where($optionsTable, ['name' => $name])->row();
                if (!empty($tenantRow) && $tenantRow->value !== '' && $tenantRow->value !== null) {
                    $tenantDb->where('name', $name)->update($optionsTable, ['value' => '']);
                    $synced++;
                    $applied[$name] = '';
                }
            }
            continue;
        }

        $tenantRow = $tenantDb->get_where($optionsTable, ['name' => $name])->row();
        if (empty($tenantRow)) {
            $tenantDb->insert($optionsTable, [
                'name'     => $name,
                'value'    => $masterVal,
                'autoload' => 1,
            ]);
            $synced++;
            $applied[$name] = $masterVal;
        } elseif (!$only_if_empty) {
            if ((string) $tenantRow->value !== $masterVal) {
                $tenantDb->where('name', $name)->update($optionsTable, ['value' => $masterVal]);
                $synced++;
                $applied[$name] = $masterVal;
            }
        } elseif (empty($tenantRow->value)) {
            $tenantDb->where('name', $name)->update($optionsTable, ['value' => $masterVal]);
            $synced++;
            $applied[$name] = $masterVal;
        }
    }

    if ($synced > 0 && $isCurrentTenant) {
        saas_refresh_option_cache($applied);
    }

    return $synced > 0;
}

/**
 * Push master email settings to every tenant company database.
 *
 * @param bool $force When true, overwrite existing tenant SMTP/ZeptoMail values.
 * @return int Number of tenants updated
 */
function saas_sync_master_email_settings_to_all_tenants($force = true)
{
    $CI = &get_instance();
    if (empty($CI->db) || !$CI->db->table_exists('tbl_saas_companies')) {
        return 0;
    }

    if (function_exists('saas_is_master_instance') && !saas_is_master_instance()) {
        return 0;
    }

    saas_update_master_email_settings_fingerprint();

    $companies = $CI->db
        ->select('db_name')
        ->from('tbl_saas_companies')
        ->where('db_name IS NOT NULL', null, false)
        ->where('db_name !=', '')
        ->group_start()
            ->where('for_seed IS NULL', null, false)
            ->or_where('for_seed', 0)
            ->or_where('for_seed', '0')
        ->group_end()
        ->get()
        ->result();

    $updated = 0;
    foreach ($companies as $company) {
        if (empty($company->db_name)) {
            continue;
        }
        try {
            if (saas_sync_master_email_settings_to_tenant($company->db_name, !$force)) {
                $updated++;
            }
        } catch (Throwable $e) {
            log_message('error', '[saas] email sync to ' . $company->db_name . ' failed: ' . $e->getMessage());
        }
    }

    return $updated;
}

/**
 * After master SMTP/email settings are saved, push them to all tenants.
 *
 * @param array $data
 * @param int   $affectedRows
 */
function saas_after_settings_updated_sync_tenant_email($data, $affectedRows = 0)
{
    if (!function_exists('saas_is_master_instance') || !saas_is_master_instance()) {
        return;
    }

    $settings = isset($data['settings']) && is_array($data['settings']) ? $data['settings'] : [];
    if (empty($settings)) {
        return;
    }

    $emailKeys = array_flip(saas_master_email_option_keys());
    $touched   = false;
    foreach ($settings as $name => $_val) {
        if (isset($emailKeys[$name])) {
            $touched = true;
            break;
        }
    }

    if (!$touched) {
        return;
    }

    $count = saas_sync_master_email_settings_to_all_tenants(true);
    log_message('info', '[saas] master email settings pushed to ' . $count . ' tenant(s)');
}

/**
 * On tenant requests, keep SMTP in sync with the working master configuration.
 * Tenants may opt out with option saas_use_own_email_settings = 1.
 */
function saas_ensure_tenant_email_settings()
{
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    if (!function_exists('is_subdomain') || !is_subdomain()) {
        return;
    }

    // Explicit opt-out: tenant manages its own SMTP.
    if ((string) get_option('saas_use_own_email_settings') === '1') {
        if (!saas_tenant_email_settings_ready()) {
            saas_sync_master_email_settings_to_tenant(null, true);
        }

        return;
    }

    if (!function_exists('config_db')) {
        return;
    }

    $masterDb = config_db(null, true);
    if (empty($masterDb)) {
        return;
    }

    $optionsTable = db_prefix() . 'options';
    if (!$masterDb->table_exists($optionsTable)) {
        return;
    }

    $fpRow = $masterDb->get_where($optionsTable, ['name' => 'saas_email_settings_fingerprint'])->row();
    $masterFp = (!empty($fpRow) && $fpRow->value !== '') ? (string) $fpRow->value : '';

    if ($masterFp === '') {
        $masterValues = saas_get_master_email_option_values();
        if (empty($masterValues['smtp_email'])
            && empty($masterValues['zeptomail_api_key'])
            && empty($masterValues['smtp_password'])
            && empty($masterValues['smtp_host'])) {
            return;
        }
        $masterFp = saas_compute_email_settings_fingerprint_from_values($masterValues);
        $existing = $masterDb->get_where($optionsTable, ['name' => 'saas_email_settings_fingerprint'])->row();
        if (empty($existing)) {
            $masterDb->insert($optionsTable, [
                'name'     => 'saas_email_settings_fingerprint',
                'value'    => $masterFp,
                'autoload' => 1,
            ]);
        } else {
            $masterDb->where('name', 'saas_email_settings_fingerprint')->update($optionsTable, ['value' => $masterFp]);
        }
    }

    $localValues = [];
    foreach (saas_master_email_option_keys() as $name) {
        $localValues[$name] = (string) get_option($name);
    }
    $localFp = saas_compute_email_settings_fingerprint_from_values($localValues);

    if ($masterFp === $localFp && saas_tenant_email_settings_ready()) {
        return;
    }

    // Force overwrite so broken/outdated tenant SMTP matches parent Managio.
    saas_sync_master_email_settings_to_tenant(null, false);
}

/**
 * Activate a free (0-price) package at checkout without a payment gateway.
 *
 * @param array    $post_data
 * @param int|null $company_id
 * @return array{handled:bool,success?:bool,redirect?:string,error?:string}
 */
function saas_handle_free_package_checkout($post_data, $company_id = null)
{
    $package_id = (int) ($post_data['package_id'] ?? 0);
    if ($package_id <= 0) {
        return ['handled' => false];
    }

    $billing_cycle = function_exists('saas_normalize_billing_cycle')
        ? saas_normalize_billing_cycle($post_data['billing_cycle'] ?? 'monthly')
        : 'monthly_price';
    $package_info = get_old_result('tbl_saas_packages', ['id' => $package_id], false);
    if (empty($package_info)) {
        return ['handled' => false];
    }

    $amount = function_exists('saas_package_cycle_price')
        ? saas_package_cycle_price($package_info, $billing_cycle)
        : (float) ($package_info->{$billing_cycle} ?? 0);
    $requires_payment = function_exists('saas_package_requires_payment')
        ? saas_package_requires_payment($package_info, $billing_cycle, $amount)
        : $amount > 0;

    if ($requires_payment) {
        return ['handled' => false];
    }

    $company_id = (int) ($company_id ?: ($post_data['companies_id'] ?? 0));
    if ($company_id <= 0) {
        return [
            'handled' => true,
            'success' => false,
            'error'   => _l('company_not_found'),
        ];
    }

    $company_before = get_old_result('tbl_saas_companies', ['id' => $company_id], true);
    $was_pending = !empty($company_before) && ($company_before->status ?? '') === 'pending';

    $CI = &get_instance();
    $CI->load->model('saas/saas_model');

    try {
        $result = $CI->saas_model->update_company_packages([
            'package_id'     => $package_info->id,
            'company_id'     => $company_id,
            'package_name'   => $package_info->name,
            'frequency'      => str_replace('_price', '', $billing_cycle),
            'billing_cycle'  => $billing_cycle,
            'amount'         => $amount,
            'expired_date'   => $post_data['expired_date'] ?? null,
            'payment_method' => 'free',
            'currency'       => function_exists('saas_package_currency') ? saas_package_currency($package_info) : 'XAF',
            'mark_paid'      => true,
        ]);

        if ($result === false) {
            throw new RuntimeException(_l('create_database_error') ?: 'Could not activate this package.');
        }

        if ($was_pending && function_exists('saas_send_signup_emails')) {
            saas_send_signup_emails($company_id);
        }

        $fresh = get_old_result('tbl_saas_companies', ['id' => $company_id], true);
        $redirect = !empty($fresh->domain) && function_exists('companyUrl')
            ? rtrim(companyUrl($fresh->domain), '/') . '/admin'
            : base_url('login');

        return [
            'handled'  => true,
            'success'  => true,
            'redirect' => $redirect,
        ];
    } catch (Throwable $e) {
        log_message('error', '[saas] free checkout: ' . $e->getMessage());
        return [
            'handled' => true,
            'success' => false,
            'error'   => $e->getMessage(),
        ];
    }
}

function saas_maybe_upgrade_database()
{
    if (!saas_is_master_instance()) {
        return;
    }
    if (!function_exists('is_staff_logged_in') || !is_staff_logged_in()) {
        return;
    }

    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    saas_ensure_payin_schema();
    saas_ensure_flutex_staff_schema();
    saas_ensure_credentials_email_template();

    $CI = &get_instance();
    if (empty($CI->app_modules) || !$CI->app_modules->is_database_upgrade_required('saas')) {
        return;
    }
    if (!function_exists('is_admin') || !is_admin()) {
        return;
    }
    if (method_exists($CI->input, 'is_ajax_request') && $CI->input->is_ajax_request()) {
        return;
    }

    try {
        $CI->load->model('saas/saas_model');
        $CI->saas_model->update_version_in_all_company_database();
        $result = $CI->app_modules->upgrade_database(SaaS_MODULE);
        if (is_string($result)) {
            log_message('error', 'SaaS auto-upgrade failed: ' . $result);
            if (function_exists('set_alert')) {
                set_alert('danger', 'SaaS database upgrade failed: ' . $result);
            }
            return;
        }
        if (function_exists('set_alert')) {
            $version = defined('SAAS_VERSION') ? SAAS_VERSION : '1.2.8';
            set_alert('success', 'SaaS database upgraded to ' . $version . ' (PayIn).');
        }
    } catch (Throwable $e) {
        log_message('error', 'SaaS auto-upgrade exception: ' . $e->getMessage());
        if (function_exists('set_alert')) {
            set_alert('danger', 'SaaS database upgrade failed: ' . $e->getMessage());
        }
    }
}

function saas_access()
{
    $CI = &get_instance();
    saas_ensure_payin_schema();
    // Self-heal the per-currency module pricing table on the master database
    // (used by saas/packages/set_module_price to persist per-currency prices).
    saas_ensure_module_prices_schema();

    // If the per-currency pricing table is missing, show an admin warning with an explicit
    // link to run the SaaS module DB upgrade. This is a non-destructive, informational
    // notice so admins know to run the migration if they don't want to keep running
    // with the fallback behavior (conversions only).
    if (empty(subdomain()) && is_super_admin() && !$CI->db->table_exists(db_prefix() . 'saas_package_module_prices')) {
        $upgrade_link = admin_url('modules/upgrade_database/saas');
        set_alert('warning', 'SaaS database missing required table <strong>tbl_saas_package_module_prices</strong>. Please <a href="' . $upgrade_link . '">run the module database upgrade</a> to enable per-currency module pricing.');
    }

    if ($CI->app_modules->is_database_upgrade_required('saas') && !empty(is_super_admin()) && empty(subdomain())) {

        if ($CI->input->post('upgrade_database')) {

            // update version in all company database
            $CI->load->model('saas_model');
            $CI->saas_model->update_version_in_all_company_database();

            $result = $CI->app_modules->upgrade_database(SaaS_MODULE);
            // Possible error
            if (is_string($result)) {
                set_alert('danger', $result);
            } else {
                set_alert('success', 'Database Upgraded Successfully');
            }
            redirect('saas/dashboard');
        }

        die(include_once(module_views_path('saas') . 'settings/db_update_required.php'));
    }

    if (!super_admin_access()) {

        $CI->session->set_flashdata('error', _l('access_denied'));
        redirect('admin/dashboard');
    }
}

/**
 * Is affiliate logged in
 * Supports both SaaS affiliate sessions (affiliate_user_id)
 * and the Affiliate module sessions (affiliate_logged_in).
 * @return boolean
 */
if (!function_exists('is_affiliate_logged_in')) {
    function is_affiliate_logged_in()
    {
        $CI = get_instance();

        return $CI->session->has_userdata('affiliate_user_id')
            || $CI->session->has_userdata('affiliate_logged_in');
    }
}


function is_affiliate($staffid = '')
{
    saas_init();
    $CI = &get_instance();
    $CI->old_db = config_db(true, true);
    $user_id = $CI->session->userdata('affiliate_user_id');
    if ($cache = $CI->app_object_cache->get('is-affiliate-' . $user_id)) {
        return $cache === 'yes';
    }
    $CI->old_db->select('1')
        ->where('activated', 1)
        ->where('is_verified', 1)
        ->where('user_id', $user_id);
    $result = $CI->old_db->count_all_results('tbl_saas_affiliate_users') > 0 ? true : false;
    $CI->app_object_cache->add('is-affiliate-' . $staffid, $result ? 'yes' : 'no');
    return $result;
}

function affiliate_access()
{
    if (!is_affiliate()) {
        $CI = &get_instance();
        $CI->session->set_flashdata('error', _l('access_denied'));
        redirect('affiliate-program');
    }
}

if (!function_exists('saas_capture_affiliate_referral')) {
    /**
     * Persist website referral codes (Affiliate Management + native SaaS).
     */
    function saas_capture_affiliate_referral()
    {
        if (!function_exists('get_instance')) {
            return;
        }
        $CI = get_instance();
        if (!$CI || empty($CI->input) || empty($CI->session)) {
            return;
        }

        $code = $CI->input->get('affiliate_code')
            ?: $CI->input->get('referral_code')
            ?: $CI->input->get('via')
            ?: $CI->input->get('ref')
            ?: $CI->input->post('affiliate_code')
            ?: $CI->input->post('referral_code')
            ?: $CI->input->post('via')
            ?: $CI->input->post('ref');
        if ((!is_string($code) || trim($code) === '') && !empty($_POST['affiliate_code'])) {
            $code = $_POST['affiliate_code'];
        }
        $code = is_string($code) ? trim($code) : '';
        if ($code === '') {
            return;
        }

        $CI->session->set_userdata('affiliate_code', $code);
        $CI->session->set_userdata('referer', $code);
    }
}

if (!function_exists('saas_resolve_referring_affiliate')) {
    /**
     * @return array{type: string, code: string, member?: object, user?: object}|null
     */
    function saas_resolve_referring_affiliate($code = null)
    {
        $CI = get_instance();
        if ($code === null && isset($CI->session)) {
            $code = $CI->session->userdata('affiliate_code') ?: $CI->session->userdata('referer');
        }
        $code = is_string($code) ? trim($code) : '';
        if ($code === '') {
            return null;
        }

        if (function_exists('saas_affiliate_management_active') && saas_affiliate_management_active()) {
            try {
                if (!isset($CI->affiliate_model)) {
                    $CI->load->model('affiliate/affiliate_model');
                }
                if (isset($CI->affiliate_model) && method_exists($CI->affiliate_model, 'get_member_by_code')) {
                    $member = $CI->affiliate_model->get_member_by_code($code);
                    if (!empty($member)) {
                        return ['type' => 'module', 'member' => $member, 'code' => $code];
                    }
                }
            } catch (Throwable $e) {
                log_message('error', 'saas_resolve_referring_affiliate: ' . $e->getMessage());
            }
        }

        $user_info = get_row('tbl_saas_affiliate_users', array('referral_link' => $code));
        if (!empty($user_info)) {
            return ['type' => 'native', 'user' => $user_info, 'code' => $code];
        }

        return null;
    }
}

if (!function_exists('saas_affiliate_register_url')) {
    function saas_affiliate_register_url()
    {
        if (function_exists('saas_affiliate_management_active') && saas_affiliate_management_active()) {
            return site_url('affiliate/authentication_affiliate/register');
        }

        return site_url('affiliate/become');
    }
}

if (!function_exists('saas_affiliate_login_url')) {
    function saas_affiliate_login_url()
    {
        if (function_exists('saas_affiliate_management_active') && saas_affiliate_management_active()) {
            return site_url('affiliate/authentication_affiliate/login');
        }

        return site_url('affiliate');
    }
}

if (!function_exists('saas_affiliate_website_referral_url')) {
    function saas_affiliate_website_referral_url($code)
    {
        $base = rtrim((string) config_item('main_url'), '/');
        if ($base === '') {
            $base = rtrim(site_url(), '/');
        }

        return $base . '/register?affiliate_code=' . rawurlencode((string) $code);
    }
}

if (!function_exists('saas_frontcms_menu_has_affiliate')) {
    function saas_frontcms_menu_has_affiliate($menus)
    {
        if (empty($menus) || !is_array($menus)) {
            return false;
        }
        foreach ($menus as $item) {
            $hay = strtolower(
                ($item['slug'] ?? '') . ' ' .
                ($item['page_url'] ?? '') . ' ' .
                ($item['ext_url_link'] ?? '') . ' ' .
                ($item['menu'] ?? '')
            );
            if (strpos($hay, 'affiliate') !== false) {
                return true;
            }
            if (!empty($item['submenus']) && saas_frontcms_menu_has_affiliate($item['submenus'])) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('saas_ensure_affiliate_website_menu')) {
    /**
     * Insert an Affiliate item into the FrontCMS main menu when missing.
     */
    function saas_ensure_affiliate_website_menu()
    {
        if (!function_exists('saas_affiliate_management_active') || !saas_affiliate_management_active()) {
            return;
        }
        if (!function_exists('get_instance')) {
            return;
        }
        $CI = get_instance();
        if (!$CI || empty($CI->db)) {
            return;
        }

        try {
            if (!$CI->db->table_exists('tbl_saas_front_menu_items') || !$CI->db->table_exists('tbl_saas_front_menus')) {
                return;
            }

            $CI->db->group_start();
            $CI->db->like('slug', 'affiliate');
            $CI->db->or_like('ext_url_link', 'affiliate');
            $CI->db->or_like('menu', 'Affiliate');
            $CI->db->group_end();
            if ($CI->db->count_all_results('tbl_saas_front_menu_items') > 0) {
                return;
            }

            $menu = $CI->db->where('slug', 'main-menu')->get('tbl_saas_front_menus')->row();
            if (empty($menu)) {
                $menu = $CI->db->order_by('id', 'asc')->limit(1)->get('tbl_saas_front_menus')->row();
            }
            if (empty($menu)) {
                return;
            }

            $row = [
                'menu_id' => $menu->id,
                'parent_id' => 0,
                'page_id' => 0,
                'ext_url' => 1,
                'ext_url_link' => function_exists('site_url') ? site_url('affiliate-program') : 'affiliate-program',
                'open_new_tab' => 0,
                'publish' => 1,
                'menu' => function_exists('_l') ? _l('affiliate') : 'Affiliate',
                'slug' => 'affiliate-program',
            ];
            if ($CI->db->field_exists('weight', 'tbl_saas_front_menu_items')) {
                $max = $CI->db->select_max('weight')->where('menu_id', $menu->id)->get('tbl_saas_front_menu_items')->row();
                $row['weight'] = (int) ($max->weight ?? 0) + 1;
            }

            $CI->db->insert('tbl_saas_front_menu_items', $row);
        } catch (Throwable $e) {
            log_message('error', 'saas_ensure_affiliate_website_menu: ' . $e->getMessage());
        }
    }
}

if (!function_exists('saas_inject_affiliate_into_theme_html')) {
    /**
     * Point custom HTML theme signup/signin links at the live SaaS pages
     * and add an Affiliate nav item when the module is active.
     */
    function saas_inject_affiliate_into_theme_html($html)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }

        $registerUrl = function_exists('site_url') ? site_url('register') : 'register';
        $loginUrl = function_exists('site_url') ? site_url('login') : 'login';
        if (function_exists('get_instance')) {
            $CI = get_instance();
            $code = ($CI && !empty($CI->session)) ? $CI->session->userdata('affiliate_code') : '';
            if (!empty($code)) {
                $registerUrl .= (strpos($registerUrl, '?') === false ? '?' : '&') . 'affiliate_code=' . rawurlencode($code);
            }
        }

        $html = str_ireplace(
            ['href="signup.html"', "href='signup.html'"],
            'href="' . $registerUrl . '"',
            $html
        );
        $html = str_ireplace(
            ['href="signin.html"', "href='signin.html'"],
            'href="' . $loginUrl . '"',
            $html
        );

        if (!function_exists('saas_affiliate_management_active') || !saas_affiliate_management_active()) {
            return $html;
        }
        if (stripos($html, 'affiliate-program') !== false) {
            return $html;
        }

        $affiliateUrl = function_exists('site_url') ? site_url('affiliate-program') : 'affiliate-program';
        $label = function_exists('_l') ? _l('affiliate') : 'Affiliate';
        $item = '<li class="relative group"><a href="' . htmlspecialchars($affiliateUrl, ENT_QUOTES, 'UTF-8') . '" class="menu-scroll text-base text-black group-hover:text-primary py-2 lg:py-6 lg:inline-flex lg:px-0 flex mx-8 lg:mr-0 lg:ml-8 xl:ml-12">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></li>';

        $replaced = 0;
        $next = preg_replace('/(<li class="relative group submenu-item">)/i', $item . '$1', $html, 1, $replaced);
        if (is_string($next)) {
            $html = $next;
        }
        if ($replaced === 0) {
            $next = preg_replace('/(<\/ul>\s*<\/nav>)/i', $item . '$1', $html, 1, $replaced);
            if (is_string($next)) {
                $html = $next;
            }
        }

        return $html;
    }
}

if (!function_exists('saas_stamp_invoice_affiliate_member')) {
    /**
     * Copy a website referral onto new invoices so Affiliate Management can pay commission.
     */
    function saas_stamp_invoice_affiliate_member($invoice_id)
    {
        if (!function_exists('saas_affiliate_management_active') || !saas_affiliate_management_active()) {
            return;
        }
        $invoice_id = (int) $invoice_id;
        if ($invoice_id < 1 || !function_exists('get_instance')) {
            return;
        }
        $CI = get_instance();
        if (!$CI || empty($CI->db)) {
            return;
        }

        try {
            $invoices = db_prefix() . 'invoices';
            $clients = db_prefix() . 'clients';
            $users = db_prefix() . 'affiliate_users';
            if (!$CI->db->table_exists($invoices)
                || !$CI->db->field_exists('affiliate_member_id', $invoices)
                || !$CI->db->field_exists('affiliate_code', $clients)
                || !$CI->db->table_exists($users)) {
                return;
            }

            $invoice = $CI->db->select('id, clientid, affiliate_member_id')
                ->where('id', $invoice_id)
                ->get($invoices)
                ->row();
            if (empty($invoice) || !empty($invoice->affiliate_member_id) || empty($invoice->clientid)) {
                return;
            }

            $client = $CI->db->select('affiliate_code')
                ->where('userid', $invoice->clientid)
                ->get($clients)
                ->row();
            $code = is_string($client->affiliate_code ?? null) ? trim($client->affiliate_code) : '';
            if ($code === '') {
                return;
            }

            $member = $CI->db->select('id')->where('affiliate_code', $code)->get($users)->row();
            if (empty($member->id)) {
                return;
            }

            $CI->db->where('id', $invoice_id)->update($invoices, ['affiliate_member_id' => $member->id]);
        } catch (Throwable $e) {
            log_message('error', 'saas_stamp_invoice_affiliate_member: ' . $e->getMessage());
        }
    }
}

if (!function_exists('get_affiliate_user_id')) {
    function get_affiliate_user_id()
    {
        if (!is_affiliate_logged_in()) {
            return false;
        }

        return get_instance()->session->userdata('affiliate_user_id');
    }
}

function saas_packege_field($type = 'text', $info = '', $colLeft = '', $colRight = '')
{
    $all_field = get_order_by('tbl_saas_package_field', array('status' => 'active', 'field_type' => $type), 'order', 'asc');
    $html = null;
    if (!empty(super_admin_access())) {
        if (!empty($all_field)) {
            foreach ($all_field as $v_fileds) {
                $name = ($v_fileds->field_name);
                $additional_price = null;
                // check if $info->$name have value or value is 0 then set value
                // where i put 0 then showing error message Message: Attempt to read property
                //

                if (!empty($info->$name) || isset($info->$name) && $info->$name == 0) {
                    $value = $info->$name;
                } else {
                    $value = '';
                }

                $help_text = null;
                if ($v_fileds->field_type == 'text') {
                    $additional_price_name = 'additional_' . $name;
                    if (!empty($info->$name)) {
                        $additional_price = $info->$additional_price_name;
                    }
                    $html .= '<div class="col-xs-6"><div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . ' ms-2">
                <div class="input-group">
                <input type="text" name="' . $v_fileds->field_name . '" class="form-control"  value="' . $value . '">
                <div class="input-group-addon">
                <div class="checkbox">                  
                   <input
                    title="' . _l('additional_price_help', _l($v_fileds->field_label)) . '"
                    data-toggle="tooltip"
                    data-placement="top"
                    data-name="' . $additional_price_name . '"
                    class="additional_price"
                    type="checkbox"  value="Yes" name="' . $additional_price_name . '_checked" ' . (!empty($additional_price) ? 'checked' : '') . ' ' . '>
                   <label></label>                                   
                </div>
                </div>              
                <input type="number"               
                ' . (!empty($additional_price) ? '' : 'disabled') . '
                placeholder="' . _l('additional_price_placeholder', _l($v_fileds->field_label)) . '"              
                 name="' . $additional_price_name . '" style="border-left:0" class="form-control border-left-0 bs-0"  value="' . $additional_price . '">               
                </div>
                <small class="text-muted" style="font-size: 0.6rem">' . $v_fileds->help_text . '</small>
                </div>
                </div>
                </div>';
                } else if ($v_fileds->field_type == 'email') {
                    $html .= '<div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . '">
                <input type="email" name="' . $name . '" class="form-control" value="' . $value . '">
                </div>
                </div>';
                } else if ($v_fileds->field_type == 'textarea') {

                    $html .= '<div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . '">
                <textarea name="' . $name . '" class="form-control">' . $value . '</textarea>
                </div>
                </div>';
                } else if ($v_fileds->field_type == 'dropdown') {
                    $html .= '<div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . '">
                <select name="' . $name . '" class="form-control select_box" style="width:100%">
                ' . dropdownField($v_fileds->default_value, $value) . '

                </select>
                </div>
                </div>';
                } else if ($v_fileds->field_type == 'date') {
                    $html .= '<div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . '">
                <div class="input-group">
                <input type="text" name="' . $name . '" class="form-control datepicker" value="' . (!empty($value) ? $value : date('Y-m-d')) . '">
                <div class="input-group-addon">
                <a href="#"><i class="fa fa-calendar"></i></a>
                </div>
                </div>
                </div>
                </div>';
                } else if ($v_fileds->field_type == 'checkbox') {
                    $html .= '<div class="col-xs-6"><div class="form-group">
<label>' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>               
                <div class="' . $colRight . '">';
                    $html .= '<div class="material-switch tw-mt-2">                  
                   <input type="checkbox" id="ext_url" value="Yes" name="' . $name . '" ' . (!empty($value) && $value == 'Yes' ? 'checked' : '') . ' ' . '>                 
                   <label for="ext_url" class="label-success"></label>
                </div></div>';
                    $html .= '</div></div>';
                } else if ($v_fileds->field_type == 'numeric') {

                    $html .= '<div class="form-group">
                <label class="' . $colLeft . ' control-label">' . _l($v_fileds->field_label) . '  ' . $help_text . '</label>
                <div class="' . $colRight . '">
                <input type="number" name="' . $name . '" class="form-control"  value="' . $value . '">
                </div>
                </div>';
                }
            }
        }
    }
    return $html;
}

function saas_packege_list($info, $limit = null, $front = null): string
{
    $all_field = get_old_order_by('tbl_saas_package_field', array('status' => 'active'), 'order', 'asc', $limit);
    $allowed_payment_modes = (!empty($info->allowed_payment_modes) ? unserialize($info->allowed_payment_modes) : array());
    $all_module = (!empty($info->modules) ? unserialize($info->modules) : array());
    $all_themes = (!empty($info->allowed_themes) ? unserialize($info->allowed_themes) : array());


    $iconOk = '<i class="fa fa-check pricing_check"></i>';
    $iconNo = '<i class="fa fa-times pricing_check"></i><del>';
    $liClass = 'packaging-feature';
    if (!empty($front)) {
        $iconOk = '<span class="text-primary h5 me-2"><i class="uil uil-check-circle align-middle"></i></span>';
        $iconNo = '<span class="text-danger h5 me-2"><i class="uil uil-times-circle align-middle"></i></span><del>';
        $liClass = 'h6 text-muted mb-0';
    }

    $html = '';

    if (!empty($all_field)) {
        foreach ($all_field as $v_fileds) {
            $name = $v_fileds->field_name;
            $value = $info->$name;
            $html .= '<li class="' . $liClass . '">';
            if ($v_fileds->field_type == 'text') {
                if (!empty($value) && $value != 0) {
                    $html .= $iconOk . $value . ' ' . _l($v_fileds->field_label);
                } elseif (is_numeric($value) && $value == 0) {
                    $html .= $iconOk . _l('unlimited') . ' ' . _l($v_fileds->field_label);
                } else {
                    $html .= $iconNo . _l($v_fileds->field_label) . '</del>';
                }
            } else if ($v_fileds->field_type == 'textarea') {
            } else if ($v_fileds->field_type == 'dropdown') {
            } else if ($v_fileds->field_type == 'date') {
            } else if ($v_fileds->field_type == 'checkbox') {
                if (!empty($value) && $value == 'Yes') {
                    $html .= $iconOk . _l($v_fileds->field_label);
                } else {
                    $html .= $iconNo . _l($v_fileds->field_label) . '</del>';
                }
            } else if ($v_fileds->field_type == 'numeric') {
            }
            $html .= '</li>';
        }
    }
    if (!empty($all_module)) {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconOk . count($all_module) . ' ' . _l('modules') . '<span class="text-danger"> ' . _l('included') . '</span>';
        // show all modules with padding left
        if (empty($limit)) {
            $html .= '<ul class="list-unstyled">';
            foreach ($all_module as $sl => $module) {
                $module_title = moduleTitle($module);
                $html .= '<li class="' . $liClass . '" style="margin-left: 40px">';
                $html .= $sl + 1 . '. ' . $module_title;
                $html .= '</li>';
            }
            $html .= '</ul>';
        }

        $html .= '</li>';
    } else {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconNo . _l('modules') . '</del>';
        $html .= '</li>';
    }
    if (!empty($all_themes)) {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconOk . count($all_themes) . ' ' . _l('themes') . '<span class="text-danger"> ' . _l('included') . '</span>';
        if (empty($limit)) {
            $html .= '<ul class="list-unstyled">';
            foreach ($all_themes as $sl => $theme) {
                $html .= '<li class="' . $liClass . '" style="margin-left: 40px">';
                $html .= $sl + 1 . '. ' . ucfirst($theme);
                $html .= '</li>';
            }
            $html .= '</ul>';
        }
        $html .= '</li>';
    } else {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconNo . _l('themes') . '</del>';
        $html .= '</li>';
    }

    if (!empty($allowed_payment_modes)) {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconOk . count($allowed_payment_modes) . ' ' . _l('payment_modes');
        $html .= '</li>';
    } else {
        $html .= '<li class="' . $liClass . '">';
        $html .= $iconNo . _l('payment_modes') . '</del>';
        $html .= '</li>';
    }
    return $html;
}

function saas_default_currency()
{
    $code = function_exists('get_option') ? trim((string) get_option('saas_default_currency')) : '';
    if ($code !== '') {
        return strtoupper($code);
    }
    $base = function_exists('get_base_currency') ? get_base_currency() : null;
    if (!empty($base->name)) {
        return strtoupper($base->name);
    }

    return 'XAF';
}

/**
 * Ensure XAF (FCFA) exists and is the Perfex base currency for a DB.
 * Used by accounting, cash_flow, warehouse, purchase, affiliate, etc. via get_base_currency().
 *
 * @param string|null $db_name Tenant database name, or null for current connection
 * @return int|false XAF currency id on success, false on failure
 */
function saas_ensure_base_currency_xaf($db_name = null)
{
    $CI = &get_instance();
    if (empty($CI->db)) {
        return false;
    }

    $table = db_prefix() . 'currencies';
    $qualified = $db_name
        ? '`' . $CI->db->escape_str($db_name) . '`.`' . $table . '`'
        : '`' . $table . '`';

    if ($db_name) {
        $exists = $CI->db->query(
            "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '" . $CI->db->escape_str($db_name) . "' AND TABLE_NAME = '" . $CI->db->escape_str($table) . "' LIMIT 1"
        )->row();
        if (empty($exists)) {
            return false;
        }
    } elseif (!$CI->db->table_exists($table)) {
        return false;
    }

    $xaf = $CI->db->query(
        "SELECT `id` FROM {$qualified} WHERE `name` IN ('XAF', 'FCFA') ORDER BY CASE WHEN `name` = 'XAF' THEN 0 ELSE 1 END LIMIT 1"
    )->row();

    if (empty($xaf)) {
        $CI->db->query(
            "INSERT INTO {$qualified} (`symbol`, `name`, `decimal_separator`, `thousand_separator`, `placement`, `isdefault`)
             VALUES ('FCFA', 'XAF', ',', ' ', 'after', 0)"
        );
        $xafId = (int) $CI->db->insert_id();
    } else {
        $xafId = (int) $xaf->id;
        $CI->db->query(
            "UPDATE {$qualified}
             SET `name` = 'XAF',
                 `symbol` = 'FCFA',
                 `decimal_separator` = ',',
                 `thousand_separator` = ' ',
                 `placement` = 'after'
             WHERE `id` = " . $xafId
        );
    }

    if ($xafId <= 0) {
        return false;
    }

    $CI->db->query("UPDATE {$qualified} SET `isdefault` = 0");
    $CI->db->query("UPDATE {$qualified} SET `isdefault` = 1 WHERE `id` = " . $xafId);

    return $xafId;
}

/**
 * Whether a table.column exists (optionally in another schema / tenant DB).
 */
function saas_db_has_column($table, $column, $db_name = null)
{
    $CI = &get_instance();
    if (empty($CI->db)) {
        return false;
    }

    $schema = $db_name ? $CI->db->escape_str($db_name) : $CI->db->escape_str($CI->db->database);
    $row = $CI->db->query(
        "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = '" . $schema . "'
           AND TABLE_NAME = '" . $CI->db->escape_str($table) . "'
           AND COLUMN_NAME = '" . $CI->db->escape_str($column) . "'
         LIMIT 1"
    )->row();

    return !empty($row);
}

/**
 * Force existing operational records from USD (and $) to XAF on a tenant/master DB.
 * Idempotent: safe to run multiple times.
 *
 * @param string|null $db_name
 * @return bool
 */
function saas_force_records_currency_to_xaf($db_name = null)
{
    $CI = &get_instance();
    if (empty($CI->db)) {
        return false;
    }

    $xafId = saas_ensure_base_currency_xaf($db_name);
    if (!$xafId) {
        return false;
    }

    $prefix = db_prefix();
    $currenciesTable = $prefix . 'currencies';
    $qCurrencies = $db_name
        ? '`' . $CI->db->escape_str($db_name) . '`.`' . $currenciesTable . '`'
        : '`' . $currenciesTable . '`';

    $usd = $CI->db->query(
        "SELECT `id` FROM {$qCurrencies} WHERE UPPER(`name`) = 'USD' LIMIT 1"
    )->row();
    $usdId = !empty($usd) ? (int) $usd->id : 0;

    $q = function ($table) use ($db_name, $CI) {
        return $db_name
            ? '`' . $CI->db->escape_str($db_name) . '`.`' . $table . '`'
            : '`' . $table . '`';
    };

    // INT currency columns (0 = inherit base — leave untouched)
    $intColumns = [
        [$prefix . 'clients', 'default_currency'],
        [$prefix . 'invoices', 'currency'],
        [$prefix . 'estimates', 'currency'],
        [$prefix . 'proposals', 'currency'],
        [$prefix . 'creditnotes', 'currency'],
        [$prefix . 'expenses', 'currency'],
        [$prefix . 'subscriptions', 'currency'],
        [$prefix . 'cf_expenses', 'currency'],
        [$prefix . 'goods_receipt', 'currency'],
        [$prefix . 'goods_delivery', 'currency'],
        [$prefix . 'wh_packing_lists', 'currency'],
        [$prefix . 'wh_order_returns', 'currency'],
        [$prefix . 'pur_vendor', 'default_currency'],
        [$prefix . 'pur_estimates', 'currency'],
        [$prefix . 'pur_request', 'currency'],
        [$prefix . 'pur_orders', 'currency'],
        [$prefix . 'pur_invoices', 'currency'],
        [$prefix . 'pur_debit_notes', 'currency'],
        [$prefix . 'pur_faf_requests', 'currency'],
        [$prefix . 'product_gift_cards', 'currency'],
        [$prefix . 'product_prices', 'currency_id'],
        [$prefix . 'order_master', 'currency'],
        [$prefix . 'coupons', 'currency'],
        [$prefix . 'currency_rates', 'from_currency_id'],
        [$prefix . 'currency_rates', 'to_currency_id'],
        [$prefix . 'currency_rate_logs', 'from_currency_id'],
        [$prefix . 'currency_rate_logs', 'to_currency_id'],
    ];

    foreach ($intColumns as $pair) {
        list($table, $column) = $pair;
        if (!saas_db_has_column($table, $column, $db_name)) {
            continue;
        }
        $qt = $q($table);
        // Explicit USD id
        if ($usdId > 0 && $usdId !== (int) $xafId) {
            $CI->db->query(
                "UPDATE {$qt} SET `{$column}` = " . (int) $xafId . " WHERE `{$column}` = " . (int) $usdId
            );
        }
        // Orphan / unknown non-XAF currencies (anything still pointing at non-default codes besides XAF)
        // Only remap rows still on USD symbol via join when usd id missing
    }

    // Purchase VARCHAR fields that store currency id as string
    $varcharIdColumns = [
        [$prefix . 'pur_request', 'from_currency'],
        [$prefix . 'pur_request', 'to_currency'],
        [$prefix . 'pur_estimates', 'from_currency'],
        [$prefix . 'pur_estimates', 'to_currency'],
        [$prefix . 'pur_orders', 'from_currency'],
        [$prefix . 'pur_orders', 'to_currency'],
        [$prefix . 'pur_invoices', 'from_currency'],
        [$prefix . 'pur_invoices', 'to_currency'],
    ];

    foreach ($varcharIdColumns as $pair) {
        list($table, $column) = $pair;
        if (!saas_db_has_column($table, $column, $db_name)) {
            continue;
        }
        $qt = $q($table);
        $sets = ["'USD'", "'usd'", "'$'", "'Dollar'"];
        if ($usdId > 0) {
            $sets[] = "'" . (int) $usdId . "'";
        }
        $CI->db->query(
            "UPDATE {$qt} SET `{$column}` = '" . (int) $xafId . "' WHERE `{$column}` IN (" . implode(',', $sets) . ")"
        );
    }

    // ISO code string columns
    $nameColumns = [
        [$prefix . 'currency_rates', 'from_currency_name'],
        [$prefix . 'currency_rates', 'to_currency_name'],
        [$prefix . 'currency_rate_logs', 'from_currency_name'],
        [$prefix . 'currency_rate_logs', 'to_currency_name'],
        [$prefix . 'acc_checks', 'currency_display_name'],
    ];

    foreach ($nameColumns as $pair) {
        list($table, $column) = $pair;
        if (!saas_db_has_column($table, $column, $db_name)) {
            continue;
        }
        $qt = $q($table);
        $CI->db->query(
            "UPDATE {$qt} SET `{$column}` = 'XAF'
             WHERE UPPER(TRIM(`{$column}`)) IN ('USD', 'DOLLAR', 'DOLLARS', '$', 'US DOLLAR')"
        );
        // Display name for checks: prefer FCFA label
        if ($column === 'currency_display_name') {
            $CI->db->query(
                "UPDATE {$qt} SET `{$column}` = 'FCFA' WHERE UPPER(TRIM(`{$column}`)) IN ('XAF', 'FCFA')"
            );
        }
    }

    // Options that store currency ids as CSV
    $optionsTable = $prefix . 'options';
    if (saas_db_has_column($optionsTable, 'name', $db_name) && $usdId > 0 && $usdId !== (int) $xafId) {
        $qo = $q($optionsTable);
        foreach (['product_currencies_enabled', 'product_currencies_no_tax'] as $optName) {
            $row = $CI->db->query(
                "SELECT `id`, `value` FROM {$qo} WHERE `name` = '" . $CI->db->escape_str($optName) . "' LIMIT 1"
            )->row();
            if (empty($row) || $row->value === '' || $row->value === null) {
                continue;
            }
            $parts = array_filter(array_map('trim', explode(',', (string) $row->value)), 'strlen');
            $changed = false;
            $newParts = [];
            foreach ($parts as $part) {
                if ((string) $part === (string) $usdId) {
                    $newParts[] = (string) $xafId;
                    $changed = true;
                } else {
                    $newParts[] = $part;
                }
            }
            $newParts = array_values(array_unique($newParts));
            if ($changed) {
                $CI->db->query(
                    "UPDATE {$qo} SET `value` = '" . $CI->db->escape_str(implode(',', $newParts)) . "' WHERE `id` = " . (int) $row->id
                );
            }
        }

        $CI->db->query(
            "UPDATE {$qo} SET `value` = 'XAF'
             WHERE `name` = 'saas_default_currency'
               AND (UPPER(TRIM(`value`)) IN ('USD', '$', '') OR `value` IS NULL)"
        );
    }

    return true;
}

function saas_tenant_locale()
{
    $CI = &get_instance();
    $locale = '';

    if (!empty($CI) && !empty($CI->session)) {
        $locale = $CI->session->userdata('locale') ?: $CI->session->userdata('language');
    }

    if ($locale === '' && function_exists('get_company_info')) {
        $company = get_company_info();
        if (!empty($company)) {
            $locale = $company->language ?? $company->locale ?? '';
        }
    }

    if ($locale === '' && !empty($CI) && !empty($CI->config)) {
        $locale = $CI->config->item('language');
    }

    if ($locale === '') {
        $locale = 'en';
    }

    return strtolower(substr((string) $locale, 0, 2));
}

function saas_tenant_currency($fallback = null)
{
    $currency = '';
    $CI = &get_instance();

    if (!empty($CI) && !empty($CI->session)) {
        $currency = trim((string) $CI->session->userdata('currency'));
    }

    if ($currency === '' && function_exists('get_company_info')) {
        $company = get_company_info();
        if (!empty($company) && !empty($company->currency)) {
            $currency = (string) $company->currency;
        } elseif (!empty($company) && !empty($company->package_id) && function_exists('get_old_result')) {
            $package = get_old_result('tbl_saas_packages', ['id' => $company->package_id], false);
            if (!empty($package->currency)) {
                $currency = (string) $package->currency;
            }
        }
    }

    $currency = strtoupper(trim((string) ($currency !== '' ? $currency : ($fallback ?: saas_default_currency()))));

    return $currency !== '' ? $currency : 'XAF';
}

function default_currency()
{
    return saas_default_currency();
}

function saas_package_currency($package = null)
{
    if (is_array($package) && !empty($package['currency'])) {
        return strtoupper($package['currency']);
    }
    if (is_object($package) && !empty($package->currency)) {
        return strtoupper($package->currency);
    }

    return saas_default_currency();
}

/**
 * Decode a localized field stored as JSON {"en":"...","fr":"..."} or return the
 * original plain string when decoding fails.
 */
function saas_pick_localized($value, $preferredLocale = null)
{
    $CI = &get_instance();
    // Determine preferred locale: session -> config -> default 'en'
    if (empty($preferredLocale)) {
        $preferredLocale = saas_tenant_locale();
    }
    // Normalize to two-letter code
    $preferredLocale = strtolower(substr($preferredLocale, 0, 2));

    if (!is_string($value)) {
        return $value;
    }

    $decoded = json_decode($value, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        // Try exact locale, then fallbacks
        $keys = array_map('strtolower', array_keys($decoded));
        if (isset($decoded[$preferredLocale])) {
            return $decoded[$preferredLocale];
        }
        // try 'en' then first available
        if (isset($decoded['en'])) {
            return $decoded['en'];
        }
        if (!empty($decoded)) {
            return reset($decoded);
        }
    }

    // Not JSON or no matching locale — return original string
    return $value;
}

/**
 * Human-friendly list of locales supported in module title/description editing.
 */
function saas_available_locales()
{
    return [
        'en' => 'English',
        'fr' => 'Français',
    ];
}

/**
 * Helper to render a module's title safely respecting localized storage.
 * Accepts either a module object/array or a plain module_name string.
 */
function moduleTitle($module)
{
    $CI = &get_instance();
    // If module is an array/object with module_title property
    if (is_object($module) || is_array($module)) {
        $arr = is_array($module) ? $module : (array) $module;
        $title = $arr['module_title'] ?? null;
        if (!empty($title)) {
            return saas_pick_localized($title);
        }
        // app_modules::get() shape: headers.module_name / system_name
        if (!empty($arr['headers']['module_name'])) {
            return (string) $arr['headers']['module_name'];
        }
        $moduleName = $arr['module_name'] ?? $arr['system_name'] ?? null;
        if (!empty($moduleName)) {
            $description = $CI->app_modules->get($moduleName);
            if (is_array($description) && !empty($description['headers']['module_name'])) {
                return (string) $description['headers']['module_name'];
            }

            return (string) $moduleName;
        }
    }

    // If module is a string (system name), try to load module headers
    if (is_string($module) && $module !== '') {
        $description = $CI->app_modules->get($module);
        if (is_array($description) && !empty($description['headers']['module_name'])) {
            return (string) $description['headers']['module_name'];
        }

        return $module;
    }

    return '';
}

/**
 * Modules that can still be added while customizing a company package.
 * Prefers priced rows from tbl_saas_package_module, then fills gaps from
 * installed Perfex modules so the customize dropdown is never empty solely
 * because the SaaS module catalog was not seeded.
 *
 * @param array $already_assigned Module system names already on the company
 * @return array<object>
 */
function saas_modules_for_customize(array $already_assigned = [])
{
    $CI = &get_instance();
    $catalog = get_old_result('tbl_saas_package_module');
    if (!is_array($catalog)) {
        $catalog = [];
    }

    $byName = [];
    foreach ($catalog as $row) {
        if (empty($row->module_name)) {
            continue;
        }
        if (isset($row->status) && (string) $row->status === 'unpublished') {
            continue;
        }
        $byName[$row->module_name] = $row;
    }

    $installed = $CI->app_modules->get();
    if (!is_array($installed)) {
        $installed = [];
    }

    foreach ($installed as $name => $mod) {
        $system = is_array($mod) ? ($mod['system_name'] ?? $name) : $name;
        if ($system === '' || in_array($system, ['saas', 'payin'], true)) {
            continue;
        }
        if (isset($byName[$system])) {
            continue;
        }
        $byName[$system] = (object) [
            'package_module_id' => 0,
            'module_name'       => $system,
            'module_title'      => is_array($mod) ? ($mod['headers']['module_name'] ?? $system) : $system,
            'price'             => 0,
            'status'            => 'published',
        ];
    }

    $out = [];
    foreach ($byName as $name => $row) {
        if (in_array($name, $already_assigned, true)) {
            continue;
        }
        $mod = $CI->app_modules->get($name);
        if (empty($mod) || !is_array($mod)) {
            continue;
        }
        $out[] = $row;
    }

    usort($out, static function ($a, $b) {
        return strcasecmp(moduleTitle($a), moduleTitle($b));
    });

    return $out;
}

/**
 * Prefer the package (or SaaS default) currency over Perfex base currency,
 * so subscriptions never render as "$" when the package is XAF/FCFA/etc.
 */
function saas_apply_package_currency($row)
{
    if (empty($row) || is_array($row)) {
        return $row;
    }

    $packageId = $row->package_id ?? null;
    if (empty($packageId) && !empty($row->companies_id)) {
        $company = get_old_result('tbl_saas_companies', ['id' => $row->companies_id], false);
        if (!empty($company->package_id)) {
            $packageId = $company->package_id;
        } elseif (!empty($company->currency)) {
            $row->currency = strtoupper($company->currency);
        }
    }

    if (!empty($packageId)) {
        $package = get_old_result('tbl_saas_packages', ['id' => $packageId], false);
        if (!empty($package)) {
            $row->currency = saas_package_currency($package);
            return $row;
        }
    }

    if (empty($row->currency)) {
        $row->currency = saas_default_currency();
    } else {
        $row->currency = strtoupper((string) $row->currency);
    }

    return $row;
}

function saas_currency_object($code = null)
{
    if (is_object($code) && isset($code->symbol) && !empty($code->name)
        && (isset($code->placement) || isset($code->decimal_separator))) {
        return $code;
    }
    if (is_object($code) || is_array($code)) {
        $code = saas_package_currency($code);
    }

    $code = (is_string($code) && $code !== '') ? strtoupper(trim($code)) : saas_default_currency();
    $currency = function_exists('get_currency') ? get_currency($code) : null;
    if (!empty($currency) && (is_object($currency) ? !empty($currency->name) : !empty($currency['name']))) {
        return $currency;
    }

    // Keep the requested ISO code even if it is not in tblcurrencies.
    // Falling back to Perfex base currency would always show "$" for tenants.
    return (object) [
        'symbol'             => $code,
        'name'               => $code,
        'placement'          => 'before',
        'decimal_separator'  => function_exists('get_option') ? (get_option('decimal_separator') ?: '.') : '.',
        'thousand_separator' => function_exists('get_option') ? (get_option('thousand_separator') ?: ',') : ',',
    ];
}

function saas_gateway_mode_aliases()
{
    return [
        'payin'  => ['payin'],
        's3p'    => ['s3p', 's3p_gateway'],
        'stripe' => ['stripe'],
        'paypal' => ['paypal', 'paypal_checkout', 'paypal_smart_checkout'],
        'wallet' => ['wallet_gateway'],
    ];
}

function saas_map_mode_to_gateway($modeId)
{
    $id = strtolower(trim((string) $modeId));
    if ($id === '') {
        return null;
    }
    foreach (saas_gateway_mode_aliases() as $gateway => $aliases) {
        if ($id === $gateway || in_array($id, $aliases, true)) {
            return $gateway;
        }
    }
    if (is_numeric($id)) {
        $name = saas_payment_mode_name_by_id($id);
        if ($name !== '') {
            foreach (saas_gateway_mode_aliases() as $gateway => $aliases) {
                if ($name === $gateway || in_array($name, $aliases, true) || strpos($name, $gateway) !== false) {
                    return $gateway;
                }
            }
        }

        return null;
    }

    return $id;
}

function saas_payment_mode_name_by_id($id): string
{
    if (!function_exists('get_instance') || !function_exists('db_prefix')) {
        return '';
    }
    try {
        $CI = &get_instance();
        $table = db_prefix() . 'payment_modes';
        if (empty($CI->db) || !$CI->db->table_exists($table)) {
            return '';
        }
        $row = $CI->db->select('name')->where('id', (int) $id)->get($table)->row();
        if (empty($row->name)) {
            return '';
        }

        return strtolower(str_replace(' ', '_', (string) $row->name));
    } catch (Throwable $e) {
        return '';
    }
}

function saas_master_option($name)
{
    if (function_exists('ConfigItems')) {
        $val = ConfigItems($name);
        if ($val !== null && $val !== false && $val !== '') {
            return $val;
        }
    }
    if (function_exists('get_option')) {
        $val = get_option($name);
        if ($val !== false && $val !== null && $val !== '') {
            return $val;
        }
    }

    return null;
}

function saas_currency_codes_match($left, $right): bool
{
    $normalize = static function ($code) {
        return saas_normalize_currency_code($code);
    };

    return $normalize($left) !== '' && $normalize($left) === $normalize($right);
}

function saas_normalize_currency_code($code): string
{
    $code = strtoupper(trim((string) $code));
    if (in_array($code, ['FCFA', 'CFA', 'XAF', 'XOF'], true)) {
        return 'XAF';
    }

    return $code;
}

function saas_equivalent_currency_codes(string $code): array
{
    $code = strtoupper(trim($code));
    if (in_array($code, ['FCFA', 'CFA', 'XAF', 'XOF'], true)) {
        return ['XAF', 'XOF', 'FCFA', 'CFA'];
    }

    return [$code];
}

/**
 * Resolve the authoritative price of a module for a given currency.
 *
 * Resolution order:
 *  1. Admin-defined per-currency price (tbl_saas_package_module_prices, master DB).
 *  2. Module base price when the requested currency matches the base currency.
 *  3. Otherwise amount=null so the caller can convert for display purposes
 *     (checkout must charge the base price in the base currency instead).
 *
 * @param int         $module_id
 * @param string      $currency
 * @param string|null $billing_cycle
 *
 * @return array{amount:?float,currency:string,base_currency:string,source:string}|null
 */
function saas_resolve_module_price($module_id, $currency, $billing_cycle = null)
{
    $module_id = (int) $module_id;
    $currency  = saas_normalize_currency_code($currency);

    if (empty($module_id) || $currency === '') {
        return null;
    }

    $module = get_old_result('tbl_saas_package_module', ['package_module_id' => $module_id], false);
    if (empty($module)) {
        return null;
    }

    // Base currency: the currency of the package the module belongs to, else the SaaS default.
    $baseCurrency = saas_default_currency();
    if (!empty($module->package_id)) {
        $pkg = get_old_result('tbl_saas_packages', ['id' => $module->package_id], false);
        if (!empty($pkg) && !empty($pkg->currency)) {
            $baseCurrency = strtoupper(trim((string) $pkg->currency));
        }
    }
    if (function_exists('saas_normalize_currency_code')) {
        $baseCurrency = saas_normalize_currency_code($baseCurrency);
    }

    // 1) Admin-defined per-currency price always wins.
    $CI = &get_instance();
    if (!isset($CI->saas_package_module_prices_model)) {
        $CI->load->model('saas/saas_package_module_prices_model');
    }
    $savedPrice = null;
    if ($billing_cycle !== null) {
        $savedPrice = $CI->saas_package_module_prices_model->get_price($module_id, $currency, $billing_cycle);
    }
    if (empty($savedPrice)) {
        $savedPrice = $CI->saas_package_module_prices_model->get_price($module_id, $currency, null);
    }
    if (!empty($savedPrice) && isset($savedPrice->amount)) {
        return [
            'amount'        => (float) $savedPrice->amount,
            'currency'      => $currency,
            'base_currency' => $baseCurrency,
            'source'        => 'admin_price',
        ];
    }

    // 2) Requested currency matches the base currency -> use the base price.
    if (saas_currency_codes_match($baseCurrency, $currency)) {
        return [
            'amount'        => (float) $module->price,
            'currency'      => $baseCurrency,
            'base_currency' => $baseCurrency,
            'source'        => 'base_price',
        ];
    }

    // 3) No admin price and a different currency: conversion is display-only.
    return [
        'amount'        => null,
        'currency'      => $currency,
        'base_currency' => $baseCurrency,
        'source'        => 'needs_conversion',
    ];
}

/**
 * Build the JSON payload used by the module price endpoints (staff Ajax and
 * the client-facing module price endpoint on the tenant site).
 * Prefers the admin per-currency price, falls back to the base price, then to
 * live conversion for display purposes only.
 *
 * @return array
 */
function saas_module_price_payload($module_id, $currency, $billing_cycle = null)
{
    $currency = strtoupper(trim((string) $currency));

    $resolved = saas_resolve_module_price($module_id, $currency, $billing_cycle);
    if (empty($resolved)) {
        return ['success' => false, 'message' => 'module_not_found'];
    }

    if ($resolved['amount'] !== null) {
        return [
            'success'    => true,
            'price'      => (float) $resolved['amount'],
            'price_html' => display_money($resolved['amount'], $resolved['currency']),
            'currency'   => $resolved['currency'],
            'source'     => $resolved['source'],
        ];
    }

    $module = get_old_result('tbl_saas_package_module', ['package_module_id' => (int) $module_id], false);
    $amount = (float) ($module->price ?? 0);
    $base   = $resolved['base_currency'];

    // Convert for display purposes only (load the cached conversion helper).
    $helperPath = APP_MODULES_PATH . 'saas/helpers/saas_currency_helper.php';
    if (file_exists($helperPath)) {
        require_once $helperPath;
    }
    try {
        if (function_exists('saas_convert_amount')) {
            $converted = saas_convert_amount($amount, $base, $resolved['currency'], 2);
            return [
                'success'    => true,
                'price'      => (float) $converted,
                'price_html' => display_money($converted, $resolved['currency']),
                'currency'   => $resolved['currency'],
                'source'     => 'converted',
            ];
        }
    } catch (Throwable $e) {
        log_message('error', '[saas] currency conversion helper error: ' . $e->getMessage());
    }

    // Last-resort: fallback to exchangerate.host direct call.
    $from = urlencode($base);
    $to   = urlencode($resolved['currency']);
    $amt  = urlencode((string) $amount);
    $url  = "https://api.exchangerate.host/convert?from={$from}&to={$to}&amount={$amt}&places=2";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $resp = curl_exec($ch);
    curl_close($ch);

    $fallback = [
        'success'    => true,
        'price'      => $amount,
        'price_html' => display_money($amount, $base),
        'currency'   => $base,
        'warning'    => 'conversion_failed',
    ];

    if ($resp === false || $resp === null) {
        return $fallback;
    }

    $json = @json_decode($resp);
    if (empty($json) || !isset($json->result)) {
        return $fallback;
    }

    $converted = (float) $json->result;
    return [
        'success'    => true,
        'price'      => $converted,
        'price_html' => display_money($converted, $resolved['currency']),
        'currency'   => $resolved['currency'],
    ];
}

function saas_gateway_is_enabled($gatewayName): bool
{
    $gatewayName = strtolower(trim((string) $gatewayName));
    if ($gatewayName === '') {
        return false;
    }
    $key = 'payments_' . $gatewayName . '_status';
    $val = saas_master_option($key);
    if ($val === false || $val === null || $val === '') {
        return true;
    }

    return in_array(strtolower((string) $val), ['1', 'yes', 'true', 'on', 'enabled', 'active'], true);
}

function saas_gateway_supports_package_currency($gatewayName, $package = null): bool
{
    $gatewayName = strtolower(trim((string) $gatewayName));
    $currency = function_exists('saas_package_currency') ? saas_package_currency($package) : '';
    $currency = strtoupper(trim((string) $currency));
    if ($currency === '') {
        return true;
    }

    $list = '';
    foreach ([
        'paymentmethod_' . $gatewayName . '_currencies',
        'saas_paymentmethod_' . $gatewayName . '_currencies',
        'paymentmethod_' . $gatewayName . '_checkout_currencies',
    ] as $key) {
        $opt = saas_master_option($key);
        if ($opt !== null && $opt !== '') {
            $list = (string) $opt;
            break;
        }
    }

    if ($list === '') {
        $defaults = [
            'payin' => ['XAF', 'XOF', 'FCFA'],
            's3p'   => ['XAF', 'XOF', 'FCFA'],
        ];
        if (!isset($defaults[$gatewayName])) {
            return true;
        }
        foreach ($defaults[$gatewayName] as $allowed) {
            if (saas_currency_codes_match($currency, $allowed)) {
                return true;
            }
        }

        return false;
    }

    $allowed = array_filter(array_map('strtoupper', array_map('trim', explode(',', $list))));
    if (empty($allowed)) {
        return true;
    }
    foreach ($allowed as $code) {
        if (saas_currency_codes_match($currency, $code)) {
            return true;
        }
    }

    return false;
}

function saas_gateway_has_package_product($gatewayName, $package = null): bool
{
    $gatewayName = strtolower(trim((string) $gatewayName));
    if (!in_array($gatewayName, ['stripe', 'paypal'], true)) {
        return true;
    }
    $packageId = is_array($package) ? ($package['id'] ?? 0) : ($package->id ?? 0);
    if (empty($packageId) || !function_exists('get_old_result')) {
        return true;
    }
    $product = get_old_result('tbl_saas_gateway_products', [
        'type'         => 'package',
        'package_id'   => $packageId,
        'gateway_name' => $gatewayName,
    ], false);

    return !empty($product);
}

function saas_gateway_class_exists($gatewayName): bool
{
    $gatewayName = strtolower(trim((string) $gatewayName));
    if ($gatewayName === '') {
        return false;
    }
    $class = 'Saas_' . ucfirst($gatewayName);
    if (class_exists($class)) {
        return true;
    }
    $dir = function_exists('module_dir_path') ? module_dir_path('saas') . 'libraries/gateways/' : '';
    if ($dir === '') {
        return false;
    }
    $file = $dir . $class . '.php';
    if (!is_file($file)) {
        return false;
    }
    $base = $dir . 'Saas_payment.php';
    if (!class_exists('Saas_payment', false) && is_file($base)) {
        require_once $base;
    }
    require_once $file;

    return class_exists($class);
}

function saas_checkout_gateway_is_available($gatewayName, $package = null, $requiresPayment = true): bool
{
    $gatewayName = strtolower(trim((string) $gatewayName));
    if ($gatewayName === '') {
        return false;
    }
    if (!saas_gateway_is_enabled($gatewayName)) {
        return false;
    }
    if (!saas_gateway_class_exists($gatewayName)) {
        return false;
    }
    if (!saas_gateway_supports_package_currency($gatewayName, $package)) {
        return false;
    }

    return true;
}

function saas_package_allowed_gateways($package = null)
{
    if (empty($package)) {
        return [];
    }
    $raw = is_array($package)
        ? ($package['allowed_payment_modes'] ?? '')
        : ($package->allowed_payment_modes ?? '');
    if (empty($raw)) {
        return [];
    }
    $modes = is_array($raw) ? $raw : @unserialize($raw);
    if (!is_array($modes) || empty($modes)) {
        return [];
    }
    $gateways = [];
    foreach ($modes as $mode) {
        $mapped = saas_map_mode_to_gateway($mode);
        if (!empty($mapped)) {
            $gateways[] = $mapped;
        }
    }

    return array_values(array_unique($gateways));
}

function saas_package_allows_gateway($package, $gatewayName, $billingCycle = null)
{
    $gatewayName = saas_map_mode_to_gateway($gatewayName) ?: strtolower(trim((string) $gatewayName));
    if ($gatewayName === '') {
        return false;
    }
    $methods = function_exists('get_old_result')
        ? get_old_result('tbl_saas_payment_methods', ['status' => 'active'], 'array')
        : [];
    $filtered = saas_filter_checkout_payment_methods($methods, $package, $billingCycle);
    foreach ($filtered as $method) {
        $rawName = is_array($method) ? ($method['gateway_name'] ?? '') : ($method->gateway_name ?? '');
        $name = saas_map_mode_to_gateway($rawName) ?: strtolower(trim((string) $rawName));
        if ($name === $gatewayName) {
            return true;
        }
    }

    return false;
}

function saas_filter_checkout_payment_methods($methods, $package = null, $billingCycle = null)
{
    if (empty($methods)) {
        return [];
    }
    $cycle = $billingCycle ?: 'monthly_price';
    $requiresPayment = function_exists('saas_package_requires_payment')
        ? saas_package_requires_payment($package, $cycle)
        : true;
    $active = [];
    foreach ($methods as $method) {
        $rawName = is_array($method) ? ($method['gateway_name'] ?? '') : ($method->gateway_name ?? '');
        $name = saas_map_mode_to_gateway($rawName) ?: strtolower(trim((string) $rawName));
        $status = is_array($method) ? ($method['status'] ?? 'active') : ($method->status ?? 'active');
        if ($name === '' || strtolower((string) $status) !== 'active') {
            continue;
        }
        $active[] = ['method' => $method, 'name' => $name];
    }
    if (empty($active)) {
        return [];
    }

    $allowed = saas_package_allowed_gateways($package);
    $activeNames = array_column($active, 'name');
    if (!empty($allowed) && empty(array_intersect($allowed, $activeNames))) {
        $allowed = [];
    }

    $filtered = [];
    foreach ($active as $row) {
        if (!empty($allowed) && !in_array($row['name'], $allowed, true)) {
            continue;
        }
        if (!saas_checkout_gateway_is_available($row['name'], $package, $requiresPayment)) {
            continue;
        }
        $filtered[] = $row['method'];
    }
    if (!empty($filtered)) {
        return $filtered;
    }

    foreach ($active as $row) {
        if (saas_gateway_class_exists($row['name'])) {
            $filtered[] = $row['method'];
        }
    }

    return $filtered;
}

function saas_assert_package_checkout_gateway($gatewayName, $package = null, $billingCycle = null)
{
    if (saas_package_allows_gateway($package, $gatewayName, $billingCycle)) {
        return true;
    }
    if (function_exists('set_alert')) {
        set_alert('warning', _l('payment_method_not_found'));
    }
    $back = !empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : base_url();
    redirect($back);
    exit;
}

function saas_merge_package_payment_modes($modes)
{
    $modes = is_array($modes) ? $modes : [];
    $existing = [];
    foreach ($modes as $mode) {
        $id = strtolower((string) (is_array($mode) ? ($mode['id'] ?? '') : ($mode->id ?? '')));
        if ($id !== '') {
            $existing[$id] = true;
        }
        $mapped = saas_map_mode_to_gateway($id);
        if (!empty($mapped)) {
            $existing[$mapped] = true;
        }
    }

    $saasMethods = get_old_result('tbl_saas_payment_methods', ['status' => 'active'], 'array');
    if (empty($saasMethods)) {
        return $modes;
    }
    foreach ($saasMethods as $method) {
        $gateway = strtolower((string) ($method['gateway_name'] ?? ''));
        if ($gateway === '') {
            continue;
        }
        $aliases = saas_gateway_mode_aliases()[$gateway] ?? [$gateway];
        $alreadyListed = isset($existing[$gateway]);
        foreach ($aliases as $alias) {
            if (isset($existing[$alias])) {
                $alreadyListed = true;
                break;
            }
        }
        if ($alreadyListed) {
            continue;
        }
        $label = _l($gateway);
        if ($label === $gateway) {
            $label = 'PayIn' === ucfirst($gateway) || $gateway === 'payin' ? 'PayIn' : ucfirst($gateway);
        }
        if ($gateway === 'payin') {
            $label = _l('payin');
        }
        $modes[] = [
            'id'   => $gateway,
            'name' => $label,
        ];
        $existing[$gateway] = true;
    }

    return $modes;
}

function is_payment_mode_allowed_for_saas($id)
{
    // check currencies
    $currencies = explode(',', get_option('paymentmethod_' . $id . '_currencies'));
    foreach ($currencies as $currency) {
        $currency = trim($currency);
        if (mb_strtoupper($currency) == mb_strtoupper(get_base_currency()->name)) {
            return true;
        }
    }
    return false;
}

function display_money($amount, $currency = null)
{
    return app_format_money($amount, saas_currency_object($currency));
}

function saas_package_cycle_price($package, $billing_cycle = 'monthly_price')
{
    if (empty($package) || empty($billing_cycle)) {
        return 0.0;
    }
    $billing_cycle = saas_normalize_billing_cycle($billing_cycle);
    if (is_array($package)) {
        return (float) ($package[$billing_cycle] ?? 0);
    }

    return (float) ($package->{$billing_cycle} ?? 0);
}

/**
 * Normalize monthly / yearly / lifetime (with or without _price suffix).
 */
function saas_normalize_billing_cycle($value, $default = 'monthly_price'): string
{
    $value = strtolower(trim((string) $value));
    $value = str_replace('_price', '', $value);
    $allowed = ['monthly', 'yearly', 'lifetime'];
    if (!in_array($value, $allowed, true)) {
        $value = str_replace('_price', '', (string) $default);
        if (!in_array($value, $allowed, true)) {
            $value = 'monthly';
        }
    }

    return $value . '_price';
}

function saas_package_requires_payment($package, $billing_cycle = 'monthly_price', $amount = null)
{
    $price = $amount !== null && $amount !== '' ? (float) $amount : saas_package_cycle_price($package, $billing_cycle);

    return $price > 0;
}

/**
 * True only when the tenant subscription is paid/activated (running).
 * Pending / unpaid packages must still allow Buy Now / checkout.
 */
function saas_subscription_is_paid($subs): bool
{
    if (empty($subs) || !is_object($subs)) {
        return false;
    }

    $status = strtolower((string) ($subs->status ?? ''));
    if ($status === 'running') {
        return true;
    }

    // Gateway subscription still active also counts as paid.
    if (!empty($subs->companies_id) && function_exists('get_old_result')) {
        $gateway = get_old_result('tbl_saas_gateway_subscriptions', [
            'type' => 'package',
            'company_id' => $subs->companies_id,
            'status' => 'running',
        ], false);
        if (!empty($gateway)) {
            return true;
        }
    }

    return false;
}

function saas_should_activate_paid_package($mark_paid, $package, $billing_cycle = 'monthly_price', $amount = null)
{
    if (!empty($mark_paid)) {
        return true;
    }

    return !saas_package_requires_payment($package, $billing_cycle, $amount);
}

function package_price($package_info, $style = null)
{
    $html = '';
    $divStart = '<h3 class="packaging-title" >';
    $divEnd = '</h3>';
    if ($style == 'row') {
        $divStart = '';
        $divEnd = '<br/>';
    }
    $packageCurrency = saas_package_currency($package_info);
    $active_frequency = get_active_frequency(true);
    if (!empty($active_frequency['monthly_price'])) {
        if ($package_info->monthly_price == 0) {
            $html .= $divStart . _l('free_for_month') . $divEnd;
        } else {
            $html .= $divStart . display_money($package_info->monthly_price, $packageCurrency) . ' / ' . _l('month') . $divEnd;
        }
    }
    if (!empty($active_frequency['yearly_price'])) {
        $html .= $divStart . display_money($package_info->yearly_price, $packageCurrency) . ' / ' . _l('year') . $divEnd;
    }
    if (!empty($active_frequency['lifetime_price'])) {
        $html .= $divStart . display_money($package_info->lifetime_price, $packageCurrency) . ' / ' . _l('lifetime') . $divEnd;
    }
    return $html;
}


function super_admin_access($staffid = '')
{
    saas_init();
    if (!is_numeric($staffid)) {
        if (isset($GLOBALS['current_user'])) {
            return $GLOBALS['current_user']->role === '4';
        }

        $staffid = get_staff_user_id();
    }

    $CI = &get_instance();

    if ($cache = $CI->app_object_cache->get('is-super-admin-' . $staffid)) {
        return $cache === 'yes';
    }

    $CI->db->select('1')
        ->where('role', 4)
        ->where('staffid', $staffid);
    $result = $CI->db->count_all_results(db_prefix() . 'staff') > 0 ? true : false;
    $CI->app_object_cache->add('is-super-admin-' . $staffid, $result ? 'yes' : 'no');

    return super_admin_access($staffid);
}

function get_old_order_by($tbl, $where = null, $order_by = null, $ASC = null, $limit = null)
{
    if (!empty($tbl)) {
        $CI = &get_instance();
        $CI->old_db = config_db(true, true);
        $CI->old_db->from($tbl);
        if (!empty($where) && $where != 0) {
            $CI->old_db->where($where);
        }
        if (!empty($ASC)) {
            $order = 'ASC';
        } else {
            $order = 'DESC';
        }
        $CI->old_db->order_by($order_by, $order);
        if (!empty($limit)) {
            $CI->old_db->limit($limit);
        }
        $query_result = $CI->old_db->get();
        $result = $query_result->result();
        return $result;
    }
}


if (!function_exists('get_old_data')) {
    function get_old_data($table, $where, $result = null)
    {
        $CI = &get_instance();
        $CI->old_db = config_db(true, true);
        $query = $CI->old_db->where($where)->get($table);
        if ($query->num_rows() > 0) {
            if (!empty($result)) {
                $row = $query->result();
            } else {
                $row = $query->row();
            }
            return $row;
        }
    }
}


function old_any_field($tbl, $where = array(), $field = false)
{
    $CI = &get_instance();
    $CI->db->where($where);
    $query = $CI->db->get($tbl);
    if ($query->num_rows() > 0) {
        if ($field) {
            return $query->row()->$field;
        } else {
            return true;
        }
    } else {
        return false;
    }
}

function old_total_rows($table, $where = array())
{
    $CI = &get_instance();
    $CI->old_db = config_db(NULL, true);

    if (is_array($where)) {
        if (sizeof($where) > 0) {
            $CI->old_db->where($where);
        }
    } elseif (strlen($where) > 0) {
        $CI->old_db->where($where);
    }
    return $CI->old_db->count_all_results($table);

}

function ConfigItems($name)
{
    $result = get_old_result(db_prefix() . 'options', array('name' => $name), false);
    if (!empty($result)) {
        return $result->value;
    }
}

function trial_period($subs)
{
    if (empty($subs) || !is_object($subs) || empty($subs->trial_period) || $subs->trial_period == 0) {
        return false;
    }
    if (empty($subs->expired_date) || strtotime($subs->expired_date) === false) {
        return false;
    }
    $time = date('Y-m-d H:i', strtotime($subs->expired_date));
    $to_date = strtotime($time);
    $cur_date = strtotime(date('Y-m-d H:i'));
    $timeleft = $to_date - $cur_date;
    return round((($timeleft / 24) / 60) / 60);
}

function running_period($subs = null)
{
    if (empty($subs) || !is_object($subs) || ($subs->trial_period ?? 0) != 0) {
        return false;
    }
    if (empty($subs->expired_date) || strtotime($subs->expired_date) === false) {
        return false;
    }
    $time = date('Y-m-d H:i', strtotime($subs->expired_date));
    $to_date = strtotime($time);
    $cur_date = strtotime(date('Y-m-d H:i'));
    $timeleft = $to_date - $cur_date;
    return round((($timeleft / 24) / 60) / 60);
}

function get_old_result($tbl, $where = array(), $row = 'object')
{
    $CI = &get_instance();
    $CI->old_db = config_db(NULL, true);

    $CI->old_db->where($where);
    $query = $CI->old_db->get($tbl);

    if (!empty($row) && $row === 'array') {
        $result = $query->result_array();
    } else if (!empty($row) && $row === 'object') {
        $result = $query->result();
    } else {
        $result = $query->row();
    }
    return $result;

}

/**
 * @throws Exception
 */
function all_company_url($subdomain)
{
    // check wildcard  is created or not
    $url = [];
    $isWilcard = ConfigItems('saas_server_wildcard');
    if ($isWilcard === 'on' || $isWilcard === 'Yes') { // its means subdomain
        $url['subdomain'] = companyUrl($subdomain);
    }

    // check custom domain is created or not
    $companyInfo = get_company_subscription($subdomain);
    if (!empty($companyInfo->domain_url)) {
        $url['custom_domain'] = prep_url_custom_domain($companyInfo->domain_url);
    }
    // the current ip is local or not
    $ip = ($_SERVER['REMOTE_ADDR']);
    if ($ip == '::1' || $ip == '127:0:0:1') {
        $url['url'] = companyBaseUrl(true) . $subdomain . '/s/';
    } else {
        $url['url'] = companyBaseUrl(true) . $subdomain . '/s/';
    }
    return $url;

}

function prep_url_custom_domain($url)
{
    $url = prep_url($url);

    if (str_starts_with($url, 'http://') && is_https())
        $url = str_ireplace('http://', 'https://', $url);
    // add slash at the end of url if not exist
    if (substr($url, -1) != '/') {
        $url = $url . '/';
    }

    return $url;
}


function companyUrl($subdomain = null)
{
    $base_url = '';
    if (!empty($subdomain)) {
        $default_url = companyBaseUrl();
        // check http or https and www exist in default_url then remove it
        if (strpos($default_url, 'http://') !== false) {
            $base_url = str_replace('http://', '', $default_url);
        } elseif (strpos($default_url, 'https://') !== false) {
            $base_url = str_replace('https://', '', $default_url);
        } else {
            $base_url = $default_url;
        }

        if (strpos($base_url, 'www.') !== false) {
            $base_url = str_replace('www.', '', $base_url);
        }
        $scheme = parse_url($default_url, PHP_URL_SCHEME);
        if (empty($scheme)) {
            $scheme = 'http';
        }
        $subdomain = domainUrl($subdomain);
        $base_url = $scheme . '://' . $subdomain . '.' . $base_url;
    } else {
        $base_url = guess_base_url();
    }
    return $base_url;
}

if (!function_exists('config_db')) {
    function config_db($db_name = null, $default_database = null)
    {
        $CI = &get_instance();
        // load config.php from module
        $config_db    = $CI->config->config['config_db'];
        $database_port = null;

        if (!empty($default_database)) {
            $database_name     = APP_DB_NAME;
            $database_user     = APP_DB_USERNAME;
            $database_password = APP_DB_PASSWORD;
            $database_host     = APP_DB_HOSTNAME;
        } else {
            $database_name     = $db_name;
            $database_user     = $config_db['username'];
            $database_password = $config_db['password'];
            $database_host     = $config_db['hostname'];

            if (get_option('saas_server') == 'mysql') {
                $database_host     = get_option('saas_mysql_host');
                $database_user     = get_option('saas_mysql_username');
                $database_password = decrypt(get_option('saas_mysql_password'));
                $database_port     = get_option('saas_mysql_port');
                // Port set separately below — do NOT concatenate host:port.
                // CI's mysqli driver resolves 'localhost:port' as TCP 127.0.0.1
                // which breaks MySQL users granted only on 'localhost' (socket).
            }
        }

        $config_db['username'] = $database_user;
        $config_db['password'] = $database_password;
        $config_db['hostname'] = $database_host;
        $config_db['database'] = $database_name;
        if (!empty($database_port)) {
            $config_db['port'] = (int) $database_port;
        }

        // INFORMATION_SCHEMA.SCHEMATA works without global SHOW DATABASES privilege.
        // SHOW DATABASES only shows DBs the current user has access to — unreliable
        // immediately after cPanel/CWP API grants before MySQL flushes privileges.
        $check         = $CI->db->query(
            "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '" . $CI->db->escape_str($database_name) . "'"
        );
        $database_exist = ($check && $check->num_rows() > 0) ? 1 : 0;

        log_message('debug', '[config_db] db=' . $database_name . ' user=' . $database_user . ' host=' . $database_host . ' port=' . ($database_port ?: 'default') . ' found=' . $database_exist);

        if (!empty($database_exist)) {
            $CI->new_db = $CI->load->database($config_db, true);
            $CI->new_db->query("SET SESSION sql_mode = ''");
            $CI->new_db->query("SET sql_mode = ''");
            return $CI->new_db;
        }

        log_message('error', '[config_db] DB not found in INFORMATION_SCHEMA: ' . $database_name . ' (user=' . $database_user . ' host=' . $database_host . ')');
        return false;
    }
}

if (!function_exists('company_db_name')) {
    function company_db_name($domain = null)
    {
        $companyInfo = get_old_data('tbl_saas_companies', ['status' => 'running', 'domain' => $domain]);
        if (!empty($companyInfo)) {
            return $companyInfo->db_name;
        }
        return false;
    }
}

/**
 * @throws Exception
 */
function is_company_active()
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        $companyInfo = get_old_data('tbl_saas_companies', ['status' => 'running', 'domain' => $subdomain]);
        if (!empty($companyInfo)) {
            return true;
        }
    }
    return false;
}

if (!function_exists('is_complete_setup') && function_exists('is_subdomain') && function_exists('subdomain')) {
    /**
     * @throws Exception
     */
    function is_complete_setup()
    {
        $sub_domain = subdomain();
        if (!empty($sub_domain)) {
            if ($sub_domain == 'perfect_demo_sample') {
                return get_option('created_sample_database');
            }

            $domain_available = get_old_data('tbl_saas_companies', ['domain' => $sub_domain]);
            if (empty($domain_available)) {
                redirect('domain-not-available');
            }

            if ($domain_available->status == 'pending') {

                $except_url = ['stripePayment', 'paymentCancel', 'paymentSuccess', 'completePaypalPayment', 'setup', 'get_package_info_s', 'check_coupon_code'];

                // get current url
                $current_url = current_url();
                // save current url to application logs file
                log_activity($current_url);

                $current_url = explode('/', $current_url);
//
//                // check current url is in except_url using array_intersect
                $result = array_intersect($except_url, $current_url);

                if (empty($result)) {
                    redirect(base_url('setup'));
                }

            } else {
                return company_db_name($sub_domain);
            }
        }
    }
}
if (!function_exists('saas_init')) {
    /**
     * @throws Exception
     */
    function saas_init($db_name = null)
    {
        // On the master host, never switch $CI->db just because session still
        // has `domain` / `db_name` from demo or a previous tenant login.
        if (function_exists('is_subdomain') && empty(is_subdomain())) {
            return;
        }

        $CI = &get_instance();
        if (function_exists('is_complete_setup')) {
            $db_name = is_complete_setup();
        }
        // get session data
        $db_name_s = $CI->session->userdata('db_name');
        if (empty($db_name)) {
            $db_name = $db_name_s;
            // set session data
            $CI->session->set_userdata('db_name', $db_name);
        }
        if (!empty($db_name)) {
            $CI->db = config_db($db_name);
        }

    }
}
function saas_before_breadcrumb()
{
    $html = '';
    try {
        if (!empty(subdomain())) {
            $subs = get_company_subscription(null, 'running');
            if (empty($subs) || !is_object($subs)) {
                echo $html;
                return;
            }
            $result = is_account_running($subs, true);
            if (!is_array($result)) {
                $result = [];
            }
            if (!empty($result['trial'])) {
                $trial_period = (int) $result['trial'];
                $type = 'trial';
                $b_text = _l('you_are_using_trial_version', $subs->package_name ?? '') . ' ' . $trial_period . ' ' . _l('days');
            } else {
                $trial_period = isset($result['running']) ? (int) $result['running'] : null;
                $type = 'running';
                $b_text = _l('your_pricing_plan_will_expired', $subs->package_name ?? '') . ' ' . (int) $trial_period . ' ' . _l('days');
            }
            if ($trial_period !== null && $trial_period <= 0) {
                echo $html;
                return;
            }
            if ($type == 'trial' || ($trial_period !== null && $trial_period < 3)) {
                $html .= '<span class="text-sm text-danger">' . $b_text . '</span>';
                $html .= '<strong class=""><a href="' . base_url('checkoutPayment') . '"> ' . _l('upgrade') . '</a></strong>';
            }
        }
    } catch (Throwable $e) {
        log_message('error', 'saas_before_breadcrumb: ' . $e->getMessage());
    }
    echo $html;
}

/**
 * @throws Exception
 */
function saas_before_staff_login()
{
    $CI = &get_instance();
    $account = $CI->input->post('account', true);
    if (empty($account)) {
        $account = is_subdomain();
    }
    $account = trim($account);
    if (empty($account)) {
        return true;
    }
    // check domain is exits or not in database tbl_saas_companies
    $companyInfo = get_old_data('tbl_saas_companies', ['domain' => $account]);
    if (!empty($companyInfo)) {
        if ($companyInfo->status === 'running') {
            $db_name = $companyInfo->db_name;
            // update database into config
            $CI->db = config_db($db_name);
            // update session
            $CI->session->set_userdata('saas_company_id', $companyInfo->id);
            $CI->session->set_userdata('domain', $account);
            $CI->session->set_userdata('db_name', $db_name);
            return true;
        } else {
            set_alert('danger', _l('account_is_not_active'));
            redirect(admin_url('authentication'));
        }
    } else {
        set_alert('danger', _l('account_not_found'));
        redirect(admin_url('authentication'));
    }
}


/**
 * @throws Exception
 */
function saas_master_db()
{
    $CI = &get_instance();
    if (function_exists('config_db')) {
        $db = config_db(null, true);
        if (!empty($db) && is_object($db)) {
            return $db;
        }
    }
    return $CI->db;
}

function saas_clear_tenant_session()
{
    if (function_exists('is_subdomain') && !empty(is_subdomain())) {
        return;
    }
    $CI = &get_instance();
    $CI->session->unset_userdata('domain');
    $CI->session->unset_userdata('db_name');
}

/**
 * Build a unique tenant domain slug from a company/client name or email.
 */
function saas_unique_domain_from_profile($name, $email = '')
{
    $base = domainUrl($name);
    if ($base === '' || $base === '-') {
        $local = strstr((string) $email, '@', true);
        $base = domainUrl($local ?: 'company');
    }
    if ($base === '' || $base === '-') {
        $base = 'company';
    }

    $candidate = $base;
    $i = 1;
    while (
        !empty(get_old_result('tbl_saas_companies', ['domain' => $candidate], false))
        || check_reserved_tenant($candidate)
    ) {
        $i++;
        $candidate = $base . '-' . $i;
        if ($i > 50) {
            $candidate = $base . '-' . substr(md5(uniqid((string) mt_rand(), true)), 0, 6);
            break;
        }
    }

    return $candidate;
}

/**
 * Ensure the logged-in Perfex client has a SaaS company + history for $package_id.
 * Creates them from the client/contact profile when missing — no re-registration.
 *
 * @return int|false company id
 */
function saas_ensure_company_for_logged_in_client($package_id, $billing_cycle = 'monthly_price')
{
    if (!function_exists('is_client_logged_in') || !is_client_logged_in()) {
        return false;
    }

    $CI = &get_instance();
    $CI->load->model('saas/saas_model');
    $db = saas_master_db();

    $package = get_old_result('tbl_saas_packages', ['id' => $package_id], false);
    if (empty($package)) {
        return false;
    }

    $companyId = get_company_id();
    if (!empty($companyId)) {
        $subs = get_company_subscription_by_id($companyId);
        if (empty($subs) || (int) ($subs->package_id ?? 0) !== (int) $package_id) {
            $frequency = str_replace('_price', '', $billing_cycle);
            if ($frequency === 'lifetime') {
                $expired = date('Y-m-d', strtotime('+100 year'));
            } elseif ($frequency === 'yearly') {
                $expired = date('Y-m-d', strtotime('+1 year'));
            } else {
                $expired = date('Y-m-d', strtotime('+1 month'));
                $frequency = 'monthly';
                $billing_cycle = 'monthly_price';
            }

            $package = apply_coupon($package);
            $offer = $frequency . '_offer';
            $amount = !empty($package->$offer) ? $package->$offer : ($package->$billing_cycle ?? 0);
            $currency = saas_package_currency($package);

            $history = [
                'companies_id' => $companyId,
                'package_id' => $package_id,
                'frequency' => $frequency,
                'expired_date' => $expired,
                'amount' => $amount,
                'currency' => $currency,
                'trial_period' => $package->trial_period ?? 0,
                'is_trial' => !empty($package->trial_period) ? 'Yes' : 'No',
                'ip' => $CI->input->ip_address(),
            ];
            $history_id = $CI->saas_model->update_company_history($history);
            saas_deactivate_other_company_histories($companyId, $history_id);

            $db->where('id', $companyId)->update('tbl_saas_companies', [
                'package_id' => $package_id,
                'frequency' => $frequency,
                'expired_date' => $expired,
                'amount' => $amount,
                'currency' => $currency,
            ]);
        }
        return (int) $companyId;
    }

    $clientId = get_client_user_id();
    $contactId = get_contact_user_id();
    if (empty($clientId) || empty($contactId)) {
        return false;
    }

    $client = $db->where('userid', $clientId)->get(db_prefix() . 'clients')->row();
    $contact = $db->where('id', $contactId)->get(db_prefix() . 'contacts')->row();
    if (empty($client) || empty($contact) || empty($contact->email)) {
        return false;
    }

    // Prefer an existing company already tied to this email.
    $existing = $db->select('id')
        ->from('tbl_saas_companies')
        ->where('LOWER(email) = ' . $db->escape(strtolower(trim($contact->email))), null, false)
        ->order_by('id', 'desc')
        ->get()
        ->row();
    if (!empty($existing->id)) {
        $db->where('userid', $clientId)->update(db_prefix() . 'clients', [
            'saas_company_id' => $existing->id,
        ]);
        return saas_ensure_company_for_logged_in_client($package_id, $billing_cycle);
    }

    $frequency = str_replace('_price', '', $billing_cycle);
    if ($frequency === 'lifetime') {
        $expired = date('Y-m-d', strtotime('+100 year'));
    } elseif ($frequency === 'yearly') {
        $expired = date('Y-m-d', strtotime('+1 year'));
    } else {
        $expired = date('Y-m-d', strtotime('+1 month'));
        $frequency = 'monthly';
        $billing_cycle = 'monthly_price';
    }

    $package = apply_coupon($package);
    $offer = $frequency . '_offer';
    $amount = !empty($package->$offer) ? $package->$offer : ($package->$billing_cycle ?? 0);

    $name = trim((string) ($client->company ?: trim(($contact->firstname ?? '') . ' ' . ($contact->lastname ?? ''))));
    if ($name === '') {
        $name = $contact->email;
    }

    $CI->load->library('uuid');
    $data = [
        'name' => $name,
        'email' => $contact->email,
        'package_id' => $package_id,
        'domain' => saas_unique_domain_from_profile($name, $contact->email),
        'mobile' => $client->phonenumber ?? ($contact->phonenumber ?? null),
        'address' => $client->address ?? null,
        'country' => $client->country ?? 0,
        'timezone' => ConfigItems('saas_default_timezone'),
        'language' => ConfigItems('saas_active_language'),
        'created_date' => date('Y-m-d H:i:s'),
        'created_by' => null,
        'status' => 'pending',
        'frequency' => $frequency,
        'trial_period' => $package->trial_period ?? 0,
        'is_trial' => !empty($package->trial_period) ? 'Yes' : 'No',
        'expired_date' => $expired,
        'currency' => saas_package_currency($package),
        'amount' => $amount,
        'activation_code' => $CI->uuid->v4(),
    ];

    $CI->saas_model->_table_name = 'tbl_saas_companies';
    $CI->saas_model->_primary_key = 'id';
    $companyId = $CI->saas_model->save($data);
    if (empty($companyId)) {
        return false;
    }

    $db->where('userid', $clientId)->update(db_prefix() . 'clients', [
        'saas_company_id' => $companyId,
    ]);

    $data['companies_id'] = $companyId;
    $data['ip'] = $CI->input->ip_address();
    $history_id = $CI->saas_model->update_company_history($data);
    saas_deactivate_other_company_histories($companyId, $history_id);

    saas_clear_tenant_session();
    log_activity('SaaS company created from logged-in client [CompanyID:' . $companyId . ', ClientID:' . $clientId . ']');

    return (int) $companyId;
}

function saas_login_client_for_company($company_id)
{
    if (empty($company_id) || (function_exists('is_subdomain') && !empty(is_subdomain()))) {
        return false;
    }

    $client_id = function_exists('get_saas_client_id') ? get_saas_client_id($company_id) : false;
    if (empty($client_id)) {
        return false;
    }

    $db = saas_master_db();
    $contact = $db->select('id, active')
        ->from(db_prefix() . 'contacts')
        ->where('userid', $client_id)
        ->where('is_primary', 1)
        ->get()
        ->row();
    if (empty($contact) || (isset($contact->active) && (string) $contact->active === '0')) {
        return false;
    }

    saas_clear_tenant_session();
    $CI = &get_instance();
    $CI->session->set_userdata([
        'client_user_id'      => $client_id,
        'contact_user_id'     => $contact->id,
        'client_logged_in'    => true,
        'logged_in_as_client' => true,
    ]);
    return true;
}

function get_company_subscription($domain = null, $status = null, $order_by = null, $limit = null, $group_by = null)
{
    if (empty($domain)) {
        $domain = subdomain();
    }

    $CI = &get_instance();
    $CI->old_db = saas_master_db();

    $CI->old_db->select('tbl_saas_companies.*,tbl_saas_companies_history.id as company_history_id,tbl_saas_companies_history.*,tbl_saas_companies.id as id,tbl_saas_companies.id as companies_id', false);
    $CI->old_db->from('tbl_saas_companies');
    $CI->old_db->join('tbl_saas_companies_history', 'tbl_saas_companies.id = tbl_saas_companies_history.companies_id', 'left');

    if (!empty($status)) {
        $CI->old_db->where('tbl_saas_companies.status', $status);
    }
    if (!empty($order_by)) {
        $CI->old_db->order_by('tbl_saas_companies.id', 'desc');
        if (!empty($limit)) {
            $CI->old_db->limit($limit);
        }
        // group by tbl_saas_companies.id
        if (!empty($group_by)) {
            $CI->old_db->group_by('tbl_saas_companies.id');
        }

        $type = 'result';
    } else {
        $CI->old_db->where('tbl_saas_companies.domain', $domain);
        $CI->old_db->where('tbl_saas_companies_history.active', 1);
        $type = 'row';
    }
    $query = $CI->old_db->get();
    $result = $query->$type();
    if ($type === 'row' && empty($result) && !empty($domain)) {
        $CI->old_db->select('tbl_saas_companies.*,tbl_saas_companies_history.id as company_history_id,tbl_saas_companies_history.*,tbl_saas_companies.id as id,tbl_saas_companies.id as companies_id', false);
        $CI->old_db->from('tbl_saas_companies');
        $CI->old_db->join('tbl_saas_companies_history', 'tbl_saas_companies.id = tbl_saas_companies_history.companies_id', 'left');
        if (!empty($status)) {
            $CI->old_db->where('tbl_saas_companies.status', $status);
        }
        $CI->old_db->where('tbl_saas_companies.domain', $domain);
        $CI->old_db->order_by('tbl_saas_companies_history.id', 'desc');
        $CI->old_db->limit(1);
        $result = $CI->old_db->get()->row();
    }
    if ($type === 'row') {
        return saas_apply_package_currency($result);
    }
    if (is_array($result)) {
        foreach ($result as $i => $row) {
            $result[$i] = saas_apply_package_currency($row);
        }
    }
    return $result;
}

function get_company_id($clientid = null)
{
    $CI = &get_instance();
    $CI->old_db = saas_master_db();

    if (!is_numeric($clientid)) {
        $clientid = get_client_user_id();
    }
    // check field saas_company_id is exits or not in database
    if (!$CI->old_db->field_exists('saas_company_id', db_prefix() . 'clients')) {
        // create field saas_company_id in database
        $CI->old_db->query('ALTER TABLE `' . db_prefix() . 'clients` ADD `saas_company_id` INT(11) NULL DEFAULT NULL AFTER `userid`');
    }
    if (is_numeric($clientid)) {
        $CI->old_db->select('saas_company_id');
        $CI->old_db->from(db_prefix() . 'clients');
        $CI->old_db->where('userid', $clientid);
        $client = $CI->old_db->get()->row();
        if (!empty($client->saas_company_id)) {
            $exists = $CI->old_db->select('id')
                ->from('tbl_saas_companies')
                ->where('id', $client->saas_company_id)
                ->get()
                ->row();
            if (!empty($exists)) {
                return $client->saas_company_id;
            }
        }
    }

    $companyId = saas_resolve_company_id_for_logged_in_client($clientid);
    if (!empty($companyId) && is_numeric($clientid)) {
        $CI->old_db->where('userid', $clientid)->update(db_prefix() . 'clients', [
            'saas_company_id' => $companyId,
        ]);
    }

    return $companyId ?: false;
}

function saas_resolve_company_id_for_logged_in_client($clientid = null)
{
    $CI = &get_instance();
    $CI->old_db = saas_master_db();

    $email = '';
    if (function_exists('is_client_logged_in') && is_client_logged_in() && function_exists('get_contact_user_id')) {
        $contact = $CI->old_db->select('email,userid')
            ->from(db_prefix() . 'contacts')
            ->where('id', get_contact_user_id())
            ->get()
            ->row();
        if (!empty($contact->email)) {
            $email = $contact->email;
            if (!is_numeric($clientid) && !empty($contact->userid)) {
                $clientid = $contact->userid;
            }
        }
    }

    if ($email === '' && is_numeric($clientid)) {
        $contact = $CI->old_db->select('email')
            ->from(db_prefix() . 'contacts')
            ->where('userid', $clientid)
            ->where('is_primary', 1)
            ->get()
            ->row();
        if (!empty($contact->email)) {
            $email = $contact->email;
        }
    }

    if ($email === '') {
        return false;
    }

    $company = $CI->old_db->select('id')
        ->from('tbl_saas_companies')
        ->where('LOWER(email) = ' . $CI->old_db->escape(strtolower(trim($email))), null, false)
        ->order_by('id', 'desc')
        ->get()
        ->row();

    return !empty($company->id) ? $company->id : false;
}

function saas_deactivate_other_company_histories($company_id, $keep_history_id = null)
{
    if (empty($company_id) || empty($keep_history_id)) {
        return;
    }

    $db = saas_master_db();
    if (empty($db)) {
        return;
    }

    $db->where('companies_id', $company_id);
    $db->where('id !=', $keep_history_id);
    $db->update('tbl_saas_companies_history', ['active' => 0]);
}

function get_saas_client_id($saas_company_id = null)
{
    $CI = &get_instance();
    $CI->old_db = saas_master_db();
    if (!is_numeric($saas_company_id)) {
        $saas_company_id = get_company_id();
    }
    $CI->old_db->select('userid');
    $CI->old_db->from(db_prefix() . 'clients');
    $CI->old_db->where('saas_company_id', $saas_company_id);
    $client = $CI->old_db->get()->row();
    if (!empty($client)) {
        return $client->userid;
    }
    return false;
}

/**
 * @throws Exception
 */
function get_company_info()
{
    $on_tenant_host = function_exists('is_subdomain') && !empty(is_subdomain());
    if ($on_tenant_host) {
        $company_info = get_company_subscription();
        if (empty($company_info) && function_exists('is_client_logged_in') && is_client_logged_in()) {
            $company_info = get_company_subscription_by_id();
        }
        return $company_info;
    }

    if (function_exists('saas_clear_tenant_session') && function_exists('is_client_logged_in') && is_client_logged_in()) {
        saas_clear_tenant_session();
    }

    return get_company_subscription_by_id();
}

function get_company_subscription_by_id($company_id = null, $status = null, $order_by = null, $limit = null, $group_by = null)
{
    if (empty($company_id)) {
        $company_id = get_company_id();
    }

    $CI = &get_instance();
    $CI->old_db = saas_master_db();

    $CI->old_db->select('tbl_saas_companies.*,tbl_saas_companies_history.id as company_history_id,tbl_saas_companies_history.*,tbl_saas_companies.id as id,tbl_saas_companies.id as companies_id', false);
    $CI->old_db->from('tbl_saas_companies');
    $CI->old_db->join('tbl_saas_companies_history', 'tbl_saas_companies.id = tbl_saas_companies_history.companies_id', 'left');

    if (!empty($status)) {
        $CI->old_db->where('tbl_saas_companies.status', $status);
    }

    if (!empty($order_by)) {
        $CI->old_db->order_by('tbl_saas_companies.id', 'desc');
        if (!empty($limit)) {
            $CI->old_db->limit($limit);
        }

        // group by tbl_saas_companies.id
        if (!empty($group_by)) {
            $CI->old_db->group_by('tbl_saas_companies.id');
        }
        $type = 'result';
    } else {
        $CI->old_db->where('tbl_saas_companies.id', $company_id);
        $CI->old_db->where('tbl_saas_companies_history.active', 1);
        $type = 'row';
    }

    $query = $CI->old_db->get();
    $result = $query->$type();
    if ($type === 'row' && empty($result) && !empty($company_id)) {
        $CI->old_db->select('tbl_saas_companies.*,tbl_saas_companies_history.id as company_history_id,tbl_saas_companies_history.*,tbl_saas_companies.id as id,tbl_saas_companies.id as companies_id', false);
        $CI->old_db->from('tbl_saas_companies');
        $CI->old_db->join('tbl_saas_companies_history', 'tbl_saas_companies.id = tbl_saas_companies_history.companies_id', 'left');
        if (!empty($status)) {
            $CI->old_db->where('tbl_saas_companies.status', $status);
        }
        $CI->old_db->where('tbl_saas_companies.id', $company_id);
        $CI->old_db->order_by('tbl_saas_companies_history.id', 'desc');
        $CI->old_db->limit(1);
        $result = $CI->old_db->get()->row();
    }
    if ($type === 'row') {
        return saas_apply_package_currency($result);
    }
    if (is_array($result)) {
        foreach ($result as $i => $row) {
            $result[$i] = saas_apply_package_currency($row);
        }
    }
    return $result;
}

function is_account_running($subs, $detail = null)
{
    $result = array();
    $total_days = 0;
    if (empty($subs) || !is_object($subs)) {
        return !empty($detail) ? $result : $total_days;
    }
    $trial = $subs->trial_period ?? 0;
    if ($trial != 0) {
        $total_days = $result['trial'] = trial_period($subs);
    } else {
        $total_days = $result['running'] = running_period($subs);
    }
    if (!empty($detail)) {
        return $result;
    }
    return $total_days;
}

/**
 * @throws Exception
 */
function saas_more_exception_uri($except_menu)
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        $subs = get_company_subscription($subdomain);
        if (!empty($subs)) {
            if ($subs->status == 'running' && $subs->maintenance_mode != 'Yes') {
                $total_days = is_account_running($subs);
                // check the $total_days is not negative or zero and must be greater than 0
                if ($total_days <= 0) {
                    redirect('upgrade');
                }
            } else {
                if ($subs->maintenance_mode == 'Yes') {
                    $maintenance_message = $subs->maintenance_mode_message;
                }
                $account_status = $subs->status;
                include_once module_dir_path('saas') . 'views/maintenance.php';
                die();
            }
            $yesNo = array(
                'attendance' => 'admin/attendance',
                'payroll' => 'admin/payroll',
                'leave_management' => 'admin/leave_management',
                'performance' => 'admin/performance',
                'training' => 'admin/training',
                'calendar' => 'admin/calendar',
                'mailbox' => 'admin/mailbox',
                'tickets' => array('admin/tickets', 'admin/report/tickets_report'),
                'filemanager' => 'admin/filemanager',
                'stock_manager' => array('admin/items', 'admin/supplier', 'admin/purchase', 'admin/return_stock', 'admin/warehouse', 'admin/all_payments'),
                'recruitment' => 'admin/job_circular',
                'reports' => 'admin/report',
                'live_chat' => 'admin/conversations',
            );
            foreach ($yesNo as $key => $value) {
                if ($subs->$key == 'No') {
                    // check if is array the assign to $except_menu and unset the key
                    if (is_array($value)) {
                        $except_menu = array_merge($except_menu, $value);
                        unset($yesNo[$key]);
                    } else {
                        $except_menu[] = $value;
                    }
                }
            }
            $numeric = array(
                'employee_no' => 'admin/users',
                'client_no' => 'admin/client',
                'project_no' => 'admin/projects',
                'tasks_no' => 'admin/tasks',
                'invoice_no' => 'admin/invoice',
                'leads_no' => 'admin/leads',
                'transactions' => 'admin/transactions',
                'bank_account_no' => 'admin/account',
            );
            foreach ($numeric as $nkey => $nvalue) {
                if (!is_numeric($subs->$nkey)) {
                    $except_menu[] = $nvalue;
                }
            }
        }
    } elseif (!empty(super_admin_access())) {
        $CI = &get_instance();
        $uri = $CI->uri->segment(1);
        if ($uri != 'saas') {
            redirect('saas/dashboard');
        }
        $except_menu = array();
    }
    return $except_menu;
}

/**
 * @throws Exception
 */
function saas_sidebar_menu($menu)
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        $subs = get_company_subscription($subdomain);
        if (empty($subs)) {
            return $menu;
        }
        $yesNo = array(
            'attendance' => array('attendance', 'time_history', 'timechange_request', 'attendance_report', 'mark_attendance'),
            'payroll' => array('payroll', 'salary_template', 'hourly_rate', 'manage_salary_details', 'employee_salary_list', 'make_payment', 'generate_payslip', 'payroll_summary', 'advance_salary', 'provident_fund', 'overtime', 'award'),
            'leave_management' => array('leave_management', 'leave_category'),
            'performance' => array('performance', 'performance_indicator', 'give_performance_appraisal', 'performance_report'),
            'training' => 'training',
            'calendar' => 'calendar',
            'mailbox' => 'mailbox',
            'tickets' => array('tickets', 'tickets_report'),
            'filemanager' => 'filemanager',
            'stock_manager' => array('admin/items', 'admin/supplier', 'admin/purchase', 'admin/return_stock', 'admin/warehouse', 'admin/all_payments'),
            'recruitment' => array('job_circular', 'jobs_posted', 'jobs_applications'),
            'reports' => array('report', 'tasks_assignment', 'bugs_assignment', 'project_report', 'account_statement', 'income_report', 'expense_report', 'income_expense', 'ledger', 'date_wise_report', 'all_income', 'all_expense', 'all_transaction', 'report_by_month', 'sales_report', 'tasks_report', 'bugs_report', 'tickets_report', 'client_report'),
            'live_chat' => 'private_chat',
        );
        $except_menu = array();
        foreach ($yesNo as $key => $value) {
            if ($subs->$key == 'No') {
                // check if is array the assign to $except_menu and unset the key
                if (is_array($value)) {
                    $except_menu = array_merge($except_menu, $value);
                    unset($yesNo[$key]);
                } else {
                    $except_menu[] = $value;
                }
            }
        }
        $numeric = array(
            'employee_no' => 'users',
            'client_no' => array('client', 'client_report'),
            'project_no' => array('projects', 'project_report', 'bugs_assignment', 'tasks_assignment'),
            'tasks_no' => array('tasks', 'tasks_report'),
            'invoice_no' => array('invoice', 'recurring_invoice', 'payments_received', 'sales_report', 'pos_sales'),
            'leads_no' => 'leads',
            'transactions' => array('transactions', 'expense', 'deposit', 'transfer', 'transactions_report', 'balance_sheet', 'transfer_report'),
            'bank_account_no' => 'bank_cash',
        );
        foreach ($numeric as $nkey => $nvalue) {
            if (!is_numeric($subs->$nkey)) {
                // check if is array the assign to $except_menu and unset the key
                if (is_array($nvalue)) {
                    $except_menu = array_merge($except_menu, $nvalue);
                    unset($numeric[$nkey]);
                } else {
                    $except_menu[] = $nvalue;
                }
            }
        }
        // check $except_menu is there into $menu->label
        foreach ($menu as $key => $value) {
            if (in_array($value->label, $except_menu)) {
                unset($menu[$key]);
            }
        }
        // add new menu into $menu as object
        $menu[] = (object)[
            'menu_id' => '36582503',
            'label' => 'billing',
            'link' => 'billing',
            'icon' => 'fa fa-money',
            'parent' => '0',
            'sort' => '1',
            'status' => '1',
            'time' => '2017-09-01 00:00:00',
        ];
    }
    return $menu;
}

/**
 * @throws Exception
 */
function saas_before_create($table)
{
    if ($table == 'tbl_activities') {
        return true;
    }
    $subs = get_company_subscription(null, 'running');
    if (!empty(subdomain()) && !empty($subs)) {
        $all_table = array(
            'tbl_users' => 'employee_no',
            'tbl_client' => 'client_no',
            'tbl_project' => 'project_no',
            'tbl_task' => 'tasks_no',
            'tbl_invoices' => 'invoice_no',
            'tbl_leads' => 'leads_no',
            'tbl_transactions' => 'transactions',
            'tbl_accounts' => 'bank_account_no',
        );
        if (in_array($table, array_keys($all_table))) {
            $field = $all_table[$table];
            $value = $subs->$field;
            $total_rows = total_rows($table);
            if (!is_numeric($value)) {
                set_alert('error', _l('you_can_not_add_this_is_not_included'));
                redirect('checkoutPayment');
            } elseif (is_numeric($value) && $value != 0) {
                if ($value <= $total_rows) {
                    set_alert('error', _l('you_can_not_add_more_please_upgrade_the_package'));
                    redirect('checkoutPayment');
                }
            } elseif (is_numeric($value) && $value == 0) {
                return true;
            }
        }
    }
}

/**
 * @throws Exception
 */
function saas_is_saas()
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        return true;
    }
    return false;
}

/**
 * @throws Exception
 */
function saas_set_media_folder($data)
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        $data = $data . '/' . $subdomain;
        total_disk_space($subdomain);
    }
    return $data;
}

/**
 * @throws Exception
 */
function saas_set_upload_path_by_type($path)
{
    $subdomain = subdomain();
    if (!empty($subdomain)) {
        $dir = $subdomain;
        $new_path = FCPATH . 'uploads/tenants/' . $dir;
        if (!file_exists($new_path)) {
            mkdir($new_path, 0755);
            fopen(rtrim($new_path, '/') . '/' . 'index.html', 'w');
        }
        $path = str_replace('uploads/', 'uploads/tenants/' . $subdomain . '/', $path);

        $result = total_disk_space($subdomain, true);

        if (!empty($result['total_space']) && $result['used_space'] >= $result['total_space']) {
            set_alert('warning', 'your have exceeded the disk space');
            redirect('checkoutPayment');
        }

    }
    return $path;
}

/**
 * @throws Exception
 */

function total_disk_space($subdomain, $return = false)
{

    if (!empty($subdomain)) {
        if (!empty($subdomain->companies_id)) {
            $subs = $subdomain;
            $subdomain = $subs->domain;
        } else {
            $subs = get_company_subscription(null, 'running');
        }

        $disk_space = 0;
        $total = 0;
        $available_space = 0;
        if (!empty($subs->disk_space)) {
            $disk_space = $subs->disk_space; // 1GB
            // get gb, mb, kb from string and convert to bytes
            preg_match('/(\d+)(\w+)/', $disk_space, $matches);
            // check matches is not empty and is array
            if (!empty($matches) && is_array($matches) && count($matches) > 1) {
                $number = $matches[1];
                $character = $matches[2];
                if ($character == 'GB') {
                    $disk_space = $number * 1024 * 1024 * 1024;
                } else if ($character == 'TB') {
                    $disk_space = $number * 1024 * 1024 * 1024 * 1024;
                } elseif ($character == 'MB') {
                    $disk_space = $number * 1024 * 1024;
                } elseif ($character == 'KB') {
                    $disk_space = $number * 1024;
                }
                // get total size of folder
                $total = 0;
                $how_calculated = ConfigItems('saas_calculate_disk_space'); // both, media, upload
                if (empty($how_calculated)) {
                    $how_calculated = 'both';
                }
                if ($how_calculated == 'both') {
                    $total += get_folder_size(FCPATH . 'uploads/' . $subdomain);
                    $total += get_folder_size(FCPATH . 'media/' . $subdomain);
                } elseif ($how_calculated == 'media') {
                    $total += get_folder_size(FCPATH . 'media/' . $subdomain);
                } elseif ($how_calculated == 'upload') {
                    $total += get_folder_size(FCPATH . 'uploads/' . $subdomain);
                }
                $available_space = convertSize($disk_space - $total);


                if (!empty($total) && $total >= $disk_space) {
                    hooks()->add_filter('before_init_media', 'saas_before_init_media');
                }

                if (!empty($return)) {
                    return array(
                        'used_space' => $total,
                        'used_space_text' => convertSize($total),
                        'total_space' => $disk_space,
                        'total_space_text' => convertSize($disk_space),
                        'available_space' => $available_space,
                    );
                }
            }
        }
    }


    return true;
}

function get_folder_size($data): int
{
    $size = 0;
    foreach (glob(rtrim($data, '/') . '/*', GLOB_NOSORT) as $each) {
        $size += is_file($each) ? filesize($each) : get_folder_size($each);
    }
    // also count the size of the folder of media
    return $size;
}


function convertSize($bytes, $decimalPoint = 2)
{
    $unit = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
    $convertedSize = 0;
    if ($bytes > 0) {
        $index = floor(log($bytes, 1024));
        $convertedSize = round($bytes / pow(1024, $index), $decimalPoint) . ' ' . $unit[$index];
    }
    return $convertedSize;
}

function convertGBToBytes($disk_space)
{
    // convert gb to bytes // like 1GB to 1073741824 bytes
    // check it gb, mb, kb, tb and convert to bytes
    preg_match('/(\d+)(\w+)/', $disk_space, $matches);
    $number = $matches[1];
    $character = $matches[2];
    if ($character == 'GB') {
        $disk_space = $number * 1024 * 1024 * 1024;
    } else if ($character == 'TB') {
        $disk_space = $number * 1024 * 1024 * 1024 * 1024;
    } elseif ($character == 'MB') {
        $disk_space = $number * 1024 * 1024;
    } elseif ($character == 'KB') {
        $disk_space = $number * 1024;
    }
    return $disk_space;

}

function saas_before_init_media($options): array
{
    $root_options = $options['roots'];
    // check root options is array or not
    // if array then add disabled  with array
    if (is_array($root_options)) {
        foreach ($root_options as $key => $value) {
            $options['roots'][$key]['disabled'] = ['archive', 'chmod', 'duplicate', 'extract', 'file', 'get', 'mkdir', 'mkfile', 'paste', 'rename', 'resize', 'rm', 'upload', 'zipdl'];
        }
    } else {
        $options['roots']['disabled'] = ['archive', 'chmod', 'duplicate', 'extract', 'file', 'get', 'mkdir', 'mkfile', 'paste', 'rename', 'resize', 'rm', 'upload', 'zipdl'];
    }
    return $options;
}


function make_datatables($where = null, $where_in = null, $old = null)
{
    $CI = &get_instance();
    $CI->load->model('datatables');
    $CI->datatables->make_query();
    if (!empty($where)) {
        $CI->db->where($where);
    }
    if (!empty($where_in)) {
        $CI->db->where_in($where_in[0], $where_in[1]);
    }
    if ($_POST["length"] != -1) {
        $CI->db->limit($_POST['length'], $_POST['start']);
    }
    $query = $CI->db->get();
    return $query->result();
    // check the current query is ok or not in mysql


}

function render_table($data, $where = null, $where_in = null)
{

    $CI = &get_instance();
    $CI->load->model('datatables');
    $output = array(
        "draw" => intval($_POST["draw"]),
        "iTotalRecords" => $CI->datatables->get_all_data($where, $where_in),
        "iTotalDisplayRecords" => $CI->datatables->get_filtered_data($where, $where_in),
        "aaData" => $data
    );
    echo json_encode($output);
    exit();
}

function render_table_old($data, $where = null, $where_in = null)
{

    $CI = &get_instance();
    $CI->db = config_db(null, true);
    $CI->load->model('datatables');
    $output = array(
        "draw" => intval($_POST["draw"]),
        "iTotalRecords" => $CI->datatables->get_all_data($where, $where_in),
        "iTotalDisplayRecords" => $CI->datatables->get_filtered_data($where, $where_in),
        "aaData" => $data
    );
    echo json_encode($output);
    exit();
}

function get_any_field($table, $where, $table_field, $result = null)
{
    $CI = &get_instance();
    $query = $CI->db->select($table_field)->where($where)->get($table);
    if ($query->num_rows() > 0) {
        if (!empty($result)) {
            return $query->result_array();
        } else {
            $row = $query->row();
            return $row->$table_field;
        }
    }
}

function get_old_any_field($table, $where, $table_field, $result = null)
{
    $CI = &get_instance();
    $CI->old_db = config_db(true, true);
    $query = $CI->old_db->select($table_field)->where($where)->get($table);
    if ($query->num_rows() > 0) {
        if (!empty($result)) {
            return $query->result_array();
        } else {
            $row = $query->row();
            return $row->$table_field;
        }
    }
}

function get_row($table, $where, $fields = null)
{
    $CI = &get_instance();
    $query = $CI->db->where($where)->get($table);
    if ($query->num_rows() > 0) {
        $row = $query->row();
        if (!empty($fields)) {
            return $row->$fields;
        } else {
            return $row;
        }
    }
}

// check if btn_edit is exists
if (!function_exists('btn_edit')) {
    function btn_edit($uri)
    {
        return anchor($uri, '<i class="fa fa-pencil-square"></i>', array('class' => "btn btn-primary btn-xs", 'title' => 'Edit', 'data-toggle' => 'tooltip', 'data-placement' => 'top'));
    }
}

if (!function_exists('btn_edit_modal')) {
    function btn_edit_modal($uri)
    {
        return anchor($uri, '<span class="fa fa-pencil-square"></span>', array('class' => "btn btn-primary btn-xs", 'title' => 'Edit', 'data-toggle' => 'tooltip', 'data-placement' => 'top', 'data-toggle' => 'modal', 'data-target' => '#myModal'));
    }
}

if (!function_exists('btn_view')) {
    function btn_view($uri)
    {
        return anchor($uri, '<span class="fa fa-list-alt"></span>', array('class' => "btn btn-info btn-xs", 'data-toggle' => 'tooltip', 'data-placement' => 'top', 'title' => 'View'));
    }
}

if (!function_exists('btn_view_modal')) {
    function btn_view_modal($uri)
    {
        return anchor($uri, '<span class="fa fa-list-alt"></span>', array('class' => "btn btn-info btn-xs", 'title' => 'View', 'data-toggle' => 'modal', 'data-target' => '#myModal'));
    }
}

function btn_delete($uri, $text = null, $icon = null)
{
    $icons = '<i class="fa fa-trash-o"></i>';
    $title = _l('delete');
    $btn = 'btn';
    if (!empty($text) && empty($icon)) {
        $icons = '';
        $title = $text;
        $btn = 'text';
    }
    if (!empty($icon) && empty($text)) {
        $title = '';
    }
    return anchor($uri, $icons . ' ' . $title, array(
        'class' => "btn $btn-danger btn-xs deleteBtn", 'title' => $text, 'data-toggle' => 'tooltip', 'data-placement' => 'top', 'onclick' => "return confirm('" . _l('delete_alert') . "');"
    ));
}

function get_result($tbl, $where = null, $type = null)
{
    $CI = &get_instance();
    $CI->db->select('*');
    $CI->db->from($tbl);
    if (!empty($where) && $where != 0) {
        $CI->db->where($where);
    }
    if (!empty($_POST["length"]) && $_POST["length"] != -1) {
        $CI->db->limit($_POST['length'], $_POST['start']);
    }
    $query_result = $CI->db->get();
    if (!empty($type) && $type == 'array') {
        $result = $query_result->result_array();
    } else if (!empty($type)) {
        $result = $query_result->row();
    } else {
        $result = $query_result->result();
    }
    return $result;
}

function get_order_by($tbl, $where = null, $order_by = null, $ASC = null, $limit = null)
{

    $CI = &get_instance();
    $CI->db->from($tbl);
    if (!empty($where) && $where != 0) {
        $CI->db->where($where);
    }
    if (!empty($ASC)) {
        $order = 'ASC';
    } else {
        $order = 'DESC';
    }
    $CI->db->order_by($order_by, $order);
    if (!empty($limit)) {
        $CI->db->limit($limit);
    }
    $query_result = $CI->db->get();
    $result = $query_result->result();
    return $result;
}

function encrypt($data)
{
    return get_instance()->encryption->encrypt($data);
}

function decrypt($data)
{
    return get_instance()->encryption->decrypt($data);
}

function url_encode($data)
{
    $url = base64_encode(serialize($data));
    // remove the = sign from the end of the string
    $url = str_replace('=', '', $url);
    return $url;
}

function url_decode($data)
{
    // add the = sign to the end of the string
    $data = str_pad($data, strlen($data) + (4 - strlen($data) % 4) % 4, '=', STR_PAD_RIGHT);
    return unserialize(base64_decode($data));
}

function tab_load_view($all_tab, $active)
{
    $tab = array_filter($all_tab, function ($key) use ($active) {
        return $key == $active;
    }, ARRAY_FILTER_USE_KEY);
    if (count(array($tab)) > 0) {
        return $tab[$active]['view'];
    } else {
        return false;
    }
}

/**
 * Check for company logo upload
 * @return boolean
 */
function handle_saas_company_logo_upload()
{
    $logoIndex = ['logo', 'logo_dark'];
    $success = false;

    foreach ($logoIndex as $logo) {
        $index = 'saas_company_' . $logo;

        if (isset($_FILES[$index]) && !empty($_FILES[$index]['name']) && _perfex_upload_error($_FILES[$index]['error'])) {
            set_alert('warning', _perfex_upload_error($_FILES[$index]['error']));

            return false;
        }
        if (isset($_FILES[$index]['name']) && $_FILES[$index]['name'] != '') {
            $path = get_upload_path_by_type('company');
            // Get the temp file path
            $tmpFilePath = $_FILES[$index]['tmp_name'];
            // Make sure we have a filepath
            if (!empty($tmpFilePath) && $tmpFilePath != '') {
                // Getting file extension
                $extension = strtolower(pathinfo($_FILES[$index]['name'], PATHINFO_EXTENSION));
                $allowed_extensions = [
                    'jpg',
                    'jpeg',
                    'png',
                    'gif',
                    'svg',
                ];

                if (!in_array($extension, $allowed_extensions)) {
                    set_alert('warning', 'Image extension not allowed.');
                    continue;
                }

                // Setup our new file path
                $filename = md5($logo . time()) . '.' . $extension;
                $newFilePath = $path . $filename;
                _maybe_create_upload_path($path);
                // Upload the file into the company uploads dir
                if (move_uploaded_file($tmpFilePath, $newFilePath)) {
                    update_option($index, $filename);
                    $success = true;
                }
            }
        }
    }


    return $success;
}


/**
 * Check for ticket attachment after inserting ticket to database
 * @param mixed $module_id
 * @return mixed           false if no attachment || array uploaded attachments
 */
function handle_module_attachments($module_id, $index_name = 'attachments')
{
    $path = get_upload_path() . $module_id . '/';

    $uploaded_files = [];
    if (isset($_FILES[$index_name])) {
        _file_attachments_index_fix($index_name);

        // check if is array
        if (!is_array($_FILES[$index_name]['name'])) {
            $_FILES[$index_name]['name'] = array($_FILES[$index_name]['name']);
            $_FILES[$index_name]['type'] = array($_FILES[$index_name]['type']);
            $_FILES[$index_name]['tmp_name'] = array($_FILES[$index_name]['tmp_name']);
            $_FILES[$index_name]['error'] = array($_FILES[$index_name]['error']);
            $_FILES[$index_name]['size'] = array($_FILES[$index_name]['size']);
        }

        for ($i = 0; $i < count($_FILES[$index_name]['name']); $i++) {
            if ($i <= 7) {
                // Get the temp file path
                $tmpFilePath = $_FILES[$index_name]['tmp_name'][$i];
                // Make sure we have a filepath
                if (!empty($tmpFilePath) && $tmpFilePath != '') {
                    // Getting file extension
                    $extension = strtolower(pathinfo($_FILES[$index_name]['name'][$i], PATHINFO_EXTENSION));

                    // should be only image extension
                    $allowed_extensions = [
                        'jpg',
                        'jpeg',
                        'png',
                    ];
                    // Check for all cases if this extension is allowed
                    if (!in_array($extension, $allowed_extensions)) {
                        continue;
                    }

                    _maybe_create_upload_path($path);
                    $filename = unique_filename($path, $_FILES[$index_name]['name'][$i]);
                    $newFilePath = $path . $filename;
                    if (function_exists('wasabi_storage_enabled') && wasabi_storage_enabled() && function_exists('wasabi_storage_store_uploaded_file')) {
                        $key = wasabi_storage_store_uploaded_file($tmpFilePath, 'saas_module', $module_id, $filename, $_FILES[$index_name]['type'][$i]);
                        if ($key) {
                            $parts = explode('/', $key);
                            array_push($uploaded_files, [
                                'file_name' => end($parts),
                                'filetype' => $_FILES[$index_name]['type'][$i],
                                'external' => 'wasabi',
                                'external_link' => $key,
                            ]);
                            continue;
                        }
                        // Hard-fail this file when Wasabi enabled
                        continue;
                    }
                    // Upload the file into the temp dir
                    if (move_uploaded_file($tmpFilePath, $newFilePath)) {
                        array_push($uploaded_files, [
                            'file_name' => $filename,
                            'filetype' => $_FILES[$index_name]['type'][$i],
                        ]);
                    }
                }
            }
        }
    }
    if (count($uploaded_files) > 0) {
        return $uploaded_files;
    }

    return false;
}

function get_upload_path($module = 'modules'): string
{
    $dir = FCPATH . 'uploads/' . $module . '/';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return $dir;
}

/**
 * Check for company logo upload
 * @return boolean
 */
function handle_saas_company_signature_upload()
{
    if (isset($_FILES['signature_image']) && _perfex_upload_error($_FILES['signature_image']['error'])) {
        set_alert('warning', _perfex_upload_error($_FILES['signature_image']['error']));

        return false;
    }
    if (isset($_FILES['signature_image']['name']) && $_FILES['signature_image']['name'] != '') {
        $path = get_upload_path_by_type('company');
        // Get the temp file path
        $tmpFilePath = $_FILES['signature_image']['tmp_name'];
        // Make sure we have a filepath
        if (!empty($tmpFilePath) && $tmpFilePath != '') {
            // Getting file extension
            $path_parts = pathinfo($_FILES['signature_image']['name']);
            $extension = $path_parts['extension'];
            $extension = strtolower($extension);
            $allowed_extensions = [
                'jpg',
                'jpeg',
                'png',
            ];
            if (!in_array($extension, $allowed_extensions)) {
                set_alert('warning', 'Image extension not allowed.');

                return false;
            }
            // Setup our new file path
            $filename = 'signature' . '.' . $extension;
            $newFilePath = $path . $filename;
            _maybe_create_upload_path($path);
            // Upload the file into the company uploads dir
            if (move_uploaded_file($tmpFilePath, $newFilePath)) {
                update_option('saas_signature_image', $filename);

                return true;
            }
        }
    }

    return false;
}

/**
 * Handle company favicon upload
 * @return boolean
 */
function handle_saas_favicon_upload()
{
    if (isset($_FILES['favicon']['name']) && $_FILES['favicon']['name'] != '') {
        $path = get_upload_path_by_type('company');
        // Get the temp file path
        $tmpFilePath = $_FILES['favicon']['tmp_name'];
        // Make sure we have a filepath
        if (!empty($tmpFilePath) && $tmpFilePath != '') {
            // Getting file extension
            $path_parts = pathinfo($_FILES['favicon']['name']);
            $extension = $path_parts['extension'];
            $extension = strtolower($extension);
            // Setup our new file path
            $filename = 'favicon' . '.' . $extension;
            $newFilePath = $path . $filename;
            _maybe_create_upload_path($path);
            // Upload the file into the company uploads dir
            if (move_uploaded_file($tmpFilePath, $newFilePath)) {
                update_option('saas_favicon', $filename);

                return true;
            }
        }
    }

    return false;
}

function get_saas_company_logo($uri = '', $href_class = '', $type = '')
{
    $company_logo = get_option('saas_company_logo' . ($type == 'dark' ? '_dark' : ''));
    $company_name = get_option('saas_companyname');

    if ($uri == '') {
        $logoURL = site_url();
    } else {
        $logoURL = site_url($uri);
    }

    if ($company_logo != '') {
        $logo = '<a href="' . $logoURL . '" class="logo img-responsive' . ($href_class != '' ? ' ' . $href_class : '') . '">
        <img src="' . base_url('uploads/company/' . $company_logo) . '" class="img-responsive" alt="' . html_escape($company_name) . '">
        </a>';
    } elseif ($company_name != '') {
        $logo = '<a href="' . $logoURL . '" class="' . $href_class . ' logo logo-text">' . $company_name . '</a>';
    } else {
        $logo = '';
    }
    echo $logo;
}


/**
 * @throws Exception
 */
function get_usages($company_info, $slug = ''): array
{
    if (empty($company_info)) {
        $company_info = new stdClass();
        $all_field = get_old_order_by('tbl_saas_package_field', null, 'order', 'asc');
        if (is_array($all_field) && count($all_field) > 0) {
            foreach ($all_field as $field) {
                $field_name = $field->field_name;
                $additional_field = 'additional_' . $field_name;
                $company_info->$field_name = false;
                $company_info->$additional_field = false;
            }
        }
    }

    $media_space = total_disk_space($company_info, true);

    $uses = array(
        [
            'name' => _l('staff'),
            'icon' => 'fa fa-users',
            'slug' => 'staff',
            'url' => admin_url('staff'),
            'total' => total_rows('staff'),
            'limit' => get_numeric($company_info->staff_no),
            'for' => 'staff_no',
        ], [
            'name' => _l('clients'),
            'icon' => 'fa-regular fa-user',
            'slug' => 'customers',
            'url' => admin_url('clients'),
            'total' => total_rows('clients'),
            // Core CRM: empty package limit must not hide Clients (treat as unlimited)
            'limit' => saas_core_feature_limit($company_info->client_no ?? null),
            'for' => 'client_no',
        ], [
            'name' => _l('projects'),
            'icon' => 'fa-solid fa-chart-gantt',
            'slug' => 'projects',
            'url' => admin_url('projects'),
            'total' => total_rows('projects'),
            'limit' => get_numeric($company_info->project_no),
            'for' => 'project_no',
        ],
        [
            'name' => _l('items'),
            'icon' => 'fa fa-cubes',
            'slug' => 'items',
            'url' => admin_url('invoice_items'),
            'total' => total_rows('items'),
            // Core sales lines: empty package limit must not disable Items / "Ajouter un article"
            'limit' => saas_core_feature_limit($company_info->item_no ?? null),
            'for' => 'item_no',
        ], [
            'name' => _l('invoices'),
            'icon' => 'fa-solid fa-receipt',
            'slug' => 'invoices',
            'url' => admin_url('invoices'),
            'total' => total_rows('invoices'),
            'limit' => get_numeric($company_info->invoice_no),
            'for' => 'invoice_no',
        ], [
            'name' => _l('estimates'),
            'icon' => 'fa fa-file-text',
            'slug' => 'estimates',
            'url' => admin_url('estimates'),
            'total' => total_rows('estimates'),
            'limit' => get_numeric($company_info->estimate_no),
            'for' => 'estimate_no',
        ], [
            'name' => _l('credit_notes'),
            'icon' => 'fa fa-file-text',
            'slug' => 'credit_notes',
            'url' => admin_url('credit_notes'),
            'total' => total_rows('creditnotes'),
            'limit' => get_numeric($company_info->credit_note_no),
            'for' => 'credit_note_no',
        ], [
            'name' => _l('proposals'),
            'icon' => 'fa fa-file-text',
            'slug' => 'proposals',
            'url' => admin_url('proposals'),
            'total' => total_rows('proposals'),
            'limit' => get_numeric($company_info->proposal_no),
            'for' => 'proposal_no',
        ], [
            'name' => _l('leads'),
            'icon' => 'fa fa-tty',
            'slug' => 'leads',
            'url' => admin_url('leads'),
            'total' => total_rows('leads'),
            // Core CRM: empty package limit must not hide Prospects (treat as unlimited)
            'limit' => saas_core_feature_limit($company_info->leads_no ?? null),
            'for' => 'leads_no',
        ], [
            'name' => _l('expenses'),
            'icon' => 'fa-regular fa-file-lines',
            'slug' => 'expenses',
            'url' => admin_url('expenses'),
            'total' => total_rows('expenses'),
            'limit' => get_numeric($company_info->expense_no),
            'for' => 'expense_no',
        ], [
            'name' => _l('contracts'),
            'icon' => 'fa-solid fa-file-contract',
            'slug' => 'contracts',
            'url' => admin_url('contracts'),
            'total' => total_rows('contracts'),
            'limit' => get_numeric($company_info->contract_no),
            'for' => 'contract_no',
        ], [
            'name' => _l('tasks'),
            'icon' => 'fa fa-tasks',
            'slug' => 'tasks',
            'url' => admin_url('tasks'),
            'total' => total_rows('tasks'),
            'limit' => get_numeric($company_info->tasks_no),
            'for' => 'tasks_no',
        ], [
            'name' => _l('tickets'),
            'icon' => 'fa-regular fa-life-ring',
            'slug' => 'support',
            'url' => admin_url('tickets'),
            'total' => total_rows('tickets'),
            'limit' => get_numeric($company_info->tickets),
            'for' => 'tickets',
        ],
    );

    if (!empty($media_space['total_space'])) {
        $uses[] = [
            'name' => _l('disk_space'),
            'icon' => 'fa fa-hdd',
            'slug' => 'media',
            'url' => admin_url('utilities/media'),
            'total' => $media_space['used_space'],
            'limit' => $media_space['total_space'],
            'total_in_text' => $media_space['used_space_text'],
            'limit_in_text' => $media_space['total_space_text'],
            'for' => 'disk_space',
        ];
    }

    // add active according to $all_field array field name and $uses array for field name
    $all_field = get_old_order_by('tbl_saas_package_field', null, 'order', 'asc');
    if (is_array($all_field) && count($all_field) > 0) {
        foreach ($all_field as $field) {
            $field_name = $field->field_name;
            $additional_field = 'additional_' . $field_name;
            foreach ($uses as $key => $use) {
                if ($field->field_name == $use['for']) {
                    $uses[$key]['active'] = $field->status;
                    $uses[$key]['for'] = $field_name;
                    $uses[$key]['additional_price'] = $company_info->$additional_field;
                }
            }
        }
    }

    $modules = (!empty($company_info->modules)) ? unserialize($company_info->modules) : [];
    if (is_array($modules) && count($modules) > 0) {
        foreach ($modules as $module) {
            $uses[] = [
                'name' => _l($module),
                'icon' => 'fa fa-book',
                'slug' => $module,
                'url' => '#',
                'total' => '<i class="fa fa-infinity"></i>',
                'limit' => '<i class="fa fa-infinity"></i>',
                'for' => $module,
                'active' => 'active',
            ];
        }
    }
    if ($slug != '') {
        return array_filter($uses, function ($use) use ($slug) {
            return $use['slug'] == $slug;
        });
    }
    return $uses;
}

function get_numeric($key)
{
    // get the value from $company_info by key and return it
    // if the value 0 then return unlimited
    // if the value > 0 then return the value
    // if the value is empty then false
    if (isset($key)) {
        if ($key === 0 || $key === '0' || $key === 'Yes') {
            return '<i class="fa fa-infinity"></i>';
        } elseif (is_numeric($key) && $key > 0) {
            return $key;
        } else {
            return false;
        }
    }
}

/**
 * Limit for core CRM features (clients / leads).
 * Empty package values used to hide those menus entirely — default to unlimited.
 *
 * @param mixed $key
 * @return mixed
 */
function saas_core_feature_limit($key)
{
    $limit = get_numeric($key);
    if ($limit === false || $limit === null) {
        return get_numeric(0);
    }

    return $limit;
}

/**
 * Whether a SaaS usage limit means "unlimited" (do not block inserts).
 *
 * @param mixed $limit
 */
function saas_is_unlimited_usage_limit($limit): bool
{
    if ($limit === false || $limit === null || $limit === '') {
        return true;
    }

    if ($limit === 0 || $limit === '0') {
        return true;
    }

    if (is_string($limit) && strpos($limit, 'fa-infinity') !== false) {
        return true;
    }

    return false;
}

/**
 * Menu / permission slugs that must stay available on every tenant.
 *
 * @return string[]
 */
function saas_protected_crm_features(): array
{
    return ['customers', 'leads', 'clients', 'items'];
}

function get_coupon_by_package_type($package_type)
{
    $where = array(
        'end_date >=' => date('Y-m-d'),
        'status' => 'active',
        'show_on_pricing' => 'Yes'
    );
    $coupon = get_old_result('tbl_saas_coupon', $where + array('package_type' => $package_type), false);

    if (!empty($coupon)) {
        return $coupon;
    }
    return false;
}

function apply_coupon($package)
{
    if (empty($package) || !is_object($package) || empty($package->id)) {
        return $package;
    }

    $where = array(
        'end_date >=' => date('Y-m-d'),
        'status' => 'active',
        'show_on_pricing' => 'Yes'
    );
    $coupon = get_old_result('tbl_saas_coupon', $where + array('package_id' => $package->id), false);
    if (!empty($coupon)) {
        $package_type = $coupon->package_type . '_price';
        $package_offer = $coupon->package_type . '_offer';
        if ($coupon->type == 1) {
            $package->$package_offer = $package->$package_type - ($package->$package_type * $coupon->amount / 100);
        } else {
            $package->$package_offer = $package->$package_type - $coupon->amount;
        }
    }
    $couponForAll = get_old_result('tbl_saas_coupon', $where + array('package_id' => 0), false);
    if (!empty($couponForAll)) {
        $packageType = $couponForAll->package_type . '_price';
        $packageOffer = $couponForAll->package_type . '_offer';

        if ($couponForAll->type == 1) {
            $package->$packageOffer = $package->$packageType - ($package->$packageType * $couponForAll->amount / 100);
        } else {
            $package->$packageOffer = $package->$packageType - $couponForAll->amount;
        }
    }


    return $package;
}

function module_direcoty($module, $concat = '')
{
    return 'modules/' . $module . '/' . $concat;
}

/**
 * @throws Exception
 */
function setBaseURL()
{
    if (!empty(subdomain())) {
        // redirect to main domain with current url
        $default_url = companyUrl();
        // get current url from browser
        $current_url = current_url();
        $current_url = str_replace($default_url, APP_BASE_URL, $current_url);
        redirect($current_url);
    }
}

function BaseUrl($url = '')
{
    return APP_BASE_URL . $url;
}

function companyBaseUrl($domain = null)
{
    if (!empty($domain)) {
        return config_item('default_url');
    }

    $default_url = config_item('main_url');
    if (empty($default_url)) {
        $default_url = config_item('default_url');
    }
    return $default_url;
}


function saas_payment_recorded($payment)
{

    // get session company info
    $CI =& get_instance();
    $sessionData = $CI->session->userdata('saas_payment_data');
    $invoice_id = '';

    if (!empty($sessionData['invoice_id'])) {
        $invoice_id = $sessionData['invoice_id'];
    } else {
        $invoice_id = $payment['invoiceid'];
    }
    $invoice = $CI->invoices_model->get($invoice_id);
    $companies_id = $invoice->client->saas_company_id;
    if (!empty($invoice) && !empty($companies_id)) {
        $subs_info = get_company_subscription_by_id($companies_id);
        $checkTemp = get_old_result('tbl_saas_temp_payment', array('invoice_id' => $invoice_id, 'companies_id' => $companies_id), false);
    }

    if (!empty($checkTemp) && !empty($subs_info)) {
        if (round($payment['amount']) !== round($checkTemp->amount)) {
            set_alert('danger', _l('payment_amount_not_match'));
            redirect(admin_url('dashboard'));
        } else {
            $CI = &get_instance();
            // load saas model
            $CI->load->model('saas/saas_model');
            $data = array();
            $data['package_id'] = $checkTemp->package_id;
            $data['billing_cycle'] = $checkTemp->billing_cycle;
            $data['coupon_code'] = $checkTemp->coupon_code;
            $data['expired_date'] = $checkTemp->expired_date;
            $data['new_module'] = $checkTemp->new_module;
            $data['new_limit'] = $checkTemp->new_limit;
            $data['mark_paid'] = 1;
            if ($checkTemp->coupon_code) {
                $data['is_coupon'] = 1;
            } else {
                $data['is_coupon'] = null;
            }
            $data['payment_method'] = $payment['paymentmode'];
            $packageForCurrency = get_old_result('tbl_saas_packages', ['id' => $data['package_id'] ?? 0], false);
            $data['currency'] = saas_package_currency($packageForCurrency);
            $data['amount'] = $payment['amount'];

            $r = $CI->saas_model->update_package($companies_id, $data);
            if (!empty($r)) {
                // delete temp payment
                $CI->saas_model->_table_name = 'tbl_saas_temp_payment';
                $CI->saas_model->delete_old(array('temp_payment_id' => $checkTemp->temp_payment_id));
            }
        }
    }

    return $payment;
}

function saas_vendor_default_name($name)
{
    $name = trim((string) $name);

    return $name === '' || strcasecmp($name, 'Perfect SaaS') === 0 || strcasecmp($name, 'Perfect Saas') === 0;
}

/**
 * Public brand. Vendor "Perfect SaaS" defaults are shown as Managio.
 */
function saas_brand_name()
{
    $name = trim((string) get_option('saas_companyname'));
    if (saas_vendor_default_name($name)) {
        return 'Managio';
    }

    return $name;
}

function saas_logo_is_vendor_default()
{
    $logo = (string) get_option('saas_company_logo');
    $defaults = [
        '',
        'd33bf9a5e1bb7471b7534ecfe8e12ff1.png',
        'd85f63a4a464cba0dcc2e84805f209c4.png',
    ];

    return in_array($logo, $defaults, true);
}

function saas_logo()
{
    $logo = get_option('saas_company_logo');
    // Stock Perfect SaaS artwork is not a custom logo.
    if (saas_logo_is_vendor_default()) {
        return '';
    }
    // check if logo is not empty and file exists
    if (!empty($logo) && file_exists(FCPATH . 'uploads/company/' . $logo)) {
        $logo = base_url('uploads/company/' . $logo);
    } else {
        return '';
    }
    return $logo;
}

function saas_base_url()
{
    $url = companyBaseUrl();
    // remove http:// or https:// from url
    $url = str_replace('http://', '', $url);
    $url = str_replace('https://', '', $url);
    // remove www. from url
    $url = str_replace('www.', '', $url);
    // remove last slash from url
    $url = rtrim($url, '/');
    return $url;
}

function check_reserved_tenant($value)
{

    $check = ConfigItems('saas_reserved_tenant');
    if (!empty($check)) {
        $reserved_tenant = explode(',', $check);
        if (in_array($value, $reserved_tenant)) {
            return true;
        }
    }
    return false;
}

function domainUrl($domain, $symbol = '-')
{
    // convert to lowercase and remove space,special character,dot and slash from $value variable and replace with underscore
    $domain = strtolower($domain);
    $domain = preg_replace('/\s+/', '_', $domain); // Replace spaces with '_'
    $domain = preg_replace('/[^a-zA-Z0-9]/', $symbol, $domain); // Replace non-alphanumeric characters with $symbol
    $domain = str_replace('.', $symbol, $domain); // Remove dots
    $domain = str_replace('/', $symbol, $domain); // Remove slashes
    $domain = str_replace(' ', $symbol, $domain); // Replace spaces with $symbol
    return $domain;
}

function db_name($domain = null)
{
    // replace all special characters with underscore
    return domainUrl($domain, '_');


}

/**
 * @throws Exception
 */
function subdomain()
{
    // Host/path detection only. Do not fall back to session `domain` on the
    // master instance — leftover tenant session made /admin think it was a
    // tenant and stripped (or crashed) the dashboard widgets.
    if (function_exists('is_subdomain')) {
        try {
            $fromHost = is_subdomain();
        } catch (Throwable $e) {
            log_message('error', 'subdomain(): ' . $e->getMessage());
            return '';
        }
        if (!empty($fromHost)) {
            return $fromHost;
        }
        return '';
    }

    $CI = &get_instance();
    return $CI->session->userdata('domain');
}

function get_theme_path_url($domain = ''): array
{
    $path = 'uploads/themebuilder/themes';
    if (!empty($domain)) {
        $path = 'uploads/themebuilder/' . $domain;
    }
    // check if theme folder is not exists then create it
    if (!is_dir(FCPATH . $path)) {
        mkdir(FCPATH . $path, 0777, true);
    }

    $themePath = FCPATH . $path;
    $themeUrl = base_url($path);
    return [$themePath, $themeUrl];
}

function get_theme_list()
{
    list($themePath, $themeUrl) = get_theme_path_url();
    $themes = array_filter(glob($themePath . '/*'), 'is_dir');
    return $themes;

}

function get_themes($domain = null): array
{
    $pages = [];
    $activeTheme = get_option('saas_default_theme') ?? '';
    if (!empty($domain)) {
        $activeTheme = get_option('default_theme') ?? '';
    }
    list($themePath, $themeUrl) = get_theme_path_url($domain);

    // get all parent directories in themes folder as themes name
    $themes = array_filter(glob($themePath . '/*'), 'is_dir');
    // check active theme is exists in themes folder then sort it to first
    if (in_array($themePath . '/' . $activeTheme, $themes)) {
        $activeThemePath = $themePath . '/' . $activeTheme;
        $activeThemeUrl = $themeUrl . '/' . $activeTheme;
        unset($themes[array_search($activeThemePath, $themes)]);
        array_unshift($themes, $activeThemeUrl);
    }

    foreach ($themes as $key => $theme) {
        $themeName = basename($theme);
        $htmlFiles = [];
        $patterns = [$themePath . '/' . $themeName . '/*.html', $themePath . '/' . $themeName . '/*/*.html'];
        // Get all files matching the patterns
        foreach ($patterns as $pattern) {
            $htmlFiles = array_merge($htmlFiles, glob($pattern));
        }

        foreach ($htmlFiles as $index => $file) {
            if (stripos($file, 'new-page-blank-template.html') !== false) continue; //skip template files
            $pathInfo = pathinfo($file);
            $extension = $pathInfo['extension'];
            if ($extension !== 'html') continue;

//            $basePath = preg_replace('@^' . $themePath . '/@', '', $pathInfo['dirname']);
            $basePath = preg_replace('@^' . preg_quote($themePath, '@') . '/@', '', $pathInfo['dirname']);


            $realFilename = $filename = $pathInfo['filename'];
            $folder = preg_replace('@/.+?$@', '', $basePath);
            $subfolder = preg_replace('@^.+?/@', '', $pathInfo['dirname']);

            if ($subfolder) {
                if ($filename == 'index')
                    $filename = basename($subfolder);
                else if ($folder !== basename($subfolder))
                    $filename = basename($subfolder) . '/' . $filename;
            }
            $url = str_ireplace($themePath, $themeUrl, $pathInfo['dirname'] . '/' . $pathInfo['basename']);

            $page = [
                "name" => basename($themeName) . ' - ' . ($filename),
                "title" => ucfirst($filename),
                "file" => str_ireplace($themePath, '', $file),
                "url" => $url,
                "folder" => empty($folder) ? 'themes' : $folder,
                "base_path_url" => str_ireplace(basename($realFilename) . '.' . $extension, '', $url)
            ];
            $pages[] = $page;
        }
    }
    return $pages;
}

function saas_remove_dir($target)
{
    try {
        if (is_dir($target)) {
            $dir = new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS);
            foreach (new RecursiveIteratorIterator($dir, RecursiveIteratorIterator::CHILD_FIRST) as $filename => $file) {
                if (is_file($filename)) {
                    unlink($filename);
                } else {
                    saas_remove_dir($filename);
                }
            }
            return rmdir($target); // Now remove target folder
        }
    } catch (\Exception $e) {
    }
    return false;
}

/**
 * Run module install.php and pending migrations on the current DB connection.
 * Used when SaaS provisions tenants without firing activate_* hooks (license/UI).
 */
function saas_provision_module_database($module_name)
{
    $CI = &get_instance();

    if (empty($module_name) || !is_string($module_name)) {
        return false;
    }

    $mod = $CI->app_modules->get($module_name);
    if (empty($mod['path'])) {
        return false;
    }

    $installFile = rtrim($mod['path'], '/\\') . DIRECTORY_SEPARATOR . 'install.php';
    if (is_file($installFile)) {
        if ($module_name === 'accounting') {
            if (function_exists('managio_accounting_apply_php82_patches')) {
                managio_accounting_apply_php82_patches();
            }

            if (function_exists('managio_accounting_register_install_fallbacks')) {
                managio_accounting_register_install_fallbacks();
            }

            $requireInstall = function () use ($installFile, $CI) {
                // Legacy module install scripts still reference $CI directly;
                // the closure must carry the active controller instance into scope.
                require $installFile;
            };

            try {
                if (function_exists('managio_accounting_run_with_deprecation_suppressed')
                    && function_exists('managio_accounting_is_php82_patch_applied')
                    && !managio_accounting_is_php82_patch_applied()) {
                    managio_accounting_run_with_deprecation_suppressed($requireInstall);
                } else {
                    $requireInstall();
                }
            } catch (Throwable $e) {
                log_message(
                    'error',
                    '[saas_provision_module_database] accounting install.php failed: '
                    . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
                );

                return false;
            }
        } else {
            // require (not require_once): master may have already included install.php
            // in this request, which would skip tenant table creation.
            require $installFile;
        }
        log_message('debug', '[saas_provision_module_database] install.php module=' . $module_name);
    }

    if ($CI->app_modules->is_installed($module_name)
        && $CI->app_modules->is_database_upgrade_required($module_name)) {
        $migration = new App_module_migration($module_name);
        $migration->to_latest();
        log_message('debug', '[saas_provision_module_database] migrations module=' . $module_name);
    }

    // Mailbox sidebar only renders when mailbox_enabled=1 (set in install.php).
    if ($module_name === 'mailbox' && function_exists('update_option')) {
        update_option('mailbox_enabled', 1);
    }

    return true;
}

function saas_db_activate_module($module)
{
    $CI = &get_instance();
    $db_name = $CI->session->userdata('new_db_name');
    $CI->db = config_db($db_name);
    $CI->db->query("SET SESSION sql_mode = ''");
    $CI->db->db_debug = false;
}

function saas_db_module_activated($module)
{
    $CI = &get_instance();
    $db_name = $CI->session->userdata('new_db_name');
    $CI->db = config_db($db_name);
    $CI->db->query("SET SESSION sql_mode = ''");
    $CI->db->db_debug = false;
}

function saas_db_deactivate_module($module)
{
    $CI = &get_instance();
    $db_name = $CI->session->userdata('new_db_name');
    $CI->db = config_db($db_name);
    $CI->db->query("SET SESSION sql_mode = ''");
    $CI->db->db_debug = false;
}

function get_frequency(): array
{
    $frequency = [
        [
            'name' => 'monthly',
            'value' => 'monthly_price',
            'label' => _l('monthly'),
            'class' => 'btn-primary',
        ],
        [
            'name' => 'yearly',
            'value' => 'yearly_price',
            'label' => _l('yearly'),
            'class' => 'btn-default',
        ],
        [
            'name' => 'lifetime',
            'value' => 'lifetime_price',
            'label' => _l('lifetime'),
            'class' => 'btn-default',
        ]
    ];
    return $frequency;
}

function get_active_frequency($for_select = null): array
{
    $frequency = get_frequency();
    $disabled_frequency = get_option('saas_disable_frequency');
    if (!empty($disabled_frequency)) {
        $disabled_frequency = ($disabled_frequency)
            ? json_decode($disabled_frequency)
            : [];
        // check if $disabled_frequency is object then convert it to array
        if (is_object($disabled_frequency)) {
            $disabled_frequency = (array)$disabled_frequency;
        }
        // remove disabled frequency from frequency array and return it
        foreach ($frequency as $key => $value) {
            if ($value['value'] == 'monthly_price') {
                continue;
            }
            if (in_array($value['value'], $disabled_frequency)) {
                unset($frequency[$key]);
            }
        }
    }
    if (!empty($for_select)) {
        $frequency = array_column($frequency, 'label', 'value');
    }
    return $frequency;

}

function get_join_data($table, $select = '*', $where = null, $join = null, $row = null, $order = null)
{
    $CI = &get_instance();
    if ($select == '*') {
        $CI->db->select('*', false);
    } else {
        $CI->db->select("$select", false);
    }
    $CI->db->from($table);
    if (!empty($join)) {
        foreach ($join as $tbl => $wh) {
            $CI->db->join($tbl, $wh, 'left');
        }
    }
    if (!empty($where)) {
        $CI->db->where($where);
    }
    if (!empty($order)) {
        // is array
        if (is_array($order)) {
            foreach ($order as $key => $value) {
                $CI->db->order_by($key, $value);
            }
        } else {
            $CI->db->order_by($order);
        }
    }

    $query = $CI->db->get();
    if (!empty($row) && $row === 'array') {
        $result = $query->result_array();
    } else if (!empty($row) && $row === 'object') {
        $result = $query->result();
    } else {
        $result = $query->row();
    }
    return $result;
}

function get_old_join_data($table, $select = '*', $where = null, $join = null, $row = null, $order = null)
{
    $CI = &get_instance();
    $CI->old_db = config_db(NULL, true);
    if ($select == '*') {
        $CI->old_db->select('*', false);
    } else {
        $CI->old_db->select("$select", false);
    }
    $CI->old_db->from($table);
    if (!empty($join)) {
        foreach ($join as $tbl => $wh) {
            $CI->old_db->join($tbl, $wh, 'left');
        }
    }
    if (!empty($where)) {
        $CI->old_db->where($where);
    }
    if (!empty($order)) {
        // is array
        if (is_array($order)) {
            foreach ($order as $key => $value) {
                $CI->old_db->order_by($key, $value);
            }
        } else {
            $CI->old_db->order_by($order);
        }
    }

    $query = $CI->old_db->get();
    if (!empty($row) && $row === 'array') {
        $result = $query->result_array();
    } else if (!empty($row) && $row === 'object') {
        $result = $query->result();
    } else {
        $result = $query->row();
    }
    return $result;
}

function is_saas_expired($company)
{
    $result = is_account_running($company, true);
    if (!empty($result['trial'])) {
        $trial_period = $result['trial'];
    } else {
        $trial_period = $result['running'];
    }
    if ($trial_period <= 0) {
        redirect('upgrade');
    }
}

function login_to_client($company_id)
{
    if (is_client_logged_in()) {
        return false;
    }

    $client_id = get_saas_client_id($company_id);
    $company_info = get_old_result('tbl_saas_companies', array('id' => $company_id), false);

    $contact = get_old_result(db_prefix() . 'contacts', array('email' => $company_info->email), false);
    if (empty($contact)) {
        $contact = get_old_result(db_prefix() . 'contacts', array('is_primary' => 1, 'userid' => get_saas_client_id()), false);
    }
    if (empty($contact)) {
        // create new contact
        $CI = &get_instance();
        $CI->load->model('saas_model');
        $password = $company_info->password;
        // check if password is empty then create new password
        if (empty($password)) {
            $password = '123456';
        }
        $bcrypt = null;
        // check password is encrypted or not
        if (strlen($password) < 20) {
            $bcrypt = true;
        }
        $CI->saas_model->create_contact($company_info, $client_id, $password, $bcrypt);
    }
    login_as_client($client_id);
    // redirect to to current url
    redirect(current_url());
}

function seed_db()
{
    $company_seed = get_old_result('tbl_saas_companies', array('for_seed' => 'yes', 'domain' => 'company_seed'), true);
    if (empty($company_seed)) {
        return false;
    }
    return $company_seed;
}

function get_default_modules(): array
{
    // leads stays listed for UI history but is stripped in disabled_default_modules (core CRM)
    $modules = ['projects', 'tasks', 'expenses', 'proposals', 'estimates', 'estimate_request', 'tickets', 'reports', 'contracts', 'knowledge_base', 'custom_fields', 'credit_notes', 'subscriptions', 'invoices', 'items', 'payments'];
    asort($modules);
    return $modules;
}

/**
 * @throws Exception
 */
function disabled_default_modules($domain = null, $mode = "controller")
{
    $subs = get_company_subscription($domain, 'running');

    $modules = [];
    if (!empty($subs) && is_object($subs) && !empty($subs->disabled_modules)) {
        $modules = unserialize($subs->disabled_modules);
        if (!is_array($modules)) {
            $modules = [];
        }
    }

    // Never disable core CRM (Clients / Prospects)
    $protected = saas_protected_crm_features();
    $modules = array_values(array_filter($modules, static function ($value) use ($protected) {
        return $value !== '' && $value !== null && !in_array($value, $protected, true);
    }));

    if ($mode !== "controller") {
        // Adapt for menu and tabs check
        foreach ($modules as $key => $value) {
            if (empty($value)) unset($modules[$key]);
            if (stripos($value, '_') !== false)
                $modules[] = str_replace('_', '-', $value);

            if ($value === 'tickets') {
                $modules[] = 'support';
            }
        }
    }
    if (in_array('invoices', $modules)) {
        $modules[] = 'taxes';
        $modules[] = 'currencies';
    }
    if (in_array('payments', $modules)) {
        $modules[] = 'paymentmodes';
        $modules[] = 'currencies';
    }
    if (in_array('credit_notes', $modules)) {
        $modules[] = 'creditnotes';
    }
    return $modules;
}

function isClientLogin($company_id = null)
{
    if (!is_client_logged_in() && !empty($company_id)) {
        login_to_client($company_id);
    } elseif (!is_client_logged_in() && empty($company_id)) {
        redirect('authentication/login');
    }
}

function saas_client_billing_prefix(): string
{
    if (is_client_logged_in() && empty(subdomain())) {
        return 'clients/';
    }

    return 'admin/';
}

/**
 * Explains why get_company_info() could not resolve a subscription.
 * Every step of the lookup chain is reported so the failing link is visible.
 */
function saas_billing_diagnostics(): array
{
    $CI = &get_instance();
    $db = saas_master_db();

    try {
        $detectedSubdomain = function_exists('is_subdomain') ? (is_subdomain() ?: '(none)') : '(n/a)';
    } catch (Throwable $e) {
        $detectedSubdomain = 'error: ' . $e->getMessage();
    }

    $info = [
        'host' => $_SERVER['HTTP_HOST'] ?? '',
        'is_subdomain' => $detectedSubdomain,
        'session_domain' => $CI->session->userdata('domain') ?: '(none)',
        'session_db_name' => $CI->session->userdata('db_name') ?: '(none)',
        'client_user_id' => function_exists('get_client_user_id') ? (get_client_user_id() ?: '(none)') : '(n/a)',
        'contact_user_id' => function_exists('get_contact_user_id') ? (get_contact_user_id() ?: '(none)') : '(n/a)',
        'contact_email' => '(none)',
        'client_saas_company_id' => '(null)',
        'company_matched_by_email' => '(none)',
        'resolved_company_id' => '(none)',
        'company_status' => '(no company row)',
        'history_rows' => 0,
        'history_active_rows' => 0,
    ];

    if (empty($db) || !is_object($db)) {
        $info['fatal'] = 'master database connection unavailable';
        return $info;
    }

    if (is_numeric($info['contact_user_id'])) {
        $contact = $db->select('email')
            ->from(db_prefix() . 'contacts')
            ->where('id', $info['contact_user_id'])
            ->get()
            ->row();
        if (!empty($contact->email)) {
            $info['contact_email'] = $contact->email;

            $byEmail = $db->select('id')
                ->from('tbl_saas_companies')
                ->where('LOWER(email) = ' . $db->escape(strtolower(trim($contact->email))), null, false)
                ->order_by('id', 'desc')
                ->get()
                ->row();
            $info['company_matched_by_email'] = !empty($byEmail->id) ? $byEmail->id : '(no company with this email)';
        }
    }

    if (is_numeric($info['client_user_id'])) {
        $client = $db->select('saas_company_id')
            ->from(db_prefix() . 'clients')
            ->where('userid', $info['client_user_id'])
            ->get()
            ->row();
        if (!empty($client->saas_company_id)) {
            $info['client_saas_company_id'] = $client->saas_company_id;
        }
    }

    $companyId = get_company_id();
    if (!empty($companyId)) {
        $info['resolved_company_id'] = $companyId;

        $company = $db->select('status,domain,email')
            ->from('tbl_saas_companies')
            ->where('id', $companyId)
            ->get()
            ->row();
        if (!empty($company)) {
            $info['company_status'] = $company->status . ' / ' . $company->domain . ' / ' . $company->email;
        }

        $info['history_rows'] = (int) $db->where('companies_id', $companyId)
            ->count_all_results('tbl_saas_companies_history');
        $info['history_active_rows'] = (int) $db->where('companies_id', $companyId)
            ->where('active', 1)
            ->count_all_results('tbl_saas_companies_history');
    }

    return $info;
}

function saas_can_manage_subscription($company_id): bool
{
    if (empty($company_id)) {
        return false;
    }
    if (function_exists('super_admin_access') && super_admin_access()) {
        return true;
    }
    if (is_client_logged_in()) {
        return (int) get_company_id() === (int) $company_id;
    }
    if (is_staff_logged_in() && !empty(subdomain())) {
        $current = get_company_subscription();

        return !empty($current) && (int) $current->companies_id === (int) $company_id;
    }

    return false;
}

function saas_billing_redirect($company_id = null): string
{
    if (is_client_logged_in()) {
        return 'clients/billings';
    }
    if (!empty(subdomain())) {
        return 'admin/dashboard';
    }
    // Staff only — never send freemium buyers to admin company details
    if (is_staff_logged_in() && !empty($company_id)) {
        return 'saas/companies/details/' . $company_id;
    }
    if (!empty($company_id)) {
        $company = get_old_result('tbl_saas_companies', ['id' => $company_id], false);
        if (!empty($company->domain) && function_exists('companyUrl')) {
            return rtrim(companyUrl($company->domain), '/') . '/admin';
        }
        if (!empty($company->activation_code)) {
            return 'checkout/' . $company->activation_code;
        }
    }

    return 'clients/billings';
}

function saas_load_gateway($gateway_name)
{
    if (empty($gateway_name)) {
        return null;
    }
    $class = 'Saas_' . ucfirst($gateway_name);
    if (function_exists('saas_gateway_class_exists')) {
        if (!saas_gateway_class_exists($gateway_name)) {
            return null;
        }
    } elseif (!class_exists($class)) {
        return null;
    }
    try {
        return new $class();
    } catch (Throwable $e) {
        log_message('error', 'SaaS gateway "' . $class . '" failed: ' . $e->getMessage());

        return null;
    }
}

function all_packages()
{
    return get_old_result('tbl_saas_packages', array('status' => 'published'));
}

if (!function_exists('is_serialized')) {
function is_serialized($data)
{
    // if it isn't a string, it isn't serialized
    if (!is_string($data)) {
        return false;
    }
    $data = trim($data);
    if ('N;' == $data) {
        return true;
    }
    if (!preg_match('/^([adObis]):/', $data, $badions)) {
        return false;
    }
    switch ($badions[1]) {
        case 'a':
        case 'O':
        case 's':
            if (preg_match("/^{$badions[1]}:[0-9]+:.*[;}]\$/s", $data)) {
                return true;
            }
            break;
        case 'b':
        case 'i':
        case 'd':
            if (preg_match("/^{$badions[1]}:[0-9.E-]+;\$/", $data)) {
                return true;
            }
            break;
    }
    return false;

}
}

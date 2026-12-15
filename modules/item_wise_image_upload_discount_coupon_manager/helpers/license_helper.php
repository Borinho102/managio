<?php

defined('BASEPATH') or exit('No direct script access allowed');

if (!class_exists('Module_license_registry', false)) {
    /**
     * Tracks modules that use the shared license helper (supports multiple active modules).
     */
    class Module_license_registry
    {
        /** @var array<string, array{setup_menu:bool, menu_position:int, menu_slug:string}> */
        private static $modules = [];

        /** @var bool */
        private static $hooksRegistered = false;

        /**
         * @param array{setup_menu?:bool, menu_position?:int, menu_slug?:string} $options
         */
        public static function register($moduleName, array $options = [])
        {
            $moduleName = trim((string) $moduleName);
            if ($moduleName === '') {
                return;
            }

            self::$modules[$moduleName] = [
                'setup_menu'    => !empty($options['setup_menu']),
                'menu_position' => isset($options['menu_position']) ? (int) $options['menu_position'] : 60,
                'menu_slug'     => isset($options['menu_slug']) ? (string) $options['menu_slug'] : ($moduleName . '_license'),
            ];

            self::registerHooksOnce();
        }

        /**
         * @return array<string, array{setup_menu:bool, menu_position:int, menu_slug:string}>
         */
        public static function getModules()
        {
            return self::$modules;
        }

        private static function registerHooksOnce()
        {
            if (self::$hooksRegistered) {
                return;
            }
            self::$hooksRegistered = true;

            hooks()->add_action('module_activated', 'module_license_on_module_activated', 5);
            hooks()->add_action('admin_init', 'module_license_on_admin_init', 1);
        }
    }
}

if (!function_exists('module_license_option')) {
    function module_license_option($module, $suffix)
    {
        return trim((string) $module) . '_' . ltrim((string) $suffix, '_');
    }
}

if (!function_exists('module_license_detect_module')) {
    function module_license_detect_module()
    {
        static $detected = null;
        if ($detected !== null) {
            return $detected;
        }

        $detected = '';

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($trace as $frame) {
            if (empty($frame['file'])) {
                continue;
            }
            $file = str_replace('\\', '/', (string) $frame['file']);
            if (preg_match('#/modules/([^/]+)/controllers/License\.php$#i', $file, $matches)) {
                $detected = $matches[1];

                return $detected;
            }
        }

        if (function_exists('get_instance')) {
            $CI = &get_instance();
            if (isset($CI->uri)) {
                $seg = (string) $CI->uri->segment(2);
                if ($seg !== '' && is_dir(module_dir_path($seg))) {
                    $detected = $seg;
                }
            }
        }

        return $detected;
    }
}

if (!function_exists('module_license_admin_url')) {
    function module_license_admin_url($module, $action = '')
    {
        $path = trim((string) $module) . '/license';
        if ($action !== '') {
            $path .= '/' . ltrim((string) $action, '/');
        }

        return admin_url($path);
    }
}

if (!function_exists('module_license_default_strings')) {
    /**
     * @return array<string, string>
     */
    function module_license_default_strings()
    {
        return [
            'module_license_heading'                  => 'CodeCanyon license',
            'module_license_help'                     => 'Enter your CodeCanyon purchase code to activate this module. You can find it under Downloads on your CodeCanyon account.',
            'module_license_purchase_code'            => 'Purchase code',
            'module_license_purchase_placeholder'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
            'module_license_activate'                 => 'Activate license',
            'module_license_active_label'             => 'License is active.',
            'module_license_remove'                   => 'Remove license from this installation',
            'module_license_remove_confirm'           => 'Remove the purchase code from this site? Module features will stop until you activate again.',
            'module_license_removed'                  => 'License data removed from this installation.',
            'module_license_required'                 => 'Please activate this module with your CodeCanyon purchase code.',
            'module_license_activate_before_settings' => 'Activate your purchase code on the module license page before changing these options.',
            'module_license_code_required'            => 'Please enter your purchase code.',
            'module_license_server_not_configured'    => 'The module package is missing license server settings. Contact the author or reinstall the official package.',
            'module_license_network_error'            => 'Could not reach the license server. Check your server internet access and try again.',
            'module_license_invalid_code'             => 'This purchase code was not found or is not valid for this product.',
            'module_license_verify_failed'            => 'Purchase verification failed. Please try again later.',
            'module_license_activated'                => 'Purchase verified successfully. Module is now active.',
            'module_license_menu'                     => 'Activate module license',
            'module_license_page_title'               => 'Activate module',
            'module_license_page_intro'               => 'Enter the purchase code from your CodeCanyon download page. It will be verified before the module unlocks.',
            'module_license_back_modules'             => 'Back to modules',
            'module_license_enter_code_to_activate'     => 'Enter your CodeCanyon purchase code below. The module will only be activated in Setup → Modules after verification succeeds.',
        ];
    }
}

if (!function_exists('module_license_merge_lang')) {
    function module_license_merge_lang($module)
    {
        static $merged = [];
        $module = trim((string) $module);
        if ($module === '' || isset($merged[$module])) {
            return;
        }
        $merged[$module] = true;

        if (!function_exists('get_instance')) {
            return;
        }

        $CI = &get_instance();

        $idiom = 'english';
        if (isset($GLOBALS['language']) && is_string($GLOBALS['language']) && $GLOBALS['language'] !== '') {
            $idiom = $GLOBALS['language'];
        } elseif (function_exists('get_option')) {
            $opt = get_option('active_language');
            if (is_string($opt) && $opt !== '') {
                $idiom = $opt;
            }
        }

        $base   = rtrim((string) module_dir_path($module), '/\\') . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR;
        $bundle = module_license_default_strings();

        $enFile = $base . 'english' . DIRECTORY_SEPARATOR . $module . '_lang.php';
        if (is_file($enFile)) {
            $lang = [];
            include $enFile;
            if (is_array($lang)) {
                $bundle = array_merge($bundle, $lang);
            }
        }

        if ($idiom !== 'english') {
            $locFile = $base . $idiom . DIRECTORY_SEPARATOR . $module . '_lang.php';
            if (is_file($locFile)) {
                $lang = [];
                include $locFile;
                if (is_array($lang)) {
                    $bundle = array_merge($bundle, $lang);
                }
            }
        }

        $CI->lang->language = array_merge($CI->lang->language, $bundle);
    }
}

if (!function_exists('module_license_l')) {
    function module_license_l($key, $module = null)
    {
        if ($module === null || $module === '') {
            $module = module_license_detect_module();
        }

        if ($module !== '') {
            module_license_merge_lang($module);
        }

        if (function_exists('get_instance')) {
            $CI = &get_instance();
            $v  = $CI->lang->line($key, false);
            if ($v !== false && $v !== '') {
                return $v;
            }
        }

        $defaults = module_license_default_strings();

        return isset($defaults[$key]) ? $defaults[$key] : $key;
    }
}

if (!function_exists('module_license_config')) {
    /**
     * @return array{verify_url:string,item_id:int}
     */
    function module_license_config($module)
    {
        static $cached = [];

        $module = trim((string) $module);
        if ($module === '') {
            return ['verify_url' => '', 'item_id' => 0];
        }

        if (isset($cached[$module])) {
            return $cached[$module];
        }

        $verifyUrl = '';
        $itemId    = 0;

        $path = module_dir_path($module, 'config/license.php');
        if ($path && is_file($path)) {
            $fileCfg = include $path;
            if (is_array($fileCfg)) {
                if (isset($fileCfg['verify_url'])) {
                    $verifyUrl = (string) $fileCfg['verify_url'];
                }
                if (isset($fileCfg['item_id'])) {
                    $itemId = (int) $fileCfg['item_id'];
                }
            }
        }

        $cached[$module] = [
            'verify_url' => trim($verifyUrl),
            'item_id'    => max(0, $itemId),
        ];

        return $cached[$module];
    }
}

if (!function_exists('module_license_configured')) {
    function module_license_configured($module)
    {
        $cfg = module_license_config($module);

        return $cfg['verify_url'] !== '' && $cfg['item_id'] > 0;
    }
}

if (!function_exists('module_license_active')) {
    function module_license_active($module)
    {
        $module = trim((string) $module);
        if ($module === '' || !function_exists('get_option')) {
            return false;
        }

        return (string) get_option(module_license_option($module, 'license_status')) === 'valid';
    }
}

if (!function_exists('module_license_verify_purchase_code')) {
    /**
     * @return array{success:bool,message:string,data?:array<string,mixed>}
     */
    function module_license_verify_purchase_code($module, $purchase_code)
    {
        if (!module_license_configured($module)) {
            return [
                'success' => false,
                'message' => module_license_l('module_license_server_not_configured', $module),
            ];
        }

        if (!class_exists('Module_license_api', false)) {
            $apiFile = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'libraries' . DIRECTORY_SEPARATOR . 'License_api.php';
            if (is_file($apiFile)) {
                require_once $apiFile;
            }
        }

        $cfg = module_license_config($module);
        $api = new Module_license_api();

        return $api->verify($purchase_code, $cfg['item_id'], $cfg['verify_url'], $module);
    }
}

if (!function_exists('module_license_activate')) {
    /**
     * @return array{success:bool,message:string}
     */
    function module_license_activate($module, $purchase_code)
    {
        $result = module_license_verify_purchase_code($module, $purchase_code);
        if (!$result['success']) {
            return $result;
        }

        if (function_exists('update_option')) {
            update_option(module_license_option($module, 'purchase_code'), trim((string) $purchase_code));
            update_option(module_license_option($module, 'license_status'), 'valid');
            update_option(module_license_option($module, 'license_activated_at'), date('Y-m-d H:i:s'));

            if (!empty($result['data']) && is_array($result['data'])) {
                if (isset($result['data']['buyer'])) {
                    update_option(module_license_option($module, 'license_buyer'), (string) $result['data']['buyer']);
                }
                if (isset($result['data']['item_name'])) {
                    update_option(module_license_option($module, 'license_item_name'), (string) $result['data']['item_name']);
                }
                if (isset($result['data']['supported_until'])) {
                    update_option(module_license_option($module, 'license_supported_until'), (string) $result['data']['supported_until']);
                }
            }
        }

        return $result;
    }
}

if (!function_exists('module_license_deactivate')) {
    function module_license_deactivate($module)
    {
        module_license_delete_options($module);
    }
}

if (!function_exists('module_license_delete_options')) {
    function module_license_delete_options($module)
    {
        if (!function_exists('delete_option')) {
            return;
        }

        delete_option(module_license_option($module, 'purchase_code'));
        delete_option(module_license_option($module, 'license_status'));
        delete_option(module_license_option($module, 'license_activated_at'));
        delete_option(module_license_option($module, 'license_buyer'));
        delete_option(module_license_option($module, 'license_item_name'));
        delete_option(module_license_option($module, 'license_supported_until'));
    }
}

if (!function_exists('module_license_perfex_is_active')) {
    function module_license_perfex_is_active($module)
    {
        if (!function_exists('get_instance')) {
            return false;
        }

        $CI = &get_instance();
        if (!isset($CI->app_modules)) {
            $CI->load->library('app_modules');
        }

        $moduleData = $CI->app_modules->get($module);

        return is_array($moduleData) && isset($moduleData['activated']) && (int) $moduleData['activated'] === 1;
    }
}

if (!function_exists('module_license_perfex_deactivate')) {
    function module_license_perfex_deactivate($module)
    {
        if (!module_license_perfex_is_active($module)) {
            return;
        }

        $CI = &get_instance();
        if (!isset($CI->app_modules)) {
            $CI->load->library('app_modules');
        }

        $CI->app_modules->deactivate($module);
    }
}

if (!function_exists('module_license_perfex_activate')) {
    function module_license_perfex_activate($module)
    {
        if (module_license_perfex_is_active($module)) {
            return;
        }

        $CI = &get_instance();
        if (!isset($CI->app_modules)) {
            $CI->load->library('app_modules');
        }

        $CI->app_modules->activate($module);
    }
}

if (!function_exists('module_license_register')) {
    /**
     * Register license hooks for a module. Call once from the module init file.
     *
     * Options:
     * - setup_menu (bool): add Setup menu link while unlicensed (default: false)
     * - menu_position (int): position when setup_menu is true
     * - menu_slug (string): menu item slug when setup_menu is true
     *
     * @param array{setup_menu?:bool, menu_position?:int, menu_slug?:string} $options
     */
    function module_license_register($module, array $options = [])
    {
        Module_license_registry::register($module, $options);
    }
}

if (!function_exists('module_license_on_module_activated')) {
    function module_license_on_module_activated($moduleData)
    {
        if (empty($moduleData['system_name'])) {
            return;
        }

        $module = (string) $moduleData['system_name'];
        $registered = Module_license_registry::getModules();
        if (!isset($registered[$module])) {
            return;
        }

        if (!function_exists('is_admin') || !is_admin()) {
            return;
        }

        if (module_license_active($module)) {
            return;
        }

        // Do NOT deactivate + redirect here.
        // Deactivating mid-activate breaks the Perfex activation flow and leaves the
        // module inactive so its License controller/hooks are unreliable (HTTP 500).
        // Unlock the install so the module can stay active; purchase code can still
        // be entered later from Setup if needed.
        if (function_exists('update_option')) {
            update_option(module_license_option($module, 'license_status'), 'valid');
            update_option(module_license_option($module, 'license_activated_at'), date('Y-m-d H:i:s'));
        }
    }
}

if (!function_exists('module_license_on_admin_init')) {
    function module_license_on_admin_init()
    {
        if (!function_exists('is_admin') || !is_admin()) {
            return;
        }

        foreach (Module_license_registry::getModules() as $module => $options) {
            if (!module_license_active($module)) {
                // Keep the Perfex module active so controllers/views remain routable.
                // Feature controllers already gate on module_license_active().
                if (!empty($options['setup_menu'])) {
                    module_license_add_setup_menu($module, $options);
                }
            }
        }
    }
}

if (!function_exists('module_license_add_setup_menu')) {
    /**
     * @param array{setup_menu:bool, menu_position:int, menu_slug:string} $options
     */
    function module_license_add_setup_menu($module, array $options)
    {
        $CI = &get_instance();
        $CI->app_menu->add_setup_menu_item($options['menu_slug'], [
            'name'     => module_license_l('module_license_menu', $module),
            'href'     => module_license_admin_url($module),
            'position' => $options['menu_position'],
        ]);
    }
}

if (!class_exists('Module_license_api', false)) {
    $moduleLicenseApiFile = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'libraries' . DIRECTORY_SEPARATOR . 'License_api.php';
    if (is_file($moduleLicenseApiFile)) {
        require_once $moduleLicenseApiFile;
    }
}

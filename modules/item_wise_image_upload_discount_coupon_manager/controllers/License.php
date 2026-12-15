<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Dedicated license controller — purchase code verification only.
 * Copy this file as-is to any module; module name is detected automatically.
 */
class License extends AdminController
{
    /** @var string */
    protected $module = '';

    public function __construct()
    {
        parent::__construct();
        $this->module = basename(dirname(__DIR__));
        $this->load->helper($this->module . '/license');
    }

    /**
     * License activation form.
     */
    public function index()
    {
        if (!is_admin()) {
            access_denied('Modules');
        }

        $data['module']               = $this->module;
        $data['title']                = module_license_l('module_license_page_title', $this->module);
        $data['license_active']       = module_license_active($this->module);
        $data['purchase_code_masked'] = '';
        $data['alerts']               = $this->_flash_alerts();

        if (function_exists('get_option')) {
            $pc = (string) get_option(module_license_option($this->module, 'purchase_code'));
            if ($pc !== '') {
                $data['purchase_code_masked'] = strlen($pc) > 8
                    ? (substr($pc, 0, 4) . str_repeat('•', max(0, strlen($pc) - 8)) . substr($pc, -4))
                    : str_repeat('•', strlen($pc));
            }
        }

        $this->load->view($this->module . '/license', $data);
    }

    /**
     * Verify purchase code with the license server.
     */
    public function verify()
    {
        if (!is_admin()) {
            access_denied('Modules');
        }

        if (!$this->input->post()) {
            redirect(module_license_admin_url($this->module));
        }

        $code = trim((string) $this->input->post('purchase_code'));
        $res  = module_license_activate($this->module, $code);

        if ($res['success']) {
            module_license_perfex_activate($this->module);
            set_alert('success', $res['message']);
            redirect(admin_url('modules'));
        }

        module_license_perfex_deactivate($this->module);

        $errorMessage = isset($res['message']) && trim((string) $res['message']) !== ''
            ? (string) $res['message']
            : module_license_l('module_license_verify_failed', $this->module);

        set_alert('danger', $errorMessage);
        redirect(module_license_admin_url($this->module));
    }

    /**
     * Remove stored license from this installation.
     */
    public function remove()
    {
        if (!is_admin()) {
            access_denied('Modules');
        }

        module_license_deactivate($this->module);
        module_license_perfex_deactivate($this->module);
        set_alert('success', module_license_l('module_license_removed', $this->module));

        redirect(admin_url('modules'));
    }

    /**
     * @return array<int, array{type:string, message:string}>
     */
    private function _flash_alerts()
    {
        $alerts = [];
        foreach (['danger', 'warning', 'success', 'info'] as $type) {
            $msg = $this->session->flashdata('message-' . $type);
            if ($msg === null || $msg === '' || $msg === false) {
                continue;
            }
            if (is_array($msg)) {
                $msg = implode("\n", array_map('strval', $msg));
            }
            $alerts[] = [
                'type'    => $type,
                'message' => (string) $msg,
            ];
        }

        return $alerts;
    }
}

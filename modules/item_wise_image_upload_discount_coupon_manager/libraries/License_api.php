<?php

defined('BASEPATH') or exit('No direct script access allowed');

if (!class_exists('Module_license_api', false)) {
    /**
     * Remote license verification API client (shared across Perfex modules).
     */
    class Module_license_api
    {
        /**
         * @return array{success:bool,message:string,data?:array<string,mixed>}
         */
        public function verify($purchase_code, $item_id, $verify_url, $module = '')
        {
            $purchase_code = trim((string) $purchase_code);
            $item_id       = (int) $item_id;
            $verify_url    = trim((string) $verify_url);
            $module        = trim((string) $module);

            if ($purchase_code === '') {
                return [
                    'success' => false,
                    'message' => module_license_l('module_license_code_required', $module),
                ];
            }

            if ($item_id <= 0 || $verify_url === '') {
                return [
                    'success' => false,
                    'message' => module_license_l('module_license_server_not_configured', $module),
                ];
            }

            $http = $this->httpPostForm($verify_url, [
                'item_id'       => (string) $item_id,
                'purchase_code' => $purchase_code,
            ]);

            if ($http['errno']) {
                $msg = module_license_l('module_license_network_error', $module);
                if ($http['error'] !== '') {
                    $msg .= ' (' . $http['error'] . ')';
                }

                return ['success' => false, 'message' => $msg];
            }

            $data = json_decode((string) $http['body'], true);
            if (!is_array($data)) {
                $msg = module_license_l('module_license_verify_failed', $module);
                if ($http['status'] > 0) {
                    $msg .= ' (HTTP ' . $http['status'] . ')';
                }

                return ['success' => false, 'message' => $msg];
            }

            $valid = isset($data['valid']) && ($data['valid'] === true || $data['valid'] === 1 || $data['valid'] === '1');

            if (!$valid) {
                $reason = '';
                if (!empty($data['reason']) && is_string($data['reason'])) {
                    $reason = trim($data['reason']);
                }
                $msg = $reason !== ''
                    ? $reason
                    : module_license_l('module_license_invalid_code', $module);

                return ['success' => false, 'message' => $msg];
            }

            if ($http['status'] < 200 || $http['status'] >= 300) {
                $reason = !empty($data['reason']) && is_string($data['reason']) ? trim($data['reason']) : '';

                return [
                    'success' => false,
                    'message' => $reason !== '' ? $reason : module_license_l('module_license_verify_failed', $module),
                ];
            }

            return [
                'success' => true,
                'message' => module_license_l('module_license_activated', $module),
                'data'    => [
                    'item_name'       => isset($data['item_name']) ? (string) $data['item_name'] : '',
                    'buyer'           => isset($data['buyer']) ? (string) $data['buyer'] : '',
                    'purchase_date'   => isset($data['purchase_date']) ? (string) $data['purchase_date'] : '',
                    'supported_until' => isset($data['supported_until']) ? (string) $data['supported_until'] : '',
                ],
            ];
        }

        /**
         * @param array<string,string> $fields
         * @return array{body:string,status:int,errno:int,error:string}
         */
        private function httpPostForm($url, array $fields)
        {
            $result = ['body' => '', 'status' => 0, 'errno' => 0, 'error' => ''];

            if (!function_exists('curl_init')) {
                $result['error'] = 'cURL is not enabled in PHP.';

                return $result;
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($fields),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                    'User-Agent: PerfexModuleLicense/1.0',
                ],
            ]);

            $result['body']   = (string) curl_exec($ch);
            $result['errno']  = curl_errno($ch);
            $result['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($result['errno']) {
                $result['error'] = curl_error($ch);
            }
            curl_close($ch);

            return $result;
        }
    }
}

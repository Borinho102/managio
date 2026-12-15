<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Impersonation extends AdminController
{
    public function get_users_by_type()
    {
        if (!$this->input->is_ajax_request()) {
            show_404();
        }

        $type = $this->input->post('type');

        if ($type == 'staff')
        {
            $this->db->select('staffid as id, CONCAT(firstname, " ", lastname) as name');
            $this->db->from(db_prefix() . 'staff');
            $this->db->where('active', 1);
            $this->db->where('staffid !=', get_staff_user_id()); // Exclude currently logged-in staff
            $this->db->where('admin  !=', 1); // Exclude admins
        }
        elseif ($type == 'customer')
        {
            $this->db->select('c.userid, c.company, ct.firstname, ct.lastname,ct.id');
            $this->db->from(db_prefix() . 'clients as c');
            $this->db->join(db_prefix() . 'contacts as ct', 'ct.userid = c.userid', 'left');
            $this->db->where('c.active', 1);
            $this->db->where('ct.active', 1); // Optional: only show clients with active contacts
            $this->db->where('c.userid !=', get_client_user_id()); // Optional: exclude current client if needed
        }
        else
        {
            echo json_encode([]);
            return;
        }

        $query = $this->db->get();
        echo json_encode($query->result());
    }

    public function impersonate()
    {
        if (!$this->input->is_ajax_request()) {
            echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_access_error')]);
            return;
        }

        $type = $this->input->post('impersonate_type');
        $userId = $this->input->post('impersonate_user');

        if (!$type || !$userId) {
            echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_request_error')]);
            return;
        }

        if (!$userId) {
            echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_user_error')]);
            return;
        }

        if ($type === 'staff')
        {
            $this->load->model('staff_model');

            $staff = $this->staff_model->get($userId);

            if ($staff->admin == 1) {
                echo json_encode(['status' => false, 'message' => _l('impersonation_admin_error')]);
                return;
            }

            if (!$staff || $staff->active != 1) {
                echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_staff_not_found_error')]);
                return;
            }

            // Store original session for revert
            $this->session->set_userdata('original_user', [
                'id' => get_staff_user_id(),
                'type' => 'staff',
            ]);

            // Clear previous session
            $this->session->unset_userdata('staff_user_id');
            $this->session->unset_userdata('staff_logged_in');

            // Set impersonated session
            $this->session->set_userdata([
                'staff_user_id' => $staff->staffid,
                'staff_logged_in' => true,
                'firstname' => $staff->firstname,
                'lastname' => $staff->lastname,
                'email' => $staff->email,
            ]);

            $this->log_impersonation_start($userId, 'staff');

            echo json_encode(['status' => true, 'redirect' => admin_url()]);
        }
        else
        {
            $this->load->model('clients_model');

            // Get client
            /*$client = $this->clients_model->get($userId);

            if (!$client || $client->active != 1) {
                echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_customer_not_found_error')]);
                return;
            }*/

            // Get primary contact
            $primaryContact = $this->db->where('id', $userId)
                ->get(db_prefix() . 'contacts')
                ->row();

            if (!$primaryContact) {
                echo json_encode(['status' => false, 'message' => _l('impersonation_invalid_customer_contact_not_found_error')]);
                return;
            }

            // Store original session
            $this->session->set_userdata('original_user', [
                'id' => get_staff_user_id(),
                'type' => 'staff',
            ]);

            // Clear staff session
            $this->session->unset_userdata('staff_user_id');
            $this->session->unset_userdata('staff_logged_in');

            // Set impersonated client session
            $this->session->set_userdata([
                'client_user_id'      => $userId,
                'client_logged_in'    => true,
                'logged_in_as_client' => true,
                'contact_user_id'     => $primaryContact->id, // very important
                'firstname'           => $primaryContact->firstname,
                'email'               => $primaryContact->email,
            ]);

            $this->log_impersonation_start($userId, 'customer');

            echo json_encode(['status' => true, 'redirect' => site_url('clients')]);
        }
    }

    public function stop_impersonation()
    {
        $impersonator = $this->session->userdata('original_user');

        if (!$impersonator || $impersonator['type'] !== 'staff') {
            show_error(_l('impersonation_invalid_session_error'));
        }

        $this->load->model('staff_model');
        $original_staff = $this->staff_model->get($impersonator['id']);

        if (!$original_staff || !$original_staff->active) {
            show_error(_l('impersonation_original_user_not_found_error'));
        }

        // Clear client impersonation session if set
        $this->session->unset_userdata('staff_user_id');
        $this->session->unset_userdata('staff_logged_in');

        // Clear impersonation meta
        $this->session->unset_userdata('original_user');

        // Restore original staff session
        $this->session->set_userdata([
            'staff_user_id'   => $original_staff->staffid,
            'staff_logged_in' => true,
            'firstname'       => $original_staff->firstname,
            'lastname'        => $original_staff->lastname,
            'email'           => $original_staff->email,
        ]);

        $this->log_impersonation_end();

        // Redirect back to admin
        redirect(admin_url());
    }

    function log_impersonation_start($impersonatedId, $impersonatedType)
    {
        $impersonator    = $this->session->userdata('original_user');

        $this->db->insert(db_prefix() . 'impersonation_log', [
            'impersonator_id'   => $impersonator['id'],
            'impersonator_type' => 'staff',
            'impersonated_id'   => $impersonatedId,
            'impersonated_type' => $impersonatedType,
            'ip_address'        => $this->input->ip_address(),
            'start_time'        => date('Y-m-d H:i:s'),
            'user_agent'        => $_SERVER['HTTP_USER_AGENT'],
        ]);

        $this->session->set_userdata('impersonation_log_id', $this->db->insert_id());
    }

    function log_impersonation_end()
    {
        $logId = $this->session->userdata('impersonation_log_id');

        if ($logId) {
            $this->db->where('id', $logId);
            $this->db->update(db_prefix() . 'impersonation_log', [
                'end_time' => date('Y-m-d H:i:s'),
            ]);
            $this->session->unset_userdata('impersonation_log_id');
        }
    }

    public function log()
    {
        if (!staff_can('view_log', IMPERSONATION_MODULE_NAME)) {
            access_denied();
        }

        $input_data = $this->input->get();
        $data['title']   = _l('impersonation_log');
        $data['table_data']   = $this->table($input_data);
        $data['input_data'] = $input_data;

        $this->load->view('impersonation/log', $data);
    }

    public function table($inputArgs)
    {
        $this->load->model('staff_model');
        $this->load->model('clients_model');

        $this->db->from(db_prefix() . 'impersonation_log');

        // Filter by user type
        if (isset($inputArgs['user_type']) && $inputArgs['user_type'] !== 'all') {
            $this->db->where('impersonated_type', $inputArgs['user_type']);
        }

        // Filter by user
        if (isset($inputArgs['user']) && $inputArgs['user'] !== 'all') {
            $this->db->where('impersonated_id', $inputArgs['user']);
        }

        // Filter by date range
        $start = !empty($inputArgs['start_date']) ? $inputArgs['start_date'] : null;
        $end   = !empty($inputArgs['end_date']) ? $inputArgs['end_date'] : null;

        // Auto swap if start > end
        if ($start && $end && $start > $end) {
            $tmp   = $start;
            $start = $end;
            $end   = $tmp;
        }

        // Apply filters
        if ($start) {
            $this->db->where('start_time >=', $start . ' 00:00:00');
        }
        if ($end) {
            $this->db->where('start_time <=', $end . ' 23:59:59');
        }

        $this->db->order_by('id', 'ASC');
        $records = $this->db->get()->result();

        $data = [];

        foreach ($records as $i => $row)
        {
            // 1) Impersonator Name
            $impersonator = $this->staff_model->get($row->impersonator_id);
            $impersonatorName = $impersonator
                ? $impersonator->firstname . ' ' . $impersonator->lastname
                : '—';

            // 2) Impersonated Username
            if (strtolower($row->impersonated_type) === 'customer') {
                $contact = $this->clients_model->get_contact($row->impersonated_id);
                $client  = $contact ? $this->clients_model->get($contact->userid) : null;

                if ($contact && $client) {
                    $impersonatedName = $contact->firstname . ' ' . $contact->lastname . '<br> (' . $client->company . ')';
                } else {
                    $impersonatedName = '—';
                }
            } else {
                $staff = $this->staff_model->get($row->impersonated_id);
                $impersonatedName = $staff ? $staff->firstname . ' ' . $staff->lastname : '—';
            }

            // 3) Type label
            $typeLabel = ucfirst(strtolower($row->impersonated_type));

            // 4) Start Time
            $startTime = date('d F Y h:ia', strtotime($row->start_time));
            $startTime = strtoupper(preg_replace('/(\d)(am|pm)/i', '$1 $2', $startTime));

            // 5) End Time (or In Progress)
            if (!empty($row->end_time)) {
                $endTime = date('d F Y h:ia', strtotime($row->end_time));
                $endTime = strtoupper(preg_replace('/(\d)(am|pm)/i', '$1 $2', $endTime));
            } else {
                $endTime = 'NA';
            }

            // 6) IP Address
            $ip = $row->ip_address ?? '—';

            if(!empty($row->user_agent))
            {
                $device_info = self::getDeviceDetails($row->user_agent);
                $device = $device_info['os'] . ' ('.$device_info['browser'].')';
            }
            else
            {
                $device = '—';
            }

            if ($endTime != 'NA') {
                $start = new DateTime($row->start_time);
                $end   = new DateTime($row->end_time);

                $interval = $start->diff($end);
                $duration = $interval->format('%H:%I:%S'); // HH:MM:SS
            }else{
                $duration = 'NA';
            }

            $activity_log = $this->db->where('impersonation_id', $row->id)
                ->get(db_prefix() . 'impersonation_activity_log')
                ->result();

            $actionBtn = '';

            if(count($activity_log) > 0){
                $actionBtn .= '<a href="'.admin_url('impersonation/details').'/'.$row->id.'" class="btn btn-default btn-sm mr-2" title="'._l('impersonation_view_activity').'"><i class="fa fa-eye"></i></a>';
            }

            $data[] = [
                'sr_no'                 =>      $i + 1,
                'impersonator'          =>      $impersonatorName,
                'impersonated'          =>      $impersonatedName,
                'user_type'             =>      $typeLabel,
                'ip'                    =>      $ip,
                'device'                =>      $device,
                'start_time'            =>      $startTime,
                'end_time'              =>      $endTime,
                'duration'              =>      $duration,
                'action'                =>      $actionBtn,
            ];
        }

       return $data;
    }

    public static function getDeviceDetails($userAgent)
    {
        $deviceInfo = [
            'type' => 'Desktop',
            'name' => 'Unknown Device',
            'os' => 'Unknown OS',
            'browser' => 'Unknown Browser'
        ];

        // Detect OS
        if (preg_match('/Windows NT/i', $userAgent)) {
            $deviceInfo['os'] = 'Windows';
        } elseif (preg_match('/Macintosh|Mac OS X/i', $userAgent)) {
            $deviceInfo['os'] = 'macOS';
        } elseif (preg_match('/iPhone|iPad|iPod/i', $userAgent)) {
            $deviceInfo['os'] = 'iOS';
            $deviceInfo['type'] = 'Mobile';
            $deviceInfo['name'] = 'Apple Device';
        } elseif (preg_match('/Android/i', $userAgent)) {
            $deviceInfo['os'] = 'Android';
            $deviceInfo['type'] = 'Mobile';
            if (preg_match('/SM-[A-Za-z0-9]+/i', $userAgent, $matches)) {
                $deviceInfo['name'] = 'Samsung ' . $matches[0];
            } else {
                $deviceInfo['name'] = 'Android Device';
            }
        } elseif (preg_match('/Linux/i', $userAgent)) {
            $deviceInfo['os'] = 'Linux';
        }

        // Detect browser
        if (preg_match('/Chrome/i', $userAgent) && !preg_match('/Edge|Edg/i', $userAgent)) {
            $deviceInfo['browser'] = 'Chrome';
        } elseif (preg_match('/Safari/i', $userAgent) && !preg_match('/Chrome/i', $userAgent)) {
            $deviceInfo['browser'] = 'Safari';
        } elseif (preg_match('/Firefox/i', $userAgent)) {
            $deviceInfo['browser'] = 'Firefox';
        } elseif (preg_match('/Edge|Edg/i', $userAgent)) {
            $deviceInfo['browser'] = 'Edge';
        } elseif (preg_match('/MSIE|Trident/i', $userAgent)) {
            $deviceInfo['browser'] = 'Internet Explorer';
        }

        return $deviceInfo;
    }

    public function details($id)
    {
        if (!staff_can('view_log', IMPERSONATION_MODULE_NAME)) {
            access_denied();
        }

        $this->db->from(db_prefix() . 'impersonation_log');
        $this->db->where('id', $id);
        $this->db->order_by('id', 'ASC');
        $row = $this->db->get()->row();

        $impersonator = $this->staff_model->get($row->impersonator_id);
        $impersonatorName = $impersonator
            ? $impersonator->firstname . ' ' . $impersonator->lastname
            : '—';

        if (strtolower($row->impersonated_type) === 'customer')
        {
            $contact = $this->clients_model->get_contact($row->impersonated_id);
            $client  = $contact ? $this->clients_model->get($contact->userid) : null;

            if ($contact && $client)
            {
                $impersonatedName = $contact->firstname . ' ' . $contact->lastname . '<br> (' . $client->company . ')';
            }
            else
            {
                $impersonatedName = '—';
            }
        }
        else
        {
            $staff = $this->staff_model->get($row->impersonated_id);
            $impersonatedName = $staff ? $staff->firstname . ' ' . $staff->lastname : '—';
        }

        $startTime = date('d F Y h:ia', strtotime($row->start_time));
        $startTime = strtoupper(preg_replace('/(\d)(am|pm)/i', '$1 $2', $startTime));

        if (!empty($row->end_time))
        {
            $endTime = date('d F Y h:ia', strtotime($row->end_time));
            $endTime = strtoupper(preg_replace('/(\d)(am|pm)/i', '$1 $2', $endTime));
        }
        else
        {
            $endTime = 'NA';
        }

        $data['title']   = _l('impersonation_log');
        $data['table_data']   = $this->activity_log_table($id);
        $data['title_details'] = $impersonatorName .' - '.$impersonatedName.' | '.$startTime.' - '.$endTime.'';

        $this->load->view('impersonation/activity_log', $data);
    }

    public function activity_log_table($id)
    {
        $this->db->from(db_prefix() . 'impersonation_activity_log');

        $this->db->where('impersonation_id', $id);
        $this->db->order_by('id', 'ASC');
        $records = $this->db->get()->result();

        $data = [];

        foreach ($records as $i => $row)
        {
            // Created time
            $createdTime = date('d F Y h:ia', strtotime($row->created_at));
            $createdTime = strtoupper(preg_replace('/(\d)(am|pm)/i', '$1 $2', $createdTime));

            $log_details_html = '';
            if(!empty($row->hook) && !empty($row->details))
            {
                $log_details = $this->resolve_details($row->hook, $row->details);
                if(!empty($log_details))
                {
                    $log_details_html .= '<tr><th colspan="2" class="text-center">'._l('impersonation_additional_details').'</th></tr>';
                }
                foreach ($log_details as $log_details_key => $log_detail_value)
                {
                    $log_details_html .= '<tr>';
                    $log_details_html .= '<th>' . ucfirst(str_replace('_',' ',$log_details_key)) . '</th>';
                    $log_details_html .= '<td class="default-border-1">' . $log_detail_value . '</td>';
                    $log_details_html .= '</tr>';
                }
            }

            // reference details
            $reference_details_html = '';
            if(!empty($row->reference_id))
            {
                $reference_details_html .= '<tr><th colspan="2" class="text-center">'._l('impersonation_reference_details').'</th></tr>';
                $reference_details_html .= '<tr>';
                $reference_details_html .= '<th>' . _l('id') . '</th>';
                $reference_details_html .= '<td class="default-border-1">' . $row->reference_id . '</td>';
                $reference_details_html .= '</tr>';

                $reference_details = $this->identify_entity($row->hook, $row->reference_id);
                if(!empty($reference_details))
                {
                    $reference_details_html .= '<tr>';
                    $reference_details_html .= '<th>' . $reference_details['key'] . '</th>';
                    $reference_details_html .= '<td class="default-border-1">' . $reference_details['value'] . '</td>';
                    $reference_details_html .= '</tr>';
                }
            }

            $actionBtn = '<button class="btn btn-default btn-sm mr-2" data-toggle="modal" data-target="#impersonation_details_modal'.$row->id.'" title="' . _l('impersonation_details') . '"><i class="fa fa-eye"></i></button>';
            $actionBtn .= '<div class="modal fade" id="impersonation_details_modal'.$row->id.'" tabindex="-1" role="dialog" aria-labelledby="' . _l('impersonation_details') . '">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                <span aria-hidden="true">×</span>
                                            </button>
                                            <h4 class="modal-title">
                                                <span>'._l('impersonation_log_details').'</span>
                                            </h4>
                                        </div>
                                        <div class="modal-body">
                                            <table class="table table-bordered my-0">
                                              <tbody>
                                                <tr>
                                                  <th>'._l('impersonation_module').'</th>
                                                  <td class="default-border-1">'.ucfirst(str_replace('_',' ',$row->module)).'</td>
                                                </tr>
                                                <tr>
                                                  <th>'._l('impersonation_action').'</th>
                                                  <td class="default-border-1">'.ucfirst(str_replace('_',' ',$row->action)).'</td>
                                                </tr>
                                                <tr>
                                                  <th>'._l('impersonation_date').'</th>
                                                  <td class="default-border-1">'.$createdTime.'</td>
                                                </tr>
                                                '.$reference_details_html.'
                                                '.$log_details_html.'
                                              </tbody>
                                            </table>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-default" data-dismiss="modal">'._l('close').'</button>
                                        </div>
                                    </div>
                                </div>
                            </div>';

            $data[] = [
                'sr_no'         =>  $i + 1,
                'module'        =>  ucfirst(str_replace('_',' ',$row->module)),
                'action'        =>  ucfirst(str_replace('_',' ',$row->action)),
                'date'          =>  $createdTime,
                'details'       =>   $actionBtn,
            ];
        }

        return $data;
    }

    function resolve_details(string $hook, $data): array
    {
        $ci = &get_instance();
        $ci->load->database();

        // Normalize payload
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $data = $decoded;
            }
        }
        if (!is_array($data)) {
            $data = [];
        }

        // ---- small helpers ------------------------------------------------------
        $val = function(array $arr, array $keys, $default = null) {
            foreach ($keys as $k) {
                if (array_key_exists($k, $arr)) return $arr[$k];
            }
            return $default;
        };
        $fetch = function($table, $select, array $where) use ($ci) {
            $ci->db->select($select)->from(db_prefix().$table);
            foreach ($where as $k => $v) { $ci->db->where($k, $v); }
            return $ci->db->get()->row();
        };
        $taskStatusName = function($statusId) use ($ci) {
            if ($statusId === null) return null;
            $st = $ci->db->select('name')->from(db_prefix().'tasks_status')->where('id', (int)$statusId)->get()->row();
            return $st ? $st->name : null;
        };
        $invoiceNumber = function($invoiceId) {
            return function_exists('format_invoice_number') ? format_invoice_number((int)$invoiceId) : ('#'.$invoiceId);
        };
        $estimateNumber = function($estimateId) {
            return function_exists('format_estimate_number') ? format_estimate_number((int)$estimateId) : ('#'.$estimateId);
        };
        $proposalNumber = function($proposalId) {
            return '#'.$proposalId; // Perfex has format_proposal_number() in some versions; fallback to #ID
        };
        $creditNoteNumber = function($cnId) {
            return function_exists('format_credit_note_number') ? format_credit_note_number((int)$cnId) : ('#'.$cnId);
        };
        $companyName = function($clientId) {
            return function_exists('get_company_name') ? get_company_name((int)$clientId) : null;
        };
        $boolLabel = fn($b) => $b ? 'Yes' : 'No';
        $str = fn($v) => is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

        // ---- switch by hook -----------------------------------------------------
        switch ($hook) {

            /* ======================== AUTH / PASSWORD ========================= */
            case 'forgot_password_email_sent':
            case 'set_password_email_sent': {
                // Payloads vary: {staff_id} or {contact_id} or {email}
                $staffId   = $val($data, ['staff_id','user_id','uid']);
                $contactId = $val($data, ['contact_id','cid']);
                $email     = $val($data, ['email','user_email']);

                if ($staffId) {
                    $staff = $fetch('staff','staffid,firstname,lastname,email',['staffid'=>(int)$staffId]);
                    return [
                        'recipient_type' => 'staff',
                        'recipient_id'   => $staff ? (int)$staff->staffid : (int)$staffId,
                        'name'           => $staff ? trim($staff->firstname.' '.$staff->lastname) : null,
                        'email'          => $staff->email ?? $email,
                        'action'         => $hook === 'forgot_password_email_sent' ? 'Forgot password email' : 'Set password email',
                    ];
                }
                if ($contactId) {
                    $c = $fetch('contacts','id,firstname,lastname,email,userid',['id'=>(int)$contactId]);
                    return [
                        'recipient_type' => 'contact',
                        'recipient_id'   => $c ? (int)$c->id : (int)$contactId,
                        'name'           => $c ? trim($c->firstname.' '.$c->lastname) : null,
                        'email'          => $c->email ?? $email,
                        'client_id'      => $c->userid ?? null,
                        'client'         => isset($c->userid) ? $companyName($c->userid) : null,
                        'action'         => $hook === 'forgot_password_email_sent' ? 'Forgot password email' : 'Set password email',
                    ];
                }
                return [
                    'recipient_type' => $val($data,['type','user_type'],'unknown'),
                    'email'          => $email,
                    'raw'            => $data,
                ];
            }

            /* ======================== CLIENTS / CONTACTS ====================== */
            case 'client_status_changed': {
                $id     = (int)$val($data, ['id','client_id','customer_id']);
                $status = $val($data, ['status','active']);
                $c = $fetch('clients','userid,company,active',['userid'=>$id]);
                return [
                    'id'     => $id,
                    'name'   => $c->company ?? null,
                    'status' => $status !== null ? ($status ? 'Active' : 'Inactive') : (($c->active ?? null) ? 'Active' : 'Inactive'),
                ];
            }

            case 'contact_updated': {
                $id = (int)$val($data, ['contact_id','id']);
                $c  = $fetch('contacts','id,firstname,lastname,email,userid',['id'=>$id]);
                return [
                    'id'       => $id,
                    'name'     => $c ? trim($c->firstname.' '.$c->lastname) : null,
                    'email'    => $c->email ?? null,
                    'client_id'=> $c->userid ?? null,
                    'client'   => isset($c->userid) ? $companyName($c->userid) : null,
                ];
            }

            /* ======================== INVOICES / CREDITS ====================== */
            case 'invoice_copied': {
                $fromId = (int)$val($data, ['invoice_id','from_invoice_id','source_id','from_id']);
                $toId   = (int)$val($data, ['new_invoice_id','to_invoice_id','target_id','to_id']);
                $from   = $fromId ? $fetch('invoices','id,clientid',['id'=>$fromId]) : null;
                $to     = $toId   ? $fetch('invoices','id,clientid',['id'=>$toId])   : null;
                return [
                    'from_id'        => $fromId ?: null,
                    'from_number'    => $fromId ? $invoiceNumber($fromId) : null,
                    'from_client'    => $from && $from->clientid ? $companyName($from->clientid) : null,
                    'to_id'          => $toId ?: null,
                    'to_number'      => $toId ? $invoiceNumber($toId) : null,
                    'to_client'      => $to && $to->clientid ? $companyName($to->clientid) : null,
                ];
            }

            case 'invoice_status_changed': {
                $invoiceId = (int)$val($data, ['invoice_id','id']);
                $status    = $val($data, ['status','to']);
                $inv = $fetch('invoices','id,clientid,status',['id'=>$invoiceId]);
                $label = null;
                if (function_exists('format_invoice_status') && $status !== null) {
                    $label = trim(strip_tags(format_invoice_status((int)$status)));
                }
                return [
                    'id'      => $invoiceId,
                    'number'  => $invoiceId ? $invoiceNumber($invoiceId) : null,
                    'client'  => $inv && $inv->clientid ? $companyName($inv->clientid) : null,
                    'status'  => $label ?: $status,
                ];
            }

            case 'created_credit_note_from_invoice': {
                $cnId  = (int)$val($data, ['credit_note_id','id']);
                $invId = (int)$val($data, ['invoice_id']);
                $cn  = $fetch('creditnotes','id,clientid',['id'=>$cnId]);
                $inv = $fetch('invoices','id,clientid',['id'=>$invId]);
                return [
                    'credit_note_id'   => $cnId ?: null,
                    'credit_note_no'   => $cnId ? $creditNoteNumber($cnId) : null,
                    'invoice_id'       => $invId ?: null,
                    'invoice_no'       => $invId ? $invoiceNumber($invId) : null,
                    'client'           => ($cn && $cn->clientid) ? $companyName($cn->clientid) : (($inv && $inv->clientid) ? $companyName($inv->clientid) : null),
                ];
            }

            case 'credit_note_refund_created':
            case 'credit_note_refund_updated': {
                $cnId = (int)$val($data, ['credit_note_id','id']);
                $rfId = (int)$val($data, ['refund_id','rid']);
                $cn   = $fetch('creditnotes','id,clientid',['id'=>$cnId]);
                $rf   = $rfId ? $fetch('creditnote_refunds','id,amount,date',['id'=>$rfId]) : null; // table name on most installs
                return [
                    'credit_note_id' => $cnId ?: null,
                    'credit_note_no' => $cnId ? $creditNoteNumber($cnId) : null,
                    'client'         => $cn && $cn->clientid ? $companyName($cn->clientid) : null,
                    'refund_id'      => $rfId ?: null,
                    'refund_amount'  => $rf->amount ?? null,
                    'refund_date'    => $rf->date ?? null,
                ];
            }

            case 'credits_applied': {
                // Common payload: {invoice_id, credit_note_id, amount}
                $invId = (int)$val($data, ['invoice_id','id']);
                $cnId  = (int)$val($data, ['credit_note_id','credit_id']);
                $amount= $val($data, ['amount','total']);
                $inv   = $fetch('invoices','id,clientid',['id'=>$invId]);
                return [
                    'invoice_id'  => $invId ?: null,
                    'invoice_no'  => $invId ? $invoiceNumber($invId) : null,
                    'credit_note' => $cnId ? $creditNoteNumber($cnId) : null,
                    'client'      => $inv && $inv->clientid ? $companyName($inv->clientid) : null,
                    'amount'      => $amount,
                ];
            }

            /* ======================== ESTIMATES / PROPOSALS =================== */
            case 'estimate_converted_to_invoice': {
                $estId = (int)$val($data, ['estimate_id','id']);
                $invId = (int)$val($data, ['invoice_id']);
                $est   = $fetch('estimates','id,clientid',['id'=>$estId]);
                $inv   = $fetch('invoices','id,clientid',['id'=>$invId]);
                return [
                    'estimate_id' => $estId ?: null,
                    'estimate_no' => $estId ? $estimateNumber($estId) : null,
                    'invoice_id'  => $invId ?: null,
                    'invoice_no'  => $invId ? $invoiceNumber($invId) : null,
                    'client'      => ($inv && $inv->clientid) ? $companyName($inv->clientid) : (($est && $est->clientid) ? $companyName($est->clientid) : null),
                ];
            }

            case 'proposal_converted_to_estimate': {
                $propId = (int)$val($data, ['proposal_id','id']);
                $estId  = (int)$val($data, ['estimate_id']);
                $est    = $fetch('estimates','id,clientid',['id'=>$estId]);
                return [
                    'proposal_id' => $propId ?: null,
                    'estimate_id' => $estId ?: null,
                    'estimate_no' => $estId ? $estimateNumber($estId) : null,
                    'client'      => $est && $est->clientid ? $companyName($est->clientid) : null,
                ];
            }

            case 'proposal_converted_to_invoice': {
                $propId = (int)$val($data, ['proposal_id','id']);
                $invId  = (int)$val($data, ['invoice_id']);
                $inv    = $fetch('invoices','id,clientid',['id'=>$invId]);
                return [
                    'proposal_id' => $propId ?: null,
                    'invoice_id'  => $invId ?: null,
                    'invoice_no'  => $invId ? $invoiceNumber($invId) : null,
                    'client'      => $inv && $inv->clientid ? $companyName($inv->clientid) : null,
                ];
            }

            /* ======================== TASKS =================================== */
            case 'task_status_changed': {
                $taskId = (int)$val($data, ['task_id','id']);
                $status = $val($data, ['status','to']);
                $task   = $fetch('tasks','id,name,status,rel_type,rel_id',['id'=>$taskId]);
                return [
                    'id'         => $taskId,
                    'name'       => $task->name ?? null,
                    'status'     => $status !== null ? ($taskStatusName($status) ?: $status) : ($task ? $taskStatusName($task->status) : null),
                    'related_to' => $task->rel_type ?? null,
                    'related_id' => $task->rel_id ?? null,
                ];
            }

            case 'task_comment_added':
            case 'task_comment_deleted': {
                $taskId   = (int)$val($data, ['task_id','id']);
                $commentId= (int)$val($data, ['comment_id','cid']);
                $task = $fetch('tasks','id,name',['id'=>$taskId]);
                $comment = $commentId ? $fetch('task_comments','id,content,dateadded,staffid,contact_id',['id'=>$commentId]) : null;
                return [
                    'task_id'    => $taskId ?: null,
                    'task_name'  => $task->name ?? null,
                    'comment_id' => $commentId ?: null,
                    'comment'    => $comment->content ?? ($val($data,['content']) ?: null),
                ];
            }

            case 'task_checklist_item_created':
            case 'task_checklist_item_finished': {
                $taskId = (int)$val($data, ['task_id','id']);
                $itemId = (int)$val($data, ['item_id','listid','checklist_id']);
                $task   = $fetch('tasks','id,name',['id'=>$taskId]);
                $item   = $itemId ? $fetch('task_checklist_items','id,description,finished,dateadded',['id'=>$itemId]) : null;
                return [
                    'task_id'     => $taskId ?: null,
                    'task_name'   => $task->name ?? null,
                    'item_id'     => $itemId ?: null,
                    'item_text'   => $item->description ?? null,
                    'finished'    => isset($item->finished) ? $boolLabel((int)$item->finished === 1) : null,
                ];
            }

            case 'task_timer_started':
            case 'task_timer_deleted': {
                $taskId  = (int)$val($data, ['task_id','id']);
                $timerId = (int)$val($data, ['timer_id','tid']);
                $task    = $fetch('tasks','id,name',['id'=>$taskId]);
                $timer   = $timerId ? $fetch('taskstimers','id,task_id,staff_id,start_time,end_time',['id'=>$timerId]) : null;
                return [
                    'task_id'    => $taskId ?: null,
                    'task_name'  => $task->name ?? null,
                    'timer_id'   => $timerId ?: null,
                    'started_at' => $timer->start_time ?? null,
                    'ended_at'   => $timer->end_time ?? null,
                    'staff_id'   => $timer->staff_id ?? null,
                ];
            }

            /* ======================== TICKETS ================================= */
            case 'before_delete_ticket_reply': {
                $ticketId = (int)$val($data, ['ticket_id','id']);
                $replyId  = (int)$val($data, ['reply_id','rid']);
                $reply    = $replyId ? $fetch('ticket_replies','id,message,date,staffid,contact_id',['id'=>$replyId]) : null;
                return [
                    'ticket_id' => $ticketId ?: null,
                    'reply_id'  => $replyId ?: null,
                    'message'   => $reply->message ?? null,
                ];
            }

            /* ======================== LEADS =================================== */
            case 'lead_converted_to_customer': {
                $leadId   = (int)$val($data, ['lead_id','id']);
                $clientId = (int)$val($data, ['client_id','customer_id']);
                $lead   = $fetch('leads','id,name',['id'=>$leadId]);
                $client = $clientId ? $fetch('clients','userid,company',['userid'=>$clientId]) : null;
                return [
                    'lead_id'    => $leadId ?: null,
                    'lead_name'  => $lead->name ?? null,
                    'client_id'  => $clientId ?: null,
                    'client'     => $client->company ?? $companyName($clientId),
                ];
            }

            /* ======================== NOTES =================================== */
            case 'note_created':
            case 'note_updated': {
                $noteId = (int)$val($data, ['note_id','id']);
                $note   = $fetch('notes','id,description,rel_type,rel_id,dateadded,addedfrom',['id'=>$noteId]);
                return [
                    'note_id'   => $noteId ?: null,
                    'rel_type'  => $note->rel_type ?? null,
                    'rel_id'    => $note->rel_id ?? null,
                    'content'   => $note->description ?? null,
                ];
            }

            /* ======================== PDF SIGNATURE =========================== */
            case 'before_customer_pdf_signature':
            case 'after_customer_pdf_signature': {
                // Payloads vary widely; try to detect common relation keys
                $relType = $val($data, ['rel_type','type']);
                $relId   = (int)$val($data, ['id',$relType.'_id']);
                $out = [
                    'rel_type' => $relType,
                    'rel_id'   => $relId ?: null,
                ];
                if ($relType === 'invoice' && $relId) {
                    $out['number'] = $invoiceNumber($relId);
                    $inv = $fetch('invoices','id,clientid',['id'=>$relId]);
                    $out['client'] = $inv && $inv->clientid ? $companyName($inv->clientid) : null;
                } elseif ($relType === 'estimate' && $relId) {
                    $out['number'] = $estimateNumber($relId);
                    $est = $fetch('estimates','id,clientid',['id'=>$relId]);
                    $out['client'] = $est && $est->clientid ? $companyName($est->clientid) : null;
                } elseif ($relType === 'proposal' && $relId) {
                    $out['number'] = $proposalNumber($relId);
                } elseif ($relType === 'contract' && $relId) {
                    $c = $fetch('contracts','id,subject,client',['id'=>$relId]);
                    $out['subject'] = $c->subject ?? null;
                    $out['client']  = isset($c->client) ? $companyName($c->client) : null;
                }
                return $out;
            }

            /* ======================== MODULES / SYSTEM ======================== */
            case 'module_installed':
            case 'module_activated':
            case 'module_deactivated':
            case 'module_uninstalled': {
                $headers = $data['headers'] ?? [];
                return [
                    'system_name' => $data['system_name'] ?? null,
                    'module_name' => $headers['module_name'] ?? null,
                    'version'     => $headers['version'] ?? null,
                    'author'      => $headers['author'] ?? null,
                    'activated'   => isset($data['activated']) ? $boolLabel((int)$data['activated'] === 1) : null,
                ];
            }

            case 'before_perform_update':
            case 'before_update_database':
            case 'database_updated': {
                return [
                    'target_version' => $val($data, ['to','version','target','build']),
                    'extra'          => !empty($data) ? $str($data) : null,
                ];
            }

            /* ======================== DEFAULT / FALLBACK ====================== */
            default:
                // Return a compacted view of whatever we got
                $flat = [];
                foreach ($data as $k => $v) {
                    $flat[$k] = is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                }
                return $flat;
        }
    }

    function identify_entity(string $hook, int $reference_id): array
    {
        $CI =& get_instance();
        $CI->load->database();

        // DB helper: returns row or null
        $dbget = function (string $table, array $where, string $select = '*') use ($CI) {
            return $CI->db->select($select)->from(db_prefix() . $table)->where($where)->get()->row();
        };

        $note_snippet = function ($text) {
            if (empty($text)) return null;
            $plain = trim(strip_tags($text));
            if ($plain === '') return null;
            if (mb_strlen($plain) > 120) return mb_substr($plain, 0, 117) . '…';
            return $plain;
        };

        $primary_contact_name = function ($clientId) use ($CI, $dbget) {
            if (empty($clientId)) return null;
            $tbl = db_prefix() . 'contacts';
            if ($CI->db->table_exists($tbl)) {
                $r = $CI->db->select('firstname,lastname')
                    ->from($tbl)->where('userid', (int)$clientId)
                    ->order_by('is_primary', 'DESC')->limit(1)->get()->row();
                if ($r) {
                    $name = trim(($r->firstname ?? '') . ' ' . ($r->lastname ?? ''));
                    return $name !== '' ? $name : null;
                }
            }
            return null;
        };

        // Label builders (now always return ['key'=>..., 'value'=>...])
        $labelClient = function ($id) use ($dbget, $primary_contact_name) {
            $r = $dbget('clients', ['userid' => (int)$id], 'company');
            $company = $r->company ?? null;
            $contactName = $primary_contact_name($id);
            if ($contactName && $company) return ['key'=>'Client','value'=>$contactName.' ('.$company.')'];
            if ($contactName) return ['key'=>'Client','value'=>$contactName];
            if ($company) return ['key'=>'Client','value'=>$company];
            return ['key'=>'Client','value'=>''];
        };

        $labelContact = function ($id) use ($dbget) {
            $r = $dbget('contacts', ['id' => (int)$id], 'firstname,lastname');
            if ($r) {
                $name = trim(($r->firstname ?? '') . ' ' . ($r->lastname ?? ''));
                if ($name) return ['key'=>'Contact','value'=>$name];
            }
            return ['key'=>'Contact','value'=>''];
        };

        $labelStaff = function ($id) use ($dbget) {
            $r = $dbget('staff', ['staffid' => (int)$id], 'firstname,lastname');
            if ($r) {
                $name = trim(($r->firstname ?? '') . ' ' . ($r->lastname ?? ''));
                if ($name) return ['key'=>'Name','value'=>$name];
            }
            return ['key'=>'Name','value'=>''];
        };

        $labelInvoice = function ($id) use ($dbget) {
            $r = $dbget('invoices', ['id' => (int)$id], 'id');
            if (!$r) return ['key'=>'Invoice ID','value'=>''];
            $val = function_exists('format_invoice_number') ? trim(strip_tags(format_invoice_number((int)$id))) : (string)$id;
            return ['key'=>'Invoice ID','value'=>$val];
        };

        $labelEstimate = function ($id) use ($dbget) {
            $r = $dbget('estimates', ['id' => (int)$id], 'id');
            if (!$r) return ['key'=>'Estimate ID','value'=>''];
            $val = function_exists('format_estimate_number') ? trim(strip_tags(format_estimate_number((int)$id))) : (string)$id;
            return ['key'=>'Estimate ID','value'=>$val];
        };

        $labelProposal = function ($id) use ($dbget) {
            $r = $dbget('proposals', ['id' => (int)$id], 'subject');
            $val = $r && !empty($r->subject) ? trim($r->subject) :
                (function_exists('format_proposal_number') ? trim(strip_tags(format_proposal_number((int)$id))) : '');
            return ['key'=>'Subject','value'=>$val];
        };

        $labelCredit = function ($id) use ($dbget) {
            $r = $dbget('creditnotes', ['id' => (int)$id], 'id');
            if (!$r) return ['key'=>'Credit Note ID','value'=>''];
            $val = function_exists('format_credit_note_number') ? trim(strip_tags(format_credit_note_number((int)$id))) : (string)$id;
            return ['key'=>'Credit Note ID','value'=>$val];
        };

        $labelPayment = function ($id) use ($dbget, $labelInvoice) {
            $p = $dbget('invoicepaymentrecords', ['id' => (int)$id], 'invoiceid,amount,transactionid');
            if (!$p) return ['key'=>'Payment','value'=>''];
            if (!empty($p->invoiceid)) {
                $invLabel = $labelInvoice($p->invoiceid);
                if ($invLabel['value'] !== '') return ['key'=>'Payment','value'=>$invLabel['value']];
            }
            if (isset($p->amount) && $p->amount !== null) return ['key'=>'Payment','value'=>(string)$p->amount];
            if (!empty($p->transactionid)) return ['key'=>'Payment','value'=>(string)$p->transactionid];
            return ['key'=>'Payment','value'=>''];
        };

        $labelContract = function ($id) use ($dbget) {
            $r = $dbget('contracts', ['id' => (int)$id], 'subject');
            $val = $r && !empty($r->subject) ? trim($r->subject) : '';
            return ['key'=>'Subject','value'=>$val];
        };

        $labelTask = function ($id) use ($dbget) {
            $r = $dbget('tasks', ['id' => (int)$id], 'name');
            return ['key'=>'Name','value'=>$r->name ?? ''];
        };

        $labelProject = function ($id) use ($dbget) {
            $r = $dbget('projects', ['id' => (int)$id], 'name');
            return ['key'=>'Name','value'=>$r->name ?? ''];
        };

        $labelTicket = function ($id) use ($dbget) {
            $r = $dbget('tickets', ['ticketid' => (int)$id], 'subject');
            return ['key'=>'Subject','value'=>$r->subject ?? ''];
        };

        $labelLead = function ($id) use ($dbget) {
            $r = $dbget('leads', ['id' => (int)$id], 'name,company');
            $val = $r ? ($r->name ?? $r->company ?? '') : '';
            return ['key'=>'Name','value'=>$val];
        };

        $labelNote = function ($id) use ($dbget, $note_snippet) {
            $r = $dbget('notes', ['id' => (int)$id], 'description');
            $val = ($r && !empty($r->description)) ? ($note_snippet($r->description) ?? '') : '';
            return ['key'=>'Note','value'=>$val];
        };

        $labelAnnouncement = function ($id) use ($dbget) {
            $r = $dbget('announcements', ['announcementid' => (int)$id], 'subject');
            return ['key'=>'Subject','value'=>$r->subject ?? ''];
        };

        $labelTemplate = function ($id) use ($CI) {
            $tbl = db_prefix().'emailtemplates';
            if ($CI->db->table_exists($tbl)) {
                $r = $CI->db->select('name,subject,slug')->from($tbl)->where('emailtemplateid', (int)$id)->get()->row();
                $val = $r ? ($r->name ?? $r->subject ?? $r->slug ?? '') : '';
                return ['key'=>'Template','value'=>$val];
            }
            return ['key'=>'Template','value'=>''];
        };

        $labelNewsfeed = function ($id) use ($CI, $dbget, $note_snippet) {
            $tbl = db_prefix().'newsfeed';
            if ($CI->db->table_exists($tbl)) {
                $r = $CI->db->select('title,content')->from($tbl)->where('id',(int)$id)->get()->row();
                if ($r) {
                    if (!empty($r->title)) return ['key'=>'Newsfeed','value'=>trim($r->title)];
                    if (!empty($r->content)) return ['key'=>'Newsfeed','value'=>$note_snippet($r->content) ?? ''];
                }
            }
            return ['key'=>'Newsfeed','value'=>''];
        };

        $labelExpense = function ($id) use ($dbget, $note_snippet) {
            $r = $dbget('expenses', ['id'=>(int)$id], 'name,description,amount');
            if ($r) {
                if (!empty($r->name)) return ['key'=>'Expense','value'=>trim($r->name)];
                if (!empty($r->description)) return ['key'=>'Expense','value'=>$note_snippet($r->description) ?? ''];
                if (isset($r->amount)) return ['key'=>'Expense','value'=>(string)$r->amount];
            }
            return ['key'=>'Expense','value'=>''];
        };

        // ------------- SWITCH (same as yours, only updated returns) -------------
        switch ($hook) {
            case 'after_client_register':
            case 'after_client_register_logged_in':
            case 'after_client_added':
            case 'after_client_updated':
            case 'before_client_deleted':
            case 'after_client_deleted':
            case 'customer_updated_company_info':
            case 'client_status_changed':
                return $labelClient($reference_id);

            case 'contact_created':
            case 'contact_updated':
            case 'before_delete_contact':
            case 'contact_deleted':
            case 'before_remove_contact_profile_image':
                return $labelContact($reference_id);

            case 'after_invoice_added':
            case 'after_invoice_updated':
            case 'before_invoice_deleted':
            case 'invoice_sent':
            case 'invoice_marked_as_cancelled':
            case 'invoice_copied':
            case 'invoice_status_changed':
            case 'invoice_html_viewed':
                return $labelInvoice($reference_id);

            case 'after_payment_added':
            case 'payment_record_added':
            case 'invoice_payment_record_created':
                return $labelPayment($reference_id);

            case 'credit_note_sent':
            case 'after_create_credit_note':
            case 'after_update_credit_note':
            case 'before_credit_note_deleted':
            case 'after_credit_note_deleted':
            case 'created_credit_note_from_invoice':
            case 'credit_note_refund_created':
            case 'credit_note_refund_updated':
            case 'credit_note_refund_deleted':
            case 'credits_applied':
                return $labelCredit($reference_id);

            case 'after_estimate_added':
            case 'after_estimate_updated':
            case 'before_estimate_deleted':
            case 'estimate_accepted':
            case 'estimate_declined':
            case 'estimate_converted_to_invoice':
            case 'estimate_html_viewed':
            case 'estimate_sent':
                return $labelEstimate($reference_id);

            case 'proposal_created':
            case 'after_proposal_updated':
            case 'proposal_sent':
            case 'proposal_accepted':
            case 'proposal_declined':
            case 'proposal_converted_to_estimate':
            case 'proposal_converted_to_invoice':
            case 'proposal_html_viewed':
                return $labelProposal($reference_id);

            case 'after_contract_added':
            case 'after_contract_updated':
            case 'before_contract_deleted':
            case 'contract_html_viewed':
                return $labelContract($reference_id);

            case 'after_add_task':
            case 'after_update_task':
            case 'task_status_changed':
            case 'task_deleted':
            case 'task_comment_added':
            case 'task_comment_deleted':
            case 'task_checklist_item_created':
            case 'task_checklist_item_finished':
            case 'task_timer_started':
            case 'task_timer_deleted':
            case 'task_assigned':
            case 'task_unassigned':
                return $labelTask($reference_id);

            case 'after_add_project':
            case 'after_update_project':
            case 'before_remove_project_file':
            case 'project_file_uploaded':
            case 'project_member_added':
            case 'project_member_removed':
            case 'project_status_changed':
                return $labelProject($reference_id);

            case 'ticket_created':
            case 'before_ticket_deleted':
            case 'before_delete_ticket_reply':
            case 'ticket_reply_added':
            case 'ticket_reply_deleted':
            case 'ticket_reply_updated':
            case 'ticket_status_changed':
                return $labelTicket($reference_id);

            case 'lead_created_from_email_integration':
            case 'lead_converted_to_customer':
            case 'lead_marked_as_lost':
            case 'lead_marked_as_junk':
            case 'before_lead_deleted':
            case 'lead_assigned':
                return $labelLead($reference_id);

            case 'before_upload_newsfeed_attachment':
                return $labelNewsfeed($reference_id);
            case 'before_upload_project_attachment':
                return $labelProject($reference_id);
            case 'before_upload_contract_attachment':
                return $labelContract($reference_id);
            case 'before_upload_lead_attachment':
                return $labelLead($reference_id);
            case 'before_upload_client_attachment':
                return $labelClient($reference_id);
            case 'before_upload_expense_attachment':
                return $labelExpense($reference_id);
            case 'before_upload_ticket_attachment':
                return $labelTicket($reference_id);
            case 'before_upload_staff_profile_image':
                return $labelStaff($reference_id);
            case 'before_upload_contact_profile_image':
                return $labelContact($reference_id);

            case 'note_created':
            case 'note_updated':
            case 'before_delete_note':
            case 'note_deleted':
                return $labelNote($reference_id);

            case 'announcement_created':
            case 'announcement_updated':
            case 'before_delete_announcement':
            case 'announcement_deleted':
                return $labelAnnouncement($reference_id);

            case 'new_template_added':
            case 'after_template_updated':
            case 'before_template_deleted':
            case 'after_template_deleted':
                return $labelTemplate($reference_id);

            case 'staff_member_created':
            case 'staff_member_updated':
            case 'staff_member_profile_updated':
            case 'before_remove_staff_profile_image':
            case 'staff_profile_access':
            case 'staff_member_edit_view_profile':
            case 'after_staff_status_change':
            case 'staff_assigned_to_ticket':
                return $labelStaff($reference_id);

            case 'expense_added':
            case 'expense_updated':
            case 'before_expense_deleted':
            case 'expense_deleted':
                return $labelExpense($reference_id);

            case 'before_customer_pdf_signature':
            case 'after_customer_pdf_signature':
                $tryInv = $dbget('invoices',['id'=>(int)$reference_id],'id');
                if ($tryInv) return $labelInvoice($reference_id);
                $tryEst = $dbget('estimates',['id'=>(int)$reference_id],'id');
                if ($tryEst) return $labelEstimate($reference_id);
                $tryProp = $dbget('proposals',['id'=>(int)$reference_id],'id');
                if ($tryProp) return $labelProposal($reference_id);
                $tryContract = $dbget('contracts',['id'=>(int)$reference_id],'id');
                if ($tryContract) return $labelContract($reference_id);
                return ['key'=>'Unknown','value'=>''];

            case 'newsfeed_post_added':
            case 'newsfeed_post_updated':
            case 'newsfeed_post_deleted':
                return $labelNewsfeed($reference_id);

            default:
                return ['key'=>'Unknown','value'=>''];
        }
    }

    public function clear_log()
    {
        if (!staff_can('can_clear_log', IMPERSONATION_MODULE_NAME)) {
            access_denied();
        }

        // Truncate the table
        $this->db->truncate(db_prefix() . 'impersonation_log');
        $this->db->truncate(db_prefix() . 'impersonation_activity_log');

        set_alert('success', _l('impersonation_log_cleared'));
        redirect(admin_url('impersonation/log'));
    }
}
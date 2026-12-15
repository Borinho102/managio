<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Clientimpersonation extends ClientsController
{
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
        $this->session->unset_userdata('client_user_id');
        $this->session->unset_userdata('client_logged_in');
        $this->session->unset_userdata('logged_in_as_client');
        $this->session->unset_userdata('contact_user_id');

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

        $logId = $this->session->userdata('impersonation_log_id');

        if ($logId) {
            $this->db->where('id', $logId);
            $this->db->update(db_prefix() . 'impersonation_log', [
                'end_time' => date('Y-m-d H:i:s'),
            ]);
            $this->session->unset_userdata('impersonation_log_id');
        }

        // Redirect back to admin
        redirect(admin_url());
    }
}
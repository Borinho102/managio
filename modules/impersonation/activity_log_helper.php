<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Impersonation Activity Log
 * DB Table : impersonation_activity_log
 *
 * Notes:
 * - Registers ONLY hooks that exist in Perfex core (v2.9+ / v3+ era).
 */

/* ------------------------- Utilities ------------------------- */

if (!function_exists('eal_now')) {
    function eal_now() { return date('Y-m-d H:i:s'); }
}

if (!function_exists('eal_json')) {
    function eal_json($data) {
        if ($data === null) return null;
        if (is_string($data)) return $data;
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('eal_pick_id')) {
    function eal_pick_id($args, $keys = []) {
        $common = array_merge([
            'id','invoice_id','estimate_id','proposal_id','contract_id','project_id',
            'task_id','ticket_id','lead_id','note_id','credit_note_id','refund_id',
            'reply_id','item_id','staff_id','contact_id','customer_id','vault_id',
            'announcement_id','template_id'
        ], $keys);

        foreach ((array)$args as $a) {
            if (is_numeric($a)) return (int)$a;
            if (is_array($a)) {
                foreach ($common as $k) {
                    if (array_key_exists($k, $a) && is_numeric($a[$k])) return (int)$a[$k];
                }
                foreach ($a as $v) {
                    if (is_numeric($v)) return (int)$v;
                }
            }
        }
        return null;
    }
}

if (!function_exists('impersonation_activity_log')) {
    function impersonation_activity_log($module, $action, $reference_id = null, $reference_name = null, $details = null, $hook = null, $explicit_user = null) {
        $CI  = &get_instance();
        $logId = $CI->session->userdata('impersonation_log_id');
        $row = [
            'impersonation_id'  =>  $logId,
            'module'            =>  $module,
            'action'            =>  $action,
            'reference_id'      =>  $reference_id,
            'reference_name'    =>  $reference_name,
            'hook'              =>  $hook,
            'details'           =>  eal_json($details),
            'created_at'        =>  eal_now(),
        ];

        $CI->db->insert(db_prefix() . 'impersonation_activity_log', $row);
    }
}

/* ------------------------- Central dispatcher ------------------------- */

if (!function_exists('impersonation_activity_log_handle')) {
    function impersonation_activity_log_handle($hook, $args = []) {
        $module = null; $action = null; $refId = null; $refName = null; $new = null;

        switch ($hook) {

            /* ---- Clients & Contacts ---- */
            case 'after_client_added':
                $module='clients'; $action='created'; $refId=eal_pick_id($args,['customer_id']); break;
            case 'after_client_updated':
                $module='clients'; $action='updated'; $refId=eal_pick_id($args,['customer_id']); break;
            case 'before_client_deleted':
                $module='clients'; $action='delete_request'; $refId=eal_pick_id($args,['customer_id']); break;
            case 'after_client_deleted':
                $module='clients'; $action='deleted'; $refId=eal_pick_id($args,['customer_id']); break;
            case 'customer_updated_company_info':
                $module='clients'; $action='company_info_updated'; $refId=eal_pick_id($args,['customer_id']); break;
            case 'client_status_changed':
                $module='clients'; $action='status_changed'; $refId=eal_pick_id($args,['customer_id']); $new=$args[0] ?? null; break;

            case 'contact_created':
                $module='contacts'; $action='created'; $refId=eal_pick_id($args,['contact_id']); break;
            case 'contact_updated':
                $module='contacts'; $action='updated'; $refId=eal_pick_id($args,['contact_id']); $new=$args[1] ?? null; break;
            case 'before_delete_contact':
                $module='contacts'; $action='delete_request'; $refId=eal_pick_id($args,['contact_id']); break;
            case 'contact_deleted':
                $module='contacts'; $action='deleted'; $refId=eal_pick_id($args,['contact_id']); break;
            case 'before_remove_contact_profile_image':
                $module='contacts'; $action='profile_image_remove_request'; $refId=eal_pick_id($args,['contact_id','id']); break;

            /* ---- Invoices ---- */
            case 'after_invoice_added':
                $module='invoices'; $action='created'; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'after_invoice_updated':
                $module='invoices'; $action='updated'; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'before_invoice_deleted':
                $module='invoices'; $action='delete_request'; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'invoice_sent':
                $module='invoices'; $action='sent'; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'invoice_marked_as_cancelled':
                $module='invoices'; $action='marked_cancelled'; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'invoice_copied':
                $module='invoices'; $action='copied'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['invoice_id']); break;
            case 'invoice_status_changed':
                $module='invoices'; $action='status_changed'; $refId=eal_pick_id($args,['invoice_id']); $new=$args[0] ?? null; break;
            case 'invoice_html_viewed':
                $module='invoices'; $action='viewed'; $refId=eal_pick_id($args,['invoice_id']); break;

            /* ---- Payments / Credit Notes ---- */
            case 'after_payment_added':
                $module='payments'; $action='created'; $refId=eal_pick_id($args,['payment_id']); break;

            case 'credit_note_sent':
                $module='credit_notes'; $action='sent'; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'after_create_credit_note':
                $module='credit_notes'; $action='created'; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'after_update_credit_note':
                $module='credit_notes'; $action='updated'; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'before_credit_note_deleted':
                $module='credit_notes'; $action='delete_request'; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'after_credit_note_deleted':
                $module='credit_notes'; $action='deleted'; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'created_credit_note_from_invoice':
                $module='credit_notes'; $action='created_from_invoice'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['credit_note_id']); break;
            case 'credit_note_refund_created':
                $module='credit_notes'; $action='refund_created'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['credit_note_id','refund_id']); break;
            case 'credit_note_refund_updated':
                $module='credit_notes'; $action='refund_updated'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['refund_id','credit_note_id']); break;
            case 'credit_note_refund_deleted':
                $module='credit_notes'; $action='refund_deleted'; $refId=eal_pick_id($args,['refund_id','credit_note_id']); break;
            case 'credits_applied':
                $module='credit_notes'; $action='credits_applied'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['credit_note_id']); break;

            /* ---- Estimates ---- */
            case 'after_estimate_added':
                $module='estimates'; $action='created'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'after_estimate_updated':
                $module='estimates'; $action='updated'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'before_estimate_deleted':
                $module='estimates'; $action='delete_request'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'estimate_accepted':
                $module='estimates'; $action='accepted'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'estimate_declined':
                $module='estimates'; $action='declined'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'estimate_converted_to_invoice':
                $module='estimates'; $action='converted_to_invoice'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'estimate_html_viewed':
                $module='estimates'; $action='viewed'; $refId=eal_pick_id($args,['estimate_id']); break;
            case 'estimate_sent':
                $module='estimates'; $action='sent'; $refId=eal_pick_id($args,['estimate_id']); break;

            /* ---- Proposals ---- */
            case 'proposal_created':
                $module='proposals'; $action='created'; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'after_proposal_updated':
                $module='proposals'; $action='updated'; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_sent':
                $module='proposals'; $action='sent'; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_accepted':
                $module='proposals'; $action='accepted'; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_declined':
                $module='proposals'; $action='declined'; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_converted_to_estimate':
                $module='proposals'; $action='converted_to_estimate'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_converted_to_invoice':
                $module='proposals'; $action='converted_to_invoice'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['proposal_id']); break;
            case 'proposal_html_viewed':
                $module='proposals'; $action='viewed'; $refId=eal_pick_id($args,['proposal_id']); break;

            /* ---- Contracts ---- */
            case 'after_contract_added':
                $module='contracts'; $action='created'; $refId=eal_pick_id($args,['contract_id']); break;
            case 'after_contract_updated':
                $module='contracts'; $action='updated'; $refId=eal_pick_id($args,['contract_id']); break;
            case 'before_contract_deleted':
                $module='contracts'; $action='delete_request'; $refId=eal_pick_id($args,['contract_id']); break;
            case 'contract_html_viewed':
                $module='contracts'; $action='viewed'; $refId=eal_pick_id($args,['contract_id']); break;

            /* ---- Tasks ---- */
            case 'after_add_task':
                $module='tasks'; $action='created'; $refId=eal_pick_id($args,['task_id']); break;
            case 'after_update_task':
                $module='tasks'; $action='updated'; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_status_changed':
                $module='tasks'; $action='status_changed'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_deleted':
                $module='tasks'; $action='deleted'; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_comment_added':
                $module='tasks'; $action='comment_added'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_comment_deleted':
                $module='tasks'; $action='comment_deleted'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_checklist_item_created':
                $module='tasks'; $action='checklist_item_created'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_checklist_item_finished':
                $module='tasks'; $action='checklist_item_finished'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id','listid']); break;
            case 'task_timer_started':
                $module='tasks'; $action='timer_started'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;
            case 'task_timer_deleted':
                $module='tasks'; $action='timer_deleted'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['task_id']); break;

            /* ---- Projects ---- */
            case 'after_add_project':
                $module='projects'; $action='created'; $refId=eal_pick_id($args,['project_id']); break;
            case 'after_update_project':
                $module='projects'; $action='updated'; $refId=eal_pick_id($args,['project_id']); break;
            case 'before_remove_project_file':
                $module='projects'; $action='file_delete_request'; $refId=eal_pick_id($args,['id','file_id','project_id']); break;

            /* ---- Tickets ---- */
            case 'ticket_created':
                $module='tickets'; $action='created'; $refId=eal_pick_id($args,['ticket_id']); break;
            case 'before_ticket_deleted':
                $module='tickets'; $action='delete_request'; $refId=eal_pick_id($args,['ticket_id']); break;
            case 'before_delete_ticket_reply':
                $module='tickets'; $action='reply_delete_request'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['ticket_id','reply_id']); break;

            /* ---- Leads ---- */
            case 'lead_created':
            case 'lead_created_from_email_integration':
                $module='leads'; $action='created'; $refId=eal_pick_id($args,['lead_id']); break;
            case 'lead_converted_to_customer':
                $module='leads'; $action='converted_to_customer'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['lead_id']); break;
            case 'lead_marked_as_lost':
                $module='leads'; $action='marked_lost'; $refId=eal_pick_id($args,['lead_id']); break;
            case 'lead_marked_as_junk':
                $module='leads'; $action='marked_junk'; $refId=eal_pick_id($args,['lead_id']); break;
            case 'before_lead_deleted':
                $module='leads'; $action='delete_request'; $refId=eal_pick_id($args,['lead_id']); break;

            /* ---- Uploads ---- */
            case 'before_upload_newsfeed_attachment':
                $module='newsfeed'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['postid']); break;
            case 'before_upload_project_attachment':
                $module='projects'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['project_id']); break;
            case 'before_upload_contract_attachment':
                $module='contracts'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['contract_id']); break;
            case 'before_upload_lead_attachment':
                $module='leads'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['lead_id','leadid']); break;
            case 'before_upload_client_attachment':
                $module='clients'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['customer_id','id']); break;
            case 'before_upload_expense_attachment':
                $module='expenses'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['expense_id','id']); break;
            case 'before_upload_ticket_attachment':
                $module='tickets'; $action='file_upload_attempt'; $refId=eal_pick_id($args,['ticket_id','id']); break;
            case 'before_upload_company_logo_attachment':
                $module='settings'; $action='company_logo_upload_attempt'; break;
            case 'before_upload_signature_image_attachment':
                $module='settings'; $action='signature_upload_attempt'; break;
            case 'before_upload_favicon_attachment':
                $module='settings'; $action='favicon_upload_attempt'; break;
            case 'before_upload_staff_profile_image':
                $module='staff'; $action='profile_image_upload_attempt'; $refId=eal_pick_id($args,['staff_id','id']); break;
            case 'before_upload_contact_profile_image':
                $module='contacts'; $action='profile_image_upload_attempt'; $refId=eal_pick_id($args,['contact_id','id']); break;

            /* ---- Notes / Announcements / Templates ---- */
            case 'note_created':
                $module='notes'; $action='created'; $refId=eal_pick_id($args,['note_id']); $new=$args[1] ?? null; break;
            case 'note_updated':
                $module='notes'; $action='updated'; $refId=eal_pick_id($args,['note_id']); $new=$args[1] ?? null; break;
            case 'before_delete_note':
                $module='notes'; $action='delete_request'; $refId=eal_pick_id($args,['note_id']); break;
            case 'note_deleted':
                $module='notes'; $action='deleted'; $refId=eal_pick_id($args,['note_id']); break;

            case 'announcement_created':
                $module='announcements'; $action='created'; $refId=eal_pick_id($args,['announcement_id']); break;
            case 'announcement_updated':
                $module='announcements'; $action='updated'; $refId=eal_pick_id($args,['announcement_id']); break;
            case 'before_delete_announcement':
                $module='announcements'; $action='delete_request'; $refId=eal_pick_id($args,['announcement_id']); break;
            case 'announcement_deleted':
                $module='announcements'; $action='deleted'; $refId=eal_pick_id($args,['announcement_id']); break;

            case 'new_template_added':
                $module='templates'; $action='created'; $refId=eal_pick_id($args,['template_id']); break;
            case 'after_template_updated':
                $module='templates'; $action='updated'; $refId=eal_pick_id($args,['template_id']); break;
            case 'before_template_deleted':
                $module='templates'; $action='delete_request'; $refId=eal_pick_id($args,['template_id']); break;
            case 'after_template_deleted':
                $module='templates'; $action='deleted'; $refId=eal_pick_id($args,['template_id']); break;

            /* ---- Staff (profile & general) ---- */
            case 'staff_member_created':
                $module='staff'; $action='created'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'staff_member_updated':
                $module='staff'; $action='updated'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'staff_member_profile_updated':
                $module='staff'; $action='profile_updated'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'before_remove_staff_profile_image':
                $module='staff'; $action='profile_image_remove_request'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'staff_profile_access':
                $module='staff'; $action='profile_viewed'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'staff_member_edit_view_profile':
                $module='staff'; $action='profile_edit_page_viewed'; $refId=eal_pick_id($args,['staff_id']); break;
            case 'after_staff_status_change':
                $module='staff'; $action='status_changed'; $refId=eal_pick_id($args,['staff_id']); $new=$args[0] ?? null; break;

            /* ---- PDF signatures (clients) ---- */
            case 'before_customer_pdf_signature':
                $module='pdf_signature'; $action='signature_attempt'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['id']); break;
            case 'after_customer_pdf_signature':
                $module='pdf_signature'; $action='signature_captured'; $new=$args[0] ?? null; $refId=eal_pick_id($args,['id']); break;

            /* ---- Modules / System ---- */
            case 'module_installed':
                $module='modules'; $action='installed'; $new=$_FILES['module']['name'] ?? null; break;
            case 'module_activated':
                $module='modules'; $action='activated'; $new=$args[0] ?? null; break;
            case 'module_deactivated':
                $module='modules'; $action='deactivated'; $new=$args[0] ?? null; break;
            case 'module_uninstalled':
                $module='modules'; $action='uninstalled'; $new=$args[0] ?? null; break;

            case 'before_perform_update':
                $module='system'; $action='before_perform_update'; $new=$args[0] ?? null; break;
            case 'before_update_database':
                $module='system'; $action='before_update_database'; $new=$args[0] ?? null; break;
            case 'database_updated':
                $module='system'; $action='database_updated'; $new=$args[0] ?? null; break;

            default:
                return; // skip unknown hooks to avoid noise
        }

        impersonation_activity_log($module, $action, $refId, $refName, $new, $hook);
    }
}

/* ------------------------- Registration ------------------------- */

$__EAL_HOOKS = [

    // Clients & Contacts
    'after_client_added',
    'after_client_updated',
    'before_client_deleted',
    'after_client_deleted',
    'customer_updated_company_info',
    'contact_created',
    'contact_updated',
    'before_delete_contact',
    'contact_deleted',
    'before_remove_contact_profile_image',
    'client_status_changed',

    // Invoices
    'after_invoice_added',
    'after_invoice_updated',
    'before_invoice_deleted',
    'invoice_sent',
    'invoice_marked_as_cancelled',
    'invoice_copied',
    'invoice_status_changed',
    'invoice_html_viewed',

    // Payments / Credit notes
    'after_payment_added',
    'credit_note_sent',
    'after_create_credit_note',
    'after_update_credit_note',
    'before_credit_note_deleted',
    'after_credit_note_deleted',
    'created_credit_note_from_invoice',
    'credit_note_refund_created',
    'credit_note_refund_updated',
    'credit_note_refund_deleted',
    'credits_applied',

    // Estimates
    'after_estimate_added',
    'after_estimate_updated',
    'before_estimate_deleted',
    'estimate_accepted',
    'estimate_declined',
    'estimate_converted_to_invoice',
    'estimate_html_viewed',
    'estimate_sent',

    // Proposals
    'proposal_created',
    'after_proposal_updated',
    'proposal_accepted',
    'proposal_declined',
    'proposal_sent',
    'proposal_converted_to_estimate',
    'proposal_converted_to_invoice',
    'proposal_html_viewed',

    // Contracts
    'after_contract_added',
    'after_contract_updated',
    'before_contract_deleted',
    'contract_html_viewed',

    // Tasks
    'after_add_task',
    'after_update_task',
    'task_status_changed',
    'task_deleted',
    'task_comment_added',
    'task_comment_deleted',
    'task_checklist_item_created',
    'task_checklist_item_finished',
    'task_timer_started',
    'task_timer_deleted',

    // Projects
    'after_add_project',
    'after_update_project',
    'before_remove_project_file',

    // Tickets
    'ticket_created',
    'before_ticket_deleted',
    'before_delete_ticket_reply',

    // Leads
    'lead_created',
    'lead_created_from_email_integration',
    'lead_converted_to_customer',
    'lead_marked_as_lost',
    'lead_marked_as_junk',
    'before_lead_deleted',

    // Notes / Announcements / Templates
    'note_created',
    'note_updated',
    'before_delete_note',
    'note_deleted',
    'announcement_created',
    'announcement_updated',
    'before_delete_announcement',
    'announcement_deleted',
    'new_template_added',
    'after_template_updated',
    'before_template_deleted',
    'after_template_deleted',

    // Uploads
    'before_upload_newsfeed_attachment',
    'before_upload_project_attachment',
    'before_upload_contract_attachment',
    'before_upload_lead_attachment',
    'before_upload_client_attachment',
    'before_upload_expense_attachment',
    'before_upload_ticket_attachment',
    'before_upload_company_logo_attachment',
    'before_upload_signature_image_attachment',
    'before_upload_favicon_attachment',
    'before_upload_staff_profile_image',
    'before_upload_contact_profile_image',

    // Staff (profile views/updates)
    'staff_member_created',
    'staff_member_updated',
    'staff_member_profile_updated',
    'before_remove_staff_profile_image',
    'staff_profile_access',
    'staff_member_edit_view_profile',
    'after_staff_status_change',

    // PDF signatures
    'before_customer_pdf_signature',
    'after_customer_pdf_signature',

    // Modules / System
    'module_installed',
    'module_activated',
    'module_deactivated',
    'module_uninstalled',
    'before_perform_update',
    'before_update_database',
    'database_updated',
];

// Register all with closures that carry the hook name
foreach ($__EAL_HOOKS as $__hook) {
    hooks()->add_action($__hook, function (...$args) use ($__hook) {
        impersonation_activity_log_handle($__hook, $args);
    });
}
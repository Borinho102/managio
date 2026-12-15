<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Mailbox 2.3.0 automation helpers.
 *
 * Kept separate from mailbox_helper.php, which is already large. Everything
 * here builds on the auto-link introduced in 2.3.0: once a mail knows which
 * customer or lead it belongs to, the rest of the CRM workflow can be driven
 * from the inbox.
 *
 * Schema: migrations/230_version_230.php (mirrored in install.php).
 */

/* -------------------------------------------------------------------------
 * Shared lookups
 * ---------------------------------------------------------------------- */

/**
 * Normalise a mail type coming from a rule, request or URL segment.
 *
 * @param string $type
 *
 * @return string
 */
function mailbox_auto_type($type)
{
    return in_array($type, ['inbox', 'outbox'], true) ? $type : 'inbox';
}

/**
 * Resolve the contact row for an email address.
 *
 * Returns null unless there is exactly one active match - an ambiguous address
 * must never be guessed at.
 *
 * @param string $email
 *
 * @return object|null
 */
function mailbox_find_contact_by_email($email)
{
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    $CI = &get_instance();

    $CI->db->select('id, userid, firstname, lastname, email');
    $CI->db->where('email', $email);
    if ($CI->db->field_exists('active', db_prefix() . 'contacts')) {
        $CI->db->where('active', 1);
    }
    $rows = $CI->db->get(db_prefix() . 'contacts')->result();

    return (1 === count($rows)) ? $rows[0] : null;
}

/**
 * Resolve the lead row for an email address, ignoring lost and junk leads.
 *
 * @param string $email
 *
 * @return object|null
 */
function mailbox_find_lead_by_email($email)
{
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    $CI = &get_instance();

    $CI->db->select('id, name, email, status, assigned');
    $CI->db->where('email', $email);
    if ($CI->db->field_exists('lost', db_prefix() . 'leads')) {
        $CI->db->where('lost', 0);
    }
    if ($CI->db->field_exists('junk', db_prefix() . 'leads')) {
        $CI->db->where('junk', 0);
    }
    $rows = $CI->db->get(db_prefix() . 'leads')->result();

    return (1 === count($rows)) ? $rows[0] : null;
}

/**
 * The sender address recorded on a mail row.
 *
 * @param int    $mail_id
 * @param string $type
 *
 * @return string
 */
function mailbox_mail_sender_email($mail_id, $type = 'inbox')
{
    $CI   = &get_instance();
    $type = mailbox_auto_type($type);

    $column = ('outbox' === $type) ? 'to' : 'from_email';

    $CI->db->select($column);
    $CI->db->where('id', (int) $mail_id);
    $row = $CI->db->get(db_prefix() . 'mail_' . $type)->row();

    if (!$row) {
        return '';
    }

    $value = $row->{$column};

    // Outbox 'to' can hold several addresses; the first is the primary one.
    if ('outbox' === $type) {
        $parts = preg_split('/[;,]/', (string) $value);
        $value = isset($parts[0]) ? trim($parts[0]) : '';
    }

    return trim((string) $value);
}

/* -------------------------------------------------------------------------
 * TIER 1.1 - Sender context sidebar
 * ---------------------------------------------------------------------- */

/**
 * Everything the sidebar shows about whoever sent (or received) a mail.
 *
 * One call, all counts pre-aggregated, so the view stays dumb and there is no
 * N+1 query loop while rendering.
 *
 * @param int    $mail_id
 * @param string $type
 *
 * @return array
 */
function mailbox_sender_context($mail_id, $type = 'inbox')
{
    $CI   = &get_instance();
    $type = mailbox_auto_type($type);

    $context = [
        'email'          => '',
        'rel_type'       => null,
        'rel_id'         => null,
        'display_name'   => '',
        'company'        => '',
        'contact_id'     => null,
        'lead_status'    => '',
        'open_invoices'  => 0,
        'overdue_amount' => 0.0,
        'open_tickets'   => 0,
        'recent_threads' => [],
        'profile_url'    => '',
    ];

    $email = mailbox_mail_sender_email($mail_id, $type);
    if ('' === $email) {
        return $context;
    }

    $context['email'] = $email;

    $contact = mailbox_find_contact_by_email($email);

    if ($contact) {
        $context['rel_type']     = 'customer';
        $context['rel_id']       = (int) $contact->userid;
        $context['contact_id']   = (int) $contact->id;
        $context['display_name'] = trim($contact->firstname . ' ' . $contact->lastname);
        $context['profile_url']  = admin_url('clients/client/' . (int) $contact->userid);

        $CI->db->select('company');
        $CI->db->where('userid', (int) $contact->userid);
        $client = $CI->db->get(db_prefix() . 'clients')->row();
        $context['company'] = $client ? $client->company : '';

        // Open invoices and what is actually overdue.
        if ($CI->db->table_exists(db_prefix() . 'invoices')) {
            $CI->db->where('clientid', (int) $contact->userid);
            $CI->db->where_in('status', [1, 2, 3]); // unpaid, partially paid, overdue
            $context['open_invoices'] = (int) $CI->db->count_all_results(db_prefix() . 'invoices');

            $CI->db->select_sum('total');
            $CI->db->where('clientid', (int) $contact->userid);
            $CI->db->where('status !=', 2);
            $CI->db->where('duedate <', date('Y-m-d'));
            $overdue = $CI->db->get(db_prefix() . 'invoices')->row();
            $context['overdue_amount'] = $overdue && $overdue->total ? (float) $overdue->total : 0.0;
        }

        if ($CI->db->table_exists(db_prefix() . 'tickets')) {
            $CI->db->where('userid', (int) $contact->userid);
            $CI->db->where_in('status', [1, 2, 4]); // open, in progress, on hold
            $context['open_tickets'] = (int) $CI->db->count_all_results(db_prefix() . 'tickets');
        }
    } else {
        $lead = mailbox_find_lead_by_email($email);

        if ($lead) {
            $context['rel_type']     = 'lead';
            $context['rel_id']       = (int) $lead->id;
            $context['display_name'] = $lead->name;
            $context['profile_url']  = admin_url('leads/index/' . (int) $lead->id);

            if ($CI->db->table_exists(db_prefix() . 'leads_status')) {
                $CI->db->select('name');
                $CI->db->where('id', (int) $lead->status);
                $status = $CI->db->get(db_prefix() . 'leads_status')->row();
                $context['lead_status'] = $status ? $status->name : '';
            }
        }
    }

    // Recent correspondence with this address, newest first.
    $CI->db->select('id, subject, date_received AS occurred_at');
    $CI->db->where('from_email', $email);
    $CI->db->where('id !=', (int) $mail_id);
    $CI->db->where('trash', 0);
    $CI->db->order_by('date_received', 'desc');
    $CI->db->limit(5);
    foreach ($CI->db->get(db_prefix() . 'mail_inbox')->result() as $row) {
        $context['recent_threads'][] = [
            'id'          => (int) $row->id,
            'subject'     => $row->subject,
            'occurred_at' => $row->occurred_at,
            'direction'   => 'in',
            'url'         => admin_url('mailbox/inbox/' . (int) $row->id),
        ];
    }

    return $context;
}

/* -------------------------------------------------------------------------
 * TIER 1.2 / 1.3 - Rules Engine v2 CRM actions
 * ---------------------------------------------------------------------- */

/**
 * Execute a CRM rule action.
 *
 * Called from the default branch of the action switch in
 * process_mailbox_rules(), so the original actions keep their behaviour and
 * these are purely additive.
 *
 * Supported: link_to_client, link_to_lead, capture_lead, create_task,
 * create_ticket, assign_to_staff, snooze, star.
 *
 * @param string $action_type
 * @param mixed  $action_value
 * @param int    $email_id
 * @param string $type
 *
 * @return bool whether the action was recognised
 */
function mailbox_apply_crm_rule_action($action_type, $action_value, $email_id, $type = 'inbox')
{
    $CI   = &get_instance();
    $type = mailbox_auto_type($type);

    switch ($action_type) {

        case 'link_to_client':
        case 'link_to_lead':
            // Reuse the import-time matcher so manual rules and automatic
            // filing behave identically.
            $email = mailbox_mail_sender_email($email_id, $type);
            $link  = mailbox_auto_link_inbound($email_id, $email, $type);
            log_activity('Rule action: linked email ' . $email_id . ' to '
                . ($link ? $link['rel_type'] . ' ' . $link['rel_id'] : 'nothing (no single match)'), null);

            return true;

        case 'capture_lead':
            $lead_id = mailbox_capture_lead_from_email($email_id, $type, $action_value);
            log_activity('Rule action: capture_lead on email ' . $email_id
                . ' -> ' . ($lead_id ? 'lead ' . $lead_id : 'skipped'), null);

            return true;

        case 'create_task':
            $task_id = mailbox_create_task_from_email($email_id, $type, $action_value);
            log_activity('Rule action: create_task on email ' . $email_id
                . ' -> ' . ($task_id ? 'task ' . $task_id : 'skipped'), null);

            return true;

        case 'create_ticket':
            $CI->load->model('mailbox/mailbox_model');
            $contact = mailbox_find_contact_by_email(mailbox_mail_sender_email($email_id, $type));

            if ($contact) {
                $CI->mailbox_model->conversationTicket([
                    'mailbox_id'      => $email_id,
                    'type'            => $type,
                    'select_customer' => $contact->id,
                ]);
                log_activity('Rule action: created ticket from email ' . $email_id, null);
            }

            return true;

        case 'assign_to_staff':
            $staff_id = (int) $action_value;

            if ($staff_id > 0) {
                $CI->db->where('staffid', $staff_id);
                $CI->db->where('active', 1);
                if ((int) $CI->db->count_all_results(db_prefix() . 'staff') > 0) {
                    $CI->db->where('id', $email_id);
                    $CI->db->update(db_prefix() . 'mail_' . $type, ['to_staff_id' => $staff_id]);
                    log_activity('Rule action: assigned email ' . $email_id . ' to staff ' . $staff_id, null);
                }
            }

            return true;

        case 'snooze':
            // Value is a number of hours.
            $hours = max(1, (int) $action_value);
            $CI->db->where('id', $email_id);
            $CI->db->update(db_prefix() . 'mail_' . $type, [
                'snoozed_until' => date('Y-m-d H:i:s', strtotime('+' . $hours . ' hours')),
            ]);

            return true;

        case 'star':
            $CI->db->where('id', $email_id);
            $CI->db->update(db_prefix() . 'mail_' . $type, ['stared' => 1]);

            return true;
    }

    return false;
}

/**
 * Create a Perfex lead from an unrecognised sender.
 *
 * Only ever runs as an explicit rule action, never as a blanket setting: a
 * global "capture everything" toggle fills the pipeline with newsletters and
 * automated notifications.
 *
 * @param int    $email_id
 * @param string $type
 * @param mixed  $source_id optional lead source id
 *
 * @return int|null new lead id
 */
function mailbox_capture_lead_from_email($email_id, $type = 'inbox', $source_id = null)
{
    $CI   = &get_instance();
    $type = mailbox_auto_type($type);

    $email = mailbox_mail_sender_email($email_id, $type);

    if ('' === $email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    // Never capture machine senders.
    if (mailbox_is_automated_sender($email, $email_id, $type)) {
        return null;
    }

    // Already a customer contact or an existing lead: nothing to capture.
    if (mailbox_find_contact_by_email($email) || mailbox_find_lead_by_email($email)) {
        return null;
    }

    // Dedupe against ANY lead with this address, including lost/junk, so a
    // rejected lead is not silently recreated on the next email.
    $CI->db->where('email', $email);
    if ((int) $CI->db->count_all_results(db_prefix() . 'leads') > 0) {
        return null;
    }

    $CI->db->select('sender_name, subject');
    $CI->db->where('id', (int) $email_id);
    $mail = $CI->db->get(db_prefix() . 'mail_' . $type)->row();

    $CI->db->select('id');
    $CI->db->order_by('id', 'asc');
    $CI->db->limit(1);
    $status = $CI->db->get(db_prefix() . 'leads_status')->row();

    $lead_data = [
        'name'        => ($mail && !empty($mail->sender_name)) ? $mail->sender_name : $email,
        'email'       => $email,
        'status'      => $status ? (int) $status->id : 0,
        'source'      => (int) $source_id,
        'assigned'    => 0,
        'dateadded'   => date('Y-m-d H:i:s'),
        'addedfrom'   => 0,
        'description' => $mail ? $mail->subject : '',
    ];

    $CI->db->insert(db_prefix() . 'leads', $lead_data);
    $lead_id = $CI->db->insert_id();

    if (!$lead_id) {
        return null;
    }

    // File the originating mail against the new lead straight away.
    if ($CI->db->table_exists(db_prefix() . 'mail_conversation')
        && $CI->db->field_exists($type . '_id', db_prefix() . 'mail_conversation')) {
        $CI->db->insert(db_prefix() . 'mail_conversation', [
            $type . '_id' => $email_id,
            'lead_id'     => $lead_id,
        ]);
    }

    hooks()->do_action('lead_created', $lead_id);

    return (int) $lead_id;
}

/**
 * Heuristic for senders that must never become leads or SLA cases.
 *
 * @param string $email
 * @param int    $email_id
 * @param string $type
 *
 * @return bool
 */
function mailbox_is_automated_sender($email, $email_id = null, $type = 'inbox')
{
    $local = strtolower((string) strtok((string) $email, '@'));

    $machine_locals = [
        'no-reply', 'noreply', 'do-not-reply', 'donotreply', 'bounce', 'bounces',
        'mailer-daemon', 'postmaster', 'notification', 'notifications', 'newsletter',
        'automated', 'auto-confirm', 'alerts', 'alert', 'system', 'root', 'cron',
    ];

    foreach ($machine_locals as $needle) {
        if (false !== strpos($local, $needle)) {
            return true;
        }
    }

    // A List-Unsubscribe header is the clearest bulk-mail signal there is.
    if (null !== $email_id) {
        $CI   = &get_instance();
        $type = mailbox_auto_type($type);

        if ($CI->db->field_exists('body', db_prefix() . 'mail_' . $type)) {
            $CI->db->select('body');
            $CI->db->where('id', (int) $email_id);
            $row = $CI->db->get(db_prefix() . 'mail_' . $type)->row();

            if ($row && false !== stripos((string) $row->body, 'list-unsubscribe')) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Create a task from a mail, linked to whatever CRM record it belongs to.
 *
 * @param int    $email_id
 * @param string $type
 * @param mixed  $due_days
 *
 * @return int|null
 */
function mailbox_create_task_from_email($email_id, $type = 'inbox', $due_days = null)
{
    $CI   = &get_instance();
    $type = mailbox_auto_type($type);

    $CI->load->model('mailbox/mailbox_model');
    $CI->load->model('tasks_model');

    $CI->db->select('id, subject, body, to_staff_id, taskid');
    $CI->db->where('id', (int) $email_id);
    $mail = $CI->db->get(db_prefix() . 'mail_' . $type)->row();

    if (!$mail || !empty($mail->taskid)) {
        return null; // already converted
    }

    $days = (null !== $due_days && (int) $due_days > 0)
        ? (int) $due_days
        : (int) (get_option('mailbox_followup_default_days') ?: 3);

    $task_data = [
        'name'        => $mail->subject,
        'description' => $mail->body,
        'startdate'   => date('Y-m-d'),
        'duedate'     => date('Y-m-d', strtotime('+' . $days . ' days')),
    ];

    $link = $CI->mailbox_model->get_mail_crm_link($email_id, $type);
    if ($link) {
        $task_data['rel_type'] = $link['rel_type'];
        $task_data['rel_id']   = $link['rel_id'];
    }

    $task_id = $CI->tasks_model->add($task_data);

    if (!$task_id) {
        return null;
    }

    $assignee = !empty($mail->to_staff_id) ? (int) $mail->to_staff_id : 0;
    if ($assignee > 0) {
        $CI->db->insert(db_prefix() . 'task_assigned', [
            'taskid'        => $task_id,
            'staffid'       => $assignee,
            'assigned_from' => $assignee,
        ]);
    }

    $CI->db->where('id', (int) $email_id);
    $CI->db->update(db_prefix() . 'mail_' . $type, ['taskid' => $task_id]);

    return (int) $task_id;
}

/* -------------------------------------------------------------------------
 * TIER 1.4 - Follow-up nudges
 * ---------------------------------------------------------------------- */

/**
 * Schedule "remind me if they have not replied".
 *
 * @param int    $outbox_id
 * @param int    $staff_id
 * @param int    $days
 * @param string $note
 *
 * @return bool
 */
function mailbox_create_followup($outbox_id, $staff_id, $days = null, $note = '')
{
    $CI = &get_instance();

    if (!$CI->db->table_exists(db_prefix() . 'mail_followups')) {
        return false;
    }

    $days = (null !== $days && (int) $days > 0)
        ? (int) $days
        : (int) (get_option('mailbox_followup_default_days') ?: 3);

    // Ownership: only the sender may set a reminder on their own mail.
    $CI->db->where('id', (int) $outbox_id);
    $CI->db->where('sender_staff_id', (int) $staff_id);
    if ((int) $CI->db->count_all_results(db_prefix() . 'mail_outbox') === 0) {
        return false;
    }

    $link = null;
    $CI->load->model('mailbox/mailbox_model');
    if (method_exists($CI->mailbox_model, 'get_mail_crm_link')) {
        $link = $CI->mailbox_model->get_mail_crm_link($outbox_id, 'outbox');
    }

    $row = [
        'staff_id'    => (int) $staff_id,
        'outbox_id'   => (int) $outbox_id,
        'remind_at'   => date('Y-m-d H:i:s', strtotime('+' . $days . ' days')),
        'status'      => 'pending',
        'rel_type'    => $link ? $link['rel_type'] : null,
        'rel_id'      => $link ? $link['rel_id'] : null,
        'note'        => '' !== $note ? substr($note, 0, 255) : null,
        'datecreated' => date('Y-m-d H:i:s'),
    ];

    // One reminder per staff per message (unique key staff_outbox).
    $CI->db->where('staff_id', (int) $staff_id);
    $CI->db->where('outbox_id', (int) $outbox_id);
    $existing = $CI->db->get(db_prefix() . 'mail_followups')->row();

    if ($existing) {
        $CI->db->where('id', $existing->id);

        return (bool) $CI->db->update(db_prefix() . 'mail_followups', [
            'remind_at' => $row['remind_at'],
            'status'    => 'pending',
            'note'      => $row['note'],
        ]);
    }

    return (bool) $CI->db->insert(db_prefix() . 'mail_followups', $row);
}

/**
 * Cancel pending reminders once the client actually replies.
 *
 * Reply detection uses in_reply_to and the references chain against the outbox
 * message_id. thread_id is deliberately NOT used: generate_thread_id() never
 * queries the outbox, so it cannot connect a reply to what we sent.
 *
 * @param int   $inbox_id
 * @param array $email formatted message from ImapService
 *
 * @return int number of reminders resolved
 */
function mailbox_resolve_followups_for_inbound($inbox_id, $email)
{
    $CI = &get_instance();

    if (!$CI->db->table_exists(db_prefix() . 'mail_followups')) {
        return 0;
    }

    $candidates = [];

    if (!empty($email['in_reply_to'])) {
        $candidates[] = trim($email['in_reply_to']);
    }

    if (!empty($email['references'])) {
        foreach (preg_split('/\s+/', trim((string) $email['references'])) as $ref) {
            if ('' !== trim($ref)) {
                $candidates[] = trim($ref);
            }
        }
    }

    if (empty($candidates)) {
        return 0;
    }

    $candidates = array_unique($candidates);

    $CI->db->select('id');
    $CI->db->where_in('message_id', $candidates);
    $outbox_rows = $CI->db->get(db_prefix() . 'mail_outbox')->result();

    if (empty($outbox_rows)) {
        return 0;
    }

    $outbox_ids = [];
    foreach ($outbox_rows as $row) {
        $outbox_ids[] = (int) $row->id;
    }

    $CI->db->where_in('outbox_id', $outbox_ids);
    $CI->db->where('status', 'pending');
    $CI->db->update(db_prefix() . 'mail_followups', [
        'status'   => 'replied',
        'inbox_id' => (int) $inbox_id,
    ]);

    $affected = $CI->db->affected_rows();

    if ($affected > 0) {
        log_activity('Mailbox: ' . $affected . ' follow-up reminder(s) resolved by reply, inbox id ' . $inbox_id, null);
    }

    return (int) $affected;
}

/**
 * Fire due reminders. Runs from cron.
 *
 * Creates a Perfex notification for the staff member so the nudge lands in the
 * place they already look.
 *
 * @return int number fired
 */
function mailbox_fire_due_followups()
{
    $CI = &get_instance();

    if (!$CI->db->table_exists(db_prefix() . 'mail_followups')) {
        return 0;
    }

    $CI->db->where('status', 'pending');
    $CI->db->where('remind_at <=', date('Y-m-d H:i:s'));
    $CI->db->limit(100); // bounded per tick
    $due = $CI->db->get(db_prefix() . 'mail_followups')->result();

    $fired = 0;

    foreach ($due as $followup) {
        $CI->db->select('subject, `to`');
        $CI->db->where('id', (int) $followup->outbox_id);
        $mail = $CI->db->get(db_prefix() . 'mail_outbox')->row();

        if (!$mail) {
            $CI->db->where('id', $followup->id);
            $CI->db->update(db_prefix() . 'mail_followups', ['status' => 'orphaned']);
            continue;
        }

        $description = 'No reply yet to "' . $mail->subject . '" (' . $mail->to . ')';

        if (function_exists('add_notification')) {
            add_notification([
                'description' => $description,
                'touserid'    => (int) $followup->staff_id,
                'link'        => 'mailbox/outbox/' . (int) $followup->outbox_id,
                'fromcompany' => 1,
            ]);
        }

        $CI->db->where('id', $followup->id);
        $CI->db->update(db_prefix() . 'mail_followups', ['status' => 'fired']);

        log_activity('Mailbox follow-up fired for staff ' . (int) $followup->staff_id
            . ' on outbox ' . (int) $followup->outbox_id, null);

        $fired++;
    }

    return $fired;
}

/* -------------------------------------------------------------------------
 * TIER 2.6 - First-response SLA
 * ---------------------------------------------------------------------- */

/**
 * Stamp the SLA deadline on a newly imported mail.
 *
 * Automated senders get no SLA - a newsletter is not a case to answer.
 *
 * @param int    $inbox_id
 * @param string $from_email
 * @param string $received_at MySQL datetime
 *
 * @return void
 */
function mailbox_set_sla_due($inbox_id, $from_email, $received_at = null)
{
    $CI = &get_instance();

    if (!$CI->db->field_exists('sla_due_at', db_prefix() . 'mail_inbox')) {
        return;
    }

    $hours = (int) (get_option('mailbox_sla_first_response_hours') ?: 0);

    if ($hours <= 0) {
        return;
    }

    if (mailbox_is_automated_sender($from_email, $inbox_id, 'inbox')) {
        return;
    }

    $base = $received_at ? strtotime($received_at) : time();

    if (!$base) {
        $base = time();
    }

    $CI->db->where('id', (int) $inbox_id);
    $CI->db->update(db_prefix() . 'mail_inbox', [
        'sla_due_at' => date('Y-m-d H:i:s', $base + ($hours * 3600)),
    ]);
}

/**
 * Record the first outbound reply against the inbound mail it answers.
 *
 * @param int $inbox_id
 *
 * @return void
 */
function mailbox_record_first_response($inbox_id)
{
    $CI = &get_instance();

    if (empty($inbox_id) || !$CI->db->field_exists('first_response_at', db_prefix() . 'mail_inbox')) {
        return;
    }

    $CI->db->select('first_response_at');
    $CI->db->where('id', (int) $inbox_id);
    $row = $CI->db->get(db_prefix() . 'mail_inbox')->row();

    // First response only - never overwrite.
    if (!$row || !empty($row->first_response_at)) {
        return;
    }

    $CI->db->where('id', (int) $inbox_id);
    $CI->db->update(db_prefix() . 'mail_inbox', [
        'first_response_at' => date('Y-m-d H:i:s'),
    ]);
}

/**
 * SLA state for display: ok, due_soon, breached, answered, or none.
 *
 * @param object|array $mail
 *
 * @return string
 */
function mailbox_sla_state($mail)
{
    $mail = (object) $mail;

    if (empty($mail->sla_due_at)) {
        return 'none';
    }

    if (!empty($mail->first_response_at)) {
        return (strtotime($mail->first_response_at) <= strtotime($mail->sla_due_at)) ? 'answered' : 'breached';
    }

    $remaining = strtotime($mail->sla_due_at) - time();

    if ($remaining < 0) {
        return 'breached';
    }

    return ($remaining <= 1800) ? 'due_soon' : 'ok';
}

/* -------------------------------------------------------------------------
 * TIER 2.7 - Saved replies / snippets
 * ---------------------------------------------------------------------- */

/**
 * Snippets visible to a staff member: their own plus anything shared.
 *
 * @param int $staff_id
 *
 * @return array
 */
function mailbox_get_snippets($staff_id)
{
    $CI = &get_instance();

    if (!$CI->db->table_exists(db_prefix() . 'mail_snippets')) {
        return [];
    }

    $CI->db->group_start();
    $CI->db->where('staff_id', (int) $staff_id);
    $CI->db->or_where('is_shared', 1);
    $CI->db->group_end();
    $CI->db->order_by('title', 'asc');

    return $CI->db->get(db_prefix() . 'mail_snippets')->result_array();
}

/**
 * Fill a snippet's merge tags from the mail it is being inserted into.
 *
 * Supported: {contact_firstname} {contact_lastname} {contact_fullname}
 *            {client_company} {lead_name} {staff_firstname} {staff_fullname}
 *            {email_subject} {today}
 *
 * @param string $content
 * @param int    $mail_id
 * @param string $type
 *
 * @return string
 */
function mailbox_render_snippet($content, $mail_id = null, $type = 'inbox')
{
    $CI = &get_instance();

    $tags = [
        '{contact_firstname}' => '',
        '{contact_lastname}'  => '',
        '{contact_fullname}'  => '',
        '{client_company}'    => '',
        '{lead_name}'         => '',
        '{staff_firstname}'   => '',
        '{staff_fullname}'    => '',
        '{email_subject}'     => '',
        '{today}'             => _d(date('Y-m-d')),
    ];

    $CI->db->select('firstname, lastname');
    $CI->db->where('staffid', get_staff_user_id());
    $staff = $CI->db->get(db_prefix() . 'staff')->row();

    if ($staff) {
        $tags['{staff_firstname}'] = $staff->firstname;
        $tags['{staff_fullname}']  = trim($staff->firstname . ' ' . $staff->lastname);
    }

    if ($mail_id) {
        $type    = mailbox_auto_type($type);
        $context = mailbox_sender_context($mail_id, $type);

        if ('customer' === $context['rel_type'] && $context['contact_id']) {
            $CI->db->select('firstname, lastname');
            $CI->db->where('id', (int) $context['contact_id']);
            $contact = $CI->db->get(db_prefix() . 'contacts')->row();

            if ($contact) {
                $tags['{contact_firstname}'] = $contact->firstname;
                $tags['{contact_lastname}']  = $contact->lastname;
                $tags['{contact_fullname}']  = trim($contact->firstname . ' ' . $contact->lastname);
            }

            $tags['{client_company}'] = $context['company'];
        } elseif ('lead' === $context['rel_type']) {
            $tags['{lead_name}'] = $context['display_name'];
        }

        $CI->db->select('subject');
        $CI->db->where('id', (int) $mail_id);
        $subject = $CI->db->get(db_prefix() . 'mail_' . $type)->row();

        if ($subject) {
            $tags['{email_subject}'] = $subject->subject;
        }
    }

    return str_replace(array_keys($tags), array_values($tags), (string) $content);
}

/* -------------------------------------------------------------------------
 * TIER 2.8 - Log to lead timeline
 * ---------------------------------------------------------------------- */

/**
 * Write a linked email onto the lead's native activity feed.
 *
 * Scoped to leads: lead_activity_log is a real chronological feed, whereas the
 * customer equivalent is not.
 *
 * @param int    $lead_id
 * @param string $subject
 * @param string $direction 'in' or 'out'
 *
 * @return bool
 */
function mailbox_log_to_lead_timeline($lead_id, $subject, $direction = 'in')
{
    $CI = &get_instance();

    $table = db_prefix() . 'lead_activity_log';

    if (empty($lead_id) || !$CI->db->table_exists($table)) {
        return false;
    }

    $description = ('out' === $direction)
        ? 'Email sent: ' . $subject
        : 'Email received: ' . $subject;

    $staff_id = get_staff_user_id();

    return (bool) $CI->db->insert($table, [
        'leadid'      => (int) $lead_id,
        'description' => $description,
        'date'        => date('Y-m-d H:i:s'),
        'staffid'     => $staff_id ?: 0,
        'full_name'   => $staff_id ? get_staff_full_name($staff_id) : 'Mailbox',
        'custom_data' => '',
    ]);
}

/* -------------------------------------------------------------------------
 * TIER 2.5 - Email to estimate / invoice / proposal
 * ---------------------------------------------------------------------- */

/**
 * Prefilled Perfex URLs for creating a document from a linked email.
 *
 * Perfex owns the document; the module only supplies the trigger and the
 * customer context, so there is nothing to keep in sync.
 *
 * @param int    $mail_id
 * @param string $type
 *
 * @return array
 */
function mailbox_document_actions($mail_id, $type = 'inbox')
{
    $context = mailbox_sender_context($mail_id, $type);

    $actions = [
        'rel_type' => $context['rel_type'],
        'rel_id'   => $context['rel_id'],
        'estimate' => '',
        'invoice'  => '',
        'proposal' => '',
    ];

    if ('customer' === $context['rel_type'] && $context['rel_id']) {
        $actions['estimate'] = admin_url('estimates/estimate?customer_id=' . (int) $context['rel_id']);
        $actions['invoice']  = admin_url('invoices/invoice?customer_id=' . (int) $context['rel_id']);
        $actions['proposal'] = admin_url('proposals/proposal?rel_id=' . (int) $context['rel_id'] . '&rel_type=customer');
    } elseif ('lead' === $context['rel_type'] && $context['rel_id']) {
        $actions['proposal'] = admin_url('proposals/proposal?rel_id=' . (int) $context['rel_id'] . '&rel_type=lead');
    }

    return $actions;
}

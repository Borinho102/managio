<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Get staff id by email.
 *
 * @param string $email
 *
 * @return string staff id
 */
function get_staff_id_by_email($email)
{
    $CI = &get_instance();

    $staff = $CI->app_object_cache->get('staff-id-by-email-'.$email);

    if (!$staff) {
        $CI->db->where('email', $email);
        $staff = $CI->db->select('staffid')->from(db_prefix().'staff')->get()->row();
        $CI->app_object_cache->add('staff-id-by-email-'.$email, $staff);
    }

    return $staff ? $staff->staffid : 0;
}

/**
 * Format date for mailbox list view (Gmail-style)
 * - Today: Show only time (15:27)
 * - Last 7 days: Show day name (Tue, Wed)
 * - Older: Show short date (19/01, 18/01)
 * - Same year: Don't show year
 * - Different year: Show year (19/01/2025)
 *
 * @param string $datetime MySQL datetime string (2026-01-19 15:27:15)
 * @return string Formatted date
 */
function format_mailbox_date($datetime)
{
    if (empty($datetime) || $datetime == '0000-00-00 00:00:00') {
        return '-';
    }
    
    $date = strtotime($datetime);
    $now = time();
    $diff = $now - $date;
    
    // Today: Show only time (e.g., "15:27")
    if (date('Y-m-d', $date) == date('Y-m-d', $now)) {
        return date('H:i', $date);
    }
    
    // Yesterday: Show "Yesterday"
    $yesterday = strtotime('-1 day', $now);
    if (date('Y-m-d', $date) == date('Y-m-d', $yesterday)) {
        return 'Yesterday';
    }
    
    // Last 7 days: Show day name (e.g., "Mon", "Tue")
    if ($diff < 7 * 24 * 60 * 60) {
        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        return $days[date('w', $date)];
    }
    
    // Same year: Show short date without year (e.g., "19/01")
    if (date('Y', $date) == date('Y', $now)) {
        return date('d/m', $date);
    }
    
    // Different year: Show full short date with year (e.g., "19/01/2025")
    return date('d/m/Y', $date);
}

/**
 * Check if an attachment is an image (for opening in lightbox).
 *
 * @param array $attachment Must have 'file_name' and optionally 'file_type'
 * @return bool
 */
function is_mailbox_attachment_image($attachment)
{
    if (empty($attachment) || !is_array($attachment)) {
        return false;
    }
    if (isset($attachment['file_type']) && !empty($attachment['file_type']) && strpos($attachment['file_type'], 'image/') === 0) {
        return true;
    }
    $ext = isset($attachment['file_name']) ? strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION)) : '';
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true);
}

/**
 * Check if an attachment is a PDF (for opening in lightbox iframe).
 *
 * @param array $attachment Must have 'file_name' and optionally 'file_type'
 * @return bool
 */
function is_mailbox_attachment_pdf($attachment)
{
    if (empty($attachment) || !is_array($attachment)) {
        return false;
    }
    if (isset($attachment['file_type']) && !empty($attachment['file_type']) && (strpos($attachment['file_type'], 'application/pdf') === 0 || $attachment['file_type'] === 'application/pdf')) {
        return true;
    }
    $ext = isset($attachment['file_name']) ? strtolower(pathinfo($attachment['file_name'], PATHINFO_EXTENSION)) : '';
    return $ext === 'pdf';
}

/**
 * Generate thread ID for email threading
 *
 * @param string $messageId
 * @param string $inReplyTo
 * @param string $references
 * @param string $subject
 * @param int $staffId
 * @return string
 */
function generate_thread_id($messageId, $inReplyTo, $references, $subject, $staffId)
{
    $CI = &get_instance();
    
    // If we have in_reply_to or references, use them to find the parent thread
    if (!empty($inReplyTo)) {
        // Find parent email by message_id
        $CI->db->where('message_id', $inReplyTo);
        $CI->db->where('to_staff_id', $staffId);
        $parent = $CI->db->get(db_prefix() . 'mail_inbox')->row();
        if ($parent && !empty($parent->thread_id)) {
            return $parent->thread_id;
        }
    }
    
    // Check references for thread
    if (!empty($references)) {
        $refIds = explode(' ', trim($references));
        foreach ($refIds as $refId) {
            $refId = trim($refId);
            if (empty($refId)) continue;
            
            $CI->db->where('message_id', $refId);
            $CI->db->where('to_staff_id', $staffId);
            $parent = $CI->db->get(db_prefix() . 'mail_inbox')->row();
            if ($parent && !empty($parent->thread_id)) {
                return $parent->thread_id;
            }
        }
    }
    
    // If this is a reply, try to find thread by normalized subject
    $normalized_subject = normalize_email_subject($subject);
    if (!empty($normalized_subject)) {
        $CI->db->where('to_staff_id', $staffId);
        $CI->db->like('subject', $normalized_subject, 'after');
        $CI->db->or_like('subject', 'Re: ' . $normalized_subject, 'after');
        $CI->db->or_like('subject', 'RE: ' . $normalized_subject, 'after');
        $existing = $CI->db->get(db_prefix() . 'mail_inbox')->row();
        if ($existing && !empty($existing->thread_id)) {
            return $existing->thread_id;
        }
    }
    
    // Generate new thread ID based on message_id or normalized subject
    if (!empty($messageId)) {
        return md5($messageId . $staffId);
    }
    
    return md5($normalized_subject . $staffId);
}

/**
 * Normalize email subject for threading
 *
 * @param string $subject
 * @return string
 */
function normalize_email_subject($subject)
{
    // Remove Re:, Fwd:, Fw: prefixes and normalize whitespace
    $normalized = preg_replace('/^(re|fwd?|fw):\s*/i', '', $subject);
    $normalized = trim($normalized);
    return strtolower($normalized);
}

/**
 * Get staff email by id.
 *
 * @param string $email
 *
 * @return string staff id
 */
function get_staff_email_by_id($id)
{
    $CI = &get_instance();

    $staff = $CI->app_object_cache->get('staff-email-by-id-'.$id);

    if (!$staff) {
        $CI->db->where('staffid', $id);
        $staff = $CI->db->select('email')->from(db_prefix().'staff')->get()->row();
        $CI->app_object_cache->add('staff-email-by-id-'.$id, $staff);
    }

    return $staff ? $staff->email : '';
}

/**
 * Encrypt mail password for secure storage
 *
 * @param string $password
 *
 * @return string encrypted password
 */
function encrypt_mail_password($password)
{
    if (empty($password)) {
        return '';
    }

    $key = get_option('mailbox_encryption_key');
    if (empty($key)) {
        // Generate key if not exists
        $key = bin2hex(random_bytes(32));
        add_option('mailbox_encryption_key', $key);
    }

    $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('AES-256-CBC'));
    $encrypted = openssl_encrypt($password, 'AES-256-CBC', hex2bin($key), 0, $iv);
    
    return base64_encode($encrypted . '::' . bin2hex($iv));
}

/**
 * Decrypt mail password
 *
 * @param string $encrypted
 *
 * @return string decrypted password
 */
function decrypt_mail_password($encrypted)
{
    if (empty($encrypted)) {
        return '';
    }

    $key = get_option('mailbox_encryption_key');
    if (empty($key)) {
        // Backward compatibility: if no key exists, assume it's plain text
        return $encrypted;
    }

    try {
        $data = base64_decode($encrypted);
        
        // Check if :: exists in decoded data (our encryption format)
        if (strpos($data, '::') === false) {
            // Backward compatibility: old format or plain text
            return $encrypted;
        }
        
        list($encrypted_data, $iv_hex) = explode('::', $data, 2);
        $iv = hex2bin($iv_hex);
        $decrypted = openssl_decrypt($encrypted_data, 'AES-256-CBC', hex2bin($key), 0, $iv);
        
        if ($decrypted === false) {
            // Decryption failed, return original
            return $encrypted;
        }
        
        return $decrypted;
    } catch (Exception $e) {
        // If decryption fails, return original (might be plain text)
        return $encrypted;
    } catch (Throwable $e) {
        return $encrypted;
    }
}

/**
 * Check for outbox attachment after inserting outbox to database.
 *
 * @param mixed $outbox_id
 *
 * @return mixed false if no attachment || array uploaded attachments
 */
/**
 * Extensions that must never be written to the uploads folder, whatever the
 * mail server sent or what 'allowed_files' happens to be set to.
 *
 * Inbound mail is attacker controlled: anyone can email a .phtml file. A full
 * allowlist is deliberately NOT applied to inbound attachments, because that
 * would silently drop legitimate business files and generate support tickets.
 * This deny list plus authenticated, forced-download serving is what closes
 * the execution and same-origin scripting holes.
 *
 * @return array
 */
function mailbox_blocked_attachment_extensions()
{
    return [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht', 'phtm',
        'phtml', 'phar', 'inc', 'shtml', 'shtm', 'cgi', 'pl', 'py', 'rb',
        'jsp', 'jspx', 'asp', 'aspx', 'ashx', 'asmx', 'cfm', 'htaccess',
        'htpasswd', 'ini', 'so', 'dll',
    ];
}

/**
 * Whether a filename carries an extension that must not be stored.
 *
 * @param string $filename
 *
 * @return bool
 */
function mailbox_is_blocked_attachment($filename)
{
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    if ('' === $extension) {
        return false;
    }

    return in_array($extension, mailbox_blocked_attachment_extensions(), true);
}

/**
 * Drop server-side execution and directory listing inside an uploads folder.
 *
 * Written on every attachment save so existing installs get protected on their
 * next sync without needing to re-run the installer.
 *
 * @param string $path
 *
 * @return void
 */
function mailbox_protect_upload_path($path)
{
    $path = rtrim($path, '/\\') . '/';

    if (!is_dir($path)) {
        return;
    }

    if (!file_exists($path . '.htaccess')) {
        @file_put_contents($path . '.htaccess', implode(PHP_EOL, [
            '# Mailbox module - uploads must never execute or render inline.',
            'Options -Indexes -ExecCGI',
            'AddType text/plain .php .php3 .php4 .php5 .php7 .php8 .phtml .phar .pl .py .jsp .asp .aspx .shtml',
            '<IfModule mod_php.c>',
            '  php_flag engine off',
            '</IfModule>',
            '<IfModule mod_php7.c>',
            '  php_flag engine off',
            '</IfModule>',
            '<IfModule mod_php8.c>',
            '  php_flag engine off',
            '</IfModule>',
            '<IfModule mod_headers.c>',
            '  Header set X-Content-Type-Options "nosniff"',
            '  Header set Content-Disposition "attachment"',
            '</IfModule>',
            '# Files are served through admin/mailbox/attachment, not directly.',
            '<IfModule mod_authz_core.c>',
            '  Require all denied',
            '</IfModule>',
            '<IfModule !mod_authz_core.c>',
            '  Order allow,deny',
            '  Deny from all',
            '</IfModule>',
        ]), LOCK_EX);
    }

    if (!file_exists($path . 'web.config')) {
        @file_put_contents($path . 'web.config', implode(PHP_EOL, [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<configuration>',
            '  <system.webServer>',
            '    <handlers accessPolicy="Read" />',
            '    <security>',
            '      <requestFiltering>',
            '        <hiddenSegments><add segment="." /></hiddenSegments>',
            '      </requestFiltering>',
            '    </security>',
            '    <authorization>',
            '      <deny users="*" />',
            '    </authorization>',
            '  </system.webServer>',
            '</configuration>',
        ]), LOCK_EX);
    }

    if (!file_exists($path . 'index.html')) {
        @file_put_contents($path . 'index.html', '', LOCK_EX);
    }
}

function handle_mail_attachments($mail_id, $type = 'inbox', $index_name = 'attachments', $method='move')
{
    $path           = MAILBOX_MODULE_UPLOAD_FOLDER.'/'.$type.'/'.$mail_id.'/';

    $uploaded_files = [];

    if (isset($_FILES[$index_name])) {
        _file_attachments_index_fix($index_name);

        for ($i = 0; $i < count($_FILES[$index_name]['name']); ++$i) {
            hooks()->do_action('before_upload_outbox_attachment', $mail_id);
            if ($i <= 100) {
                // Get the temp file path
                $tmpFilePath = $_FILES[$index_name]['tmp_name'][$i];
                // Make sure we have a filepath
                if (!empty($tmpFilePath) && '' != $tmpFilePath) {
                    // Getting file extension
                    $extension          = strtolower(pathinfo($_FILES[$index_name]['name'][$i], PATHINFO_EXTENSION));
                    $allowed_extensions = explode(',', get_option('allowed_files'));
                    $allowed_extensions = array_map('trim', $allowed_extensions);
                    // Check for all cases if this extension is allowed
                    if (!in_array('.'.$extension, $allowed_extensions)) {
                        continue;
                    }
                    // Belt and braces: the outbox already enforces the
                    // 'allowed_files' allowlist above, but never let an
                    // executable extension through even if it is allowlisted.
                    if (mailbox_is_blocked_attachment($_FILES[$index_name]['name'][$i])) {
                        continue;
                    }
                    _maybe_create_upload_path($path);
                    mailbox_protect_upload_path($path);
                    $filename    = unique_filename($path, $_FILES[$index_name]['name'][$i]);
                    $filename    = str_replace(' ', '_', $filename);
                    $newFilePath = $path.$filename;
                    // Upload the file into the temp dir
                    if ('copy' == $method) {
                        if (copy($tmpFilePath, $newFilePath)) {
                            array_push($uploaded_files, [
                                    'file_name'  => $filename,
                                    'file_type'  => $_FILES[$index_name]['type'][$i],
                                    ]);
                        }
                    } else {
                        if (move_uploaded_file($tmpFilePath, $newFilePath)) {
                            array_push($uploaded_files, [
                                    'file_name'  => $filename,
                                    'file_type'  => $_FILES[$index_name]['type'][$i],
                                    ]);
                        }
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

/**
 * text limiter.
 *
 * @param string $str
 * @param int    $limit
 * @param string $end_char
 *
 * @return string
 */
function text_limiter($str, $limit = 100, $end_char = '&#8230;')
{
    if ('' === trim($str)) {
        return $str;
    }

    preg_match('/^\s*+(?:\S++\s*+){1,'.(int) $limit.'}/', $str, $matches);

    if (strlen($str) === strlen($matches[0])) {
        $end_char = '';
    }

    return rtrim($matches[0]).$end_char;
}

/**
 * Check whether column exists in a table
 * Custom function because Codeigniter is caching the tables and this is causing issues in migrations.
 *
 * @param string $column column name to check
 * @param string $table  table name to check
 *
 * @return bool
 */
function column_exists($column, $table)
{
    if (!startsWith($table, db_prefix())) {
        $table = db_prefix().$table;
    }

    // $column is escaped rather than concatenated raw. Callers pass literals
    // today, but this is one wiring change away from being injectable.
    $db     = get_instance()->db;
    $result = $db->query('SHOW COLUMNS FROM '.$db->escape_identifiers($table).' LIKE '.$db->escape($column).';')->row();

    return (bool) $result;
}

/**
 * Auto-link an inbound email to the customer or lead it came from.
 *
 * The module's headline selling point is the CRM bridge, but linking was 100%
 * manual: scan_email_server only ever resolved a staff id for routing, so at
 * real volume nobody kept up and the bridge mostly never happened.
 *
 * Deliberately conservative: only an exact, single, active match links
 * automatically. Anything ambiguous is left alone for the user to file by hand,
 * because a wrong auto-link is worse than none.
 *
 * @param int    $mail_id
 * @param string $from_email
 * @param string $type
 *
 * @return array|null ['rel_type' => 'customer'|'lead', 'rel_id' => int]
 */
function mailbox_auto_link_inbound($mail_id, $from_email, $type = 'inbox')
{
    if (empty($mail_id) || empty($from_email)) {
        return null;
    }

    // Opt-out switch; absent option behaves as enabled.
    $enabled = get_option('mailbox_auto_link_crm');
    if ('0' === (string) $enabled) {
        return null;
    }

    $type  = in_array($type, ['inbox', 'outbox'], true) ? $type : 'inbox';
    $email = trim($from_email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    $CI = &get_instance();

    // 1. Contact on a customer record. Exactly one active match, or skip.
    $CI->db->select('id, userid');
    $CI->db->where('email', $email);
    if ($CI->db->field_exists('active', db_prefix() . 'contacts')) {
        $CI->db->where('active', 1);
    }
    $contacts = $CI->db->get(db_prefix() . 'contacts')->result_array();

    if (1 === count($contacts) && !empty($contacts[0]['userid'])) {
        $client_id = (int) $contacts[0]['userid'];

        if ($CI->db->table_exists(db_prefix() . 'mail_clients')) {
            $CI->db->where($type . '_id', $mail_id);
            $CI->db->where('client_id', $client_id);
            $exists = $CI->db->count_all_results(db_prefix() . 'mail_clients');

            if (0 === (int) $exists) {
                $CI->db->insert(db_prefix() . 'mail_clients', [
                    $type . '_id' => $mail_id,
                    'client_id'   => $client_id,
                ]);

                if (function_exists('mailbox_get_client_companies')) {
                    $CI->db->where('id', $mail_id);
                    $CI->db->update(db_prefix() . 'mail_' . $type, [
                        'assigned_clients' => mailbox_get_client_companies($mail_id, $type),
                    ]);
                }
            }
        }

        return ['rel_type' => 'customer', 'rel_id' => $client_id];
    }

    // 2. Otherwise a lead. Same single-exact-match rule, excluding lost/junk.
    $CI->db->select('id');
    $CI->db->where('email', $email);
    if ($CI->db->field_exists('lost', db_prefix() . 'leads')) {
        $CI->db->where('lost', 0);
    }
    if ($CI->db->field_exists('junk', db_prefix() . 'leads')) {
        $CI->db->where('junk', 0);
    }
    $leads = $CI->db->get(db_prefix() . 'leads')->result_array();

    if (1 === count($leads)) {
        $lead_id = (int) $leads[0]['id'];

        // inbox_id is added by install.php on activation rather than by a
        // numbered migration, so it can legitimately be missing.
        if ($CI->db->table_exists(db_prefix() . 'mail_conversation')
            && $CI->db->field_exists($type . '_id', db_prefix() . 'mail_conversation')) {
            $CI->db->where($type . '_id', $mail_id);
            $CI->db->where('lead_id', $lead_id);
            $exists = $CI->db->count_all_results(db_prefix() . 'mail_conversation');

            if (0 === (int) $exists) {
                $CI->db->insert(db_prefix() . 'mail_conversation', [
                    $type . '_id' => $mail_id,
                    'lead_id'     => $lead_id,
                ]);
            }
        }

        return ['rel_type' => 'lead', 'rel_id' => $lead_id];
    }

    return null;
}

/**
 * Elements an email body may keep.
 *
 * @return array
 */
function mailbox_allowed_email_tags()
{
    return [
        'a', 'abbr', 'address', 'b', 'big', 'blockquote', 'br', 'caption', 'center',
        'cite', 'code', 'col', 'colgroup', 'dd', 'del', 'div', 'dl', 'dt', 'em',
        'figcaption', 'figure', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr',
        'i', 'img', 'ins', 'label', 'legend', 'li', 'mark', 'ol', 'p', 'pre', 'q',
        's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table',
        'tbody', 'td', 'tfoot', 'th', 'thead', 'time', 'tr', 'tt', 'u', 'ul', 'wbr',
    ];
}

/**
 * Elements dropped together with everything inside them. Anything else that is
 * not allowed is unwrapped instead, so its text survives.
 *
 * @return array
 */
function mailbox_stripped_email_tags()
{
    return [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'option', 'textarea',
        'svg', 'math', 'link', 'meta', 'base', 'noscript', 'template', 'audio',
        'video', 'source', 'track', 'canvas', 'map', 'area', 'portal',
    ];
}

/**
 * Attributes an allowed element may keep.
 *
 * @return array
 */
function mailbox_allowed_email_attributes()
{
    return [
        'href', 'src', 'alt', 'title', 'width', 'height', 'align', 'valign',
        'border', 'cellpadding', 'cellspacing', 'colspan', 'rowspan', 'style',
        'class', 'color', 'face', 'size', 'bgcolor', 'background', 'dir', 'lang',
        'target', 'datetime', 'start', 'type', 'nowrap',
    ];
}

/**
 * Whether a href/src value is safe to keep.
 *
 * Entities and embedded whitespace are decoded first, so "javascript&#58;" and
 * "java\nscript:" are both caught - the two bypasses the old literal
 * "javascript:" regex missed.
 *
 * @param string $url
 * @param string $context 'href' or 'src'
 *
 * @return bool
 */
function mailbox_is_safe_email_url($url, $context = 'href')
{
    $value = html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/[\s\x00-\x1F\x7F]+/u', '', $value);

    if (null === $value || '' === $value) {
        return false;
    }

    // Inline images are common in real mail; other data: URIs are not.
    if (preg_match('#^data:image/(png|jpe?g|gif|webp|bmp);base64,#i', $value)) {
        return 'src' === $context;
    }

    if (preg_match('/^(https?|mailto|tel|cid|ftp):/i', $value)) {
        return true;
    }

    // No scheme at all - a relative or anchor link.
    return !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $value);
}

/**
 * Whether an inline style declaration contains an active-content token.
 *
 * @param string $style
 *
 * @return bool
 */
function mailbox_style_is_dangerous($style)
{
    $value = html_entity_decode((string) $style, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = strtolower(preg_replace('/[\s\x00-\x1F\x7F]+/u', '', $value));

    foreach (['expression(', 'javascript:', 'vbscript:', 'behavior:', '-moz-binding', '@import', 'url(data:text', 'url(javascript'] as $token) {
        if (false !== strpos($value, $token)) {
            return true;
        }
    }

    return false;
}

/**
 * Sanitise a remote email body with a tag/attribute allowlist.
 *
 * Replaces the previous denylist, which stripped only <script>, <iframe>, on*=
 * and the literal "javascript:" and was therefore bypassed by, among others:
 *   <object data="data:text/html;base64,...">
 *   <a href="javascript&#58;alert(1)">
 *   <form>, <base href>, <meta http-equiv=refresh>, <svg>, <link>
 *
 * Applied both at import and at render time, so mail already stored by an
 * earlier version is sanitised too.
 *
 * @param string $html
 *
 * @return string
 */
function mailbox_sanitize_email_html($html)
{
    $html = (string) $html;

    if ('' === trim($html)) {
        return '';
    }

    // Very old PHP builds without ext-dom: fall back to a conservative strip.
    if (!class_exists('DOMDocument')) {
        $fallback = strip_tags($html, '<a><b><br><blockquote><div><em><h1><h2><h3><h4><h5><h6><hr><i><li><ol><p><pre><span><strong><table><tbody><td><th><thead><tr><u><ul>');

        return preg_replace('/\s(on\w+|href|src|style)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $fallback);
    }

    $allowed_tags     = array_flip(mailbox_allowed_email_tags());
    $stripped_tags    = array_flip(mailbox_stripped_email_tags());
    $allowed_attrs    = array_flip(mailbox_allowed_email_attributes());

    $dom      = new DOMDocument();
    $previous = libxml_use_internal_errors(true);

    $loaded = $dom->loadHTML(
        '<?xml encoding="utf-8" ?><div id="mailbox-sanitize-root">'.$html.'</div>',
        LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );

    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded) {
        return '';
    }

    $xpath = new DOMXPath($dom);

    // Comments can carry IE conditional markup; processing instructions are
    // an artefact of the encoding hint above.
    foreach (iterator_to_array($xpath->query('//comment() | //processing-instruction()')) as $node) {
        if ($node->parentNode) {
            $node->parentNode->removeChild($node);
        }
    }

    foreach (iterator_to_array($dom->getElementsByTagName('*')) as $node) {
        $name = strtolower($node->nodeName);

        if ('div' === $name && 'mailbox-sanitize-root' === $node->getAttribute('id')) {
            continue;
        }

        if (!isset($allowed_tags[$name])) {
            if (!$node->parentNode) {
                continue;
            }
            if (isset($stripped_tags[$name])) {
                $node->parentNode->removeChild($node);
            } else {
                // Unknown but inert: keep the text, drop the wrapper.
                while ($node->firstChild) {
                    $node->parentNode->insertBefore($node->firstChild, $node);
                }
                $node->parentNode->removeChild($node);
            }
            continue;
        }

        foreach (iterator_to_array($node->attributes) as $attribute) {
            $attr_name  = strtolower($attribute->nodeName);
            $attr_value = $attribute->nodeValue;

            if (0 === strpos($attr_name, 'on') || !isset($allowed_attrs[$attr_name])) {
                $node->removeAttribute($attribute->nodeName);
                continue;
            }

            if (in_array($attr_name, ['href', 'src', 'background'], true)
                && !mailbox_is_safe_email_url($attr_value, 'href' === $attr_name ? 'href' : 'src')) {
                $node->removeAttribute($attribute->nodeName);
                continue;
            }

            if ('style' === $attr_name && mailbox_style_is_dangerous($attr_value)) {
                $node->removeAttribute($attribute->nodeName);
            }
        }

        if ('a' === $name && $node->hasAttribute('href')) {
            $node->setAttribute('target', '_blank');
            $node->setAttribute('rel', 'noopener noreferrer nofollow');
        }
    }

    $root = $xpath->query('//div[@id="mailbox-sanitize-root"]')->item(0);

    if (!$root) {
        return '';
    }

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $dom->saveHTML($child);
    }

    return $out;
}

/**
 * Reduce an HTML mail body to indexable prose.
 *
 * Feeds mail_inbox.body_plain, which the FULLTEXT index covers. Indexing the
 * raw body would index markup - "div", "span", style declarations and base64
 * inline images - which bloats the index and produces nonsense matches.
 *
 * @param string $html
 *
 * @return string
 */
function mailbox_html_to_plain_text($html)
{
    $text = (string) $html;

    if ('' === trim($text)) {
        return '';
    }

    // Drop script/style bodies outright, then any inline data: payloads, which
    // are megabytes of base64 that must never reach the index.
    $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $text);
    $text = preg_replace('/\bdata:[a-z0-9\/+.\-]+;base64,[a-zA-Z0-9\/+=]+/i', ' ', $text);

    // Keep block boundaries as whitespace so words do not run together.
    $text = preg_replace('/<(br|\/p|\/div|\/tr|\/li|\/h[1-6])\s*[^>]*>/i', ' ', $text);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);

    $text = trim((string) $text);

    // MEDIUMTEXT holds far more, but an index over entire quoted threads is
    // wasted space - the useful signal is at the top of the message.
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, 65535);
    }

    return substr($text, 0, 65535);
}

/**
 * Whether the FULLTEXT search index is present and usable.
 *
 * Cached per request. When absent (older MySQL, or the ALTER failed during
 * migration) callers fall back to LIKE so search still works, just slower.
 *
 * @return bool
 */
function mailbox_has_fulltext_search()
{
    static $available = null;

    if (null !== $available) {
        return $available;
    }

    $CI    = &get_instance();
    $table = db_prefix() . 'mail_inbox';

    if (!$CI->db->field_exists('body_plain', $table)) {
        $available = false;

        return $available;
    }

    $query     = $CI->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $CI->db->escape('idx_ft_search'));
    $available = (bool) ($query && $query->num_rows() > 0);

    return $available;
}

/**
 * Build the WHERE fragment for a free-text mail search.
 *
 * Uses FULLTEXT in boolean mode when the index exists, otherwise the previous
 * LIKE behaviour. Returns a full SQL condition string, already escaped, ready
 * to push onto the datatable $where array.
 *
 * @param string $needle
 * @param string $table  fully prefixed table name
 *
 * @return string
 */
function mailbox_search_condition($needle, $table)
{
    $CI     = &get_instance();
    $needle = trim((string) $needle);

    if ('' === $needle) {
        return '';
    }

    if (mailbox_has_fulltext_search()) {
        // Boolean mode: require every term, allow prefix matching on the last
        // one so the search feels incremental as the user types.
        $terms = preg_split('/\s+/u', $needle);
        $parts = [];

        foreach ($terms as $term) {
            // Strip operators the user did not intend to type.
            $term = preg_replace('/[+\-><\(\)~*"@]+/', '', $term);

            if ('' === $term) {
                continue;
            }

            $parts[] = '+' . $term . '*';
        }

        if (!empty($parts)) {
            return ' AND MATCH(' . $table . '.subject, ' . $table . '.body_plain) AGAINST ('
                . $CI->db->escape(implode(' ', $parts)) . ' IN BOOLEAN MODE)';
        }
    }

    // Fallback: the original leading-wildcard LIKE.
    $escaped = $CI->db->escape_like_str($needle);

    return " AND (LOWER(" . $table . ".subject) LIKE '%" . strtolower($escaped) . "%'"
        . " OR LOWER(" . $table . ".body) LIKE '%" . strtolower($escaped) . "%')";
}

/**
 * prepare imap email body html.
 *
 * @param string $body
 * @param int|null $staff_id Optional staff ID to check per-staff HTML preference
 *
 * @return string
 */
function prepare_imap_email_body_html($body, $staff_id = null)
{
    if (empty($body)) {
        return '';
    }
    
    // Trim message
    $body = trim($body);
    
    // Check if HTML is enabled (per-staff preference)
    $html_enabled = true; // Default to enabled
    if ($staff_id !== null) {
        $CI = &get_instance();
        $CI->db->select('enable_html');
        $CI->db->from(db_prefix() . 'staff');
        $CI->db->where('staffid', $staff_id);
        $staff_setting = $CI->db->get()->row();
        $html_enabled = isset($staff_setting->enable_html) && ($staff_setting->enable_html == 1);
    }
    
    if ($html_enabled) {
        // HTML is enabled - keep the structure, but through a tag/attribute
        // allowlist rather than the previous denylist, which <object>,
        // entity-encoded "javascript&#58;", <form>, <base> and <svg> all walked
        // straight past.
        $body = mailbox_sanitize_email_html($body);
    } else {
        // HTML is disabled - strip all HTML tags and convert to plain text
        $body = str_replace('&nbsp;', ' ', $body);
        
        // Remove style tags and their content (CSS)
        $body = preg_replace('/<style\b[^<]*(?:(?!<\/style>)<[^<]*)*<\/style>/is', '', $body);
        
        // Strip unwanted tags while allowing specific safe tags
        // We are only allowing a limited set of tags to prevent XSS attacks
        $allowed_tags = '<br><a><p><b><i><u><strong><em><ul><ol><li><blockquote><span><div><hr>';
        $body = strip_tags($body, $allowed_tags);

        // Remove dangerous inline event handlers or scripts
        $body = preg_replace('/<[^>]+(on\w+|javascript:|data:|<script|<iframe)[^>]*>/i', '', $body);
        
        // Remove any remaining style attributes
        $body = preg_replace('/\s*style\s*=\s*["\'][^"\']*["\']/i', '', $body);

        // Normalize new lines (convert them to <br> tags)
        $body = preg_replace("/[\r\n]+/", "\n", $body);
        $body = preg_replace('/\n(\s*\n)+/', '<br />', $body);
        $body = preg_replace('/\n/', '<br>', $body);
    }

    return $body;
}

/**
 * Process email rules for a newly inserted email
 *
 * @param int $email_id
 * @param array $email_data (from, subject, body, to, etc.)
 * @param int $staff_id
 * @return void
 */
/**
 * Process mailbox rules for a newly received email
 * This is the main function that should be called after an email is inserted
 *
 * @param int $email_id
 * @param int $staff_id
 * @param string $type ('inbox' or 'outbox')
 * @return void
 */
function process_mailbox_rules($email_id, $staff_id, $type = 'inbox')
{
    $CI = &get_instance();
    
    // Check if rules table exists
    if (!$CI->db->table_exists(db_prefix() . 'mail_rules')) {
        return;
    }
    
    // Load mailbox model if not already loaded
    if (!isset($CI->mailbox_model)) {
        $CI->load->model('mailbox_model');
    }
    
    // Get enabled rules for this staff member
    $rules = $CI->mailbox_model->get_rules($staff_id);
    if (empty($rules)) {
        return;
    }
    
    // Filter only enabled rules
    $enabled_rules = array_filter($rules, function($rule) {
        return isset($rule['enabled']) && $rule['enabled'] == 1;
    });
    
    if (empty($enabled_rules)) {
        return;
    }
    
    // Get email data.
    // Runs from the cron/IMAP import where no staff is logged in, so the owner
    // is passed explicitly instead of relying on the session.
    $email = $CI->mailbox_model->get($email_id, $type, $staff_id);
    if (!$email) {
        log_activity('Email not found for rule processing. ID: ' . $email_id . ', Type: ' . $type, null);
        return;
    }
    
    // Processing rules (log removed to minimize activity log noise)
    
    // Process each rule
    foreach ($enabled_rules as $rule) {
        $conditions = json_decode($rule['conditions'], true);
        $actions = json_decode($rule['actions'], true);
        
        if (empty($conditions) || empty($actions)) {
            continue;
        }
        
        // Check if all conditions match
        $match = true;
        foreach ($conditions as $condition) {
            $field = isset($condition['field']) ? $condition['field'] : '';
            $operator = isset($condition['operator']) ? $condition['operator'] : '';
            $value = isset($condition['value']) ? strtolower(trim($condition['value'])) : '';
            
            if (empty($field) || empty($operator) || empty($value)) {
                $match = false;
                break;
            }
            
            // Get email field value
            $email_field_value = '';
            switch ($field) {
                case 'from':
                    $email_field_value = strtolower(isset($email->from_email) ? $email->from_email : (isset($email->sender_name) ? $email->sender_name : ''));
                    break;
                case 'subject':
                    $email_field_value = strtolower(isset($email->subject) ? $email->subject : '');
                    break;
                case 'body':
                    $email_field_value = strtolower(isset($email->body) ? strip_tags($email->body) : '');
                    break;
                case 'to':
                    $email_field_value = strtolower(isset($email->to) ? $email->to : '');
                    break;
            }
            
            // Check condition
            $condition_met = false;
            switch ($operator) {
                case 'contains':
                    $condition_met = (strpos($email_field_value, $value) !== false);
                    break;
                case 'not_contains':
                    $condition_met = (strpos($email_field_value, $value) === false);
                    break;
                case 'equals':
                    $condition_met = ($email_field_value === $value);
                    break;
                case 'starts_with':
                    $condition_met = (strpos($email_field_value, $value) === 0);
                    break;
                case 'ends_with':
                    $condition_met = (substr($email_field_value, -strlen($value)) === $value);
                    break;
            }
            
            if (!$condition_met) {
                $match = false;
                break;
            }
        }
        
        // If all conditions match, execute actions
        if ($match) {
            log_activity('Rule matched: ' . $rule['name'] . ' (Rule ID: ' . $rule['id'] . ') for email ID: ' . $email_id, null);
            
            foreach ($actions as $action) {
                $action_type = isset($action['type']) ? $action['type'] : '';
                $action_value = isset($action['value']) ? $action['value'] : '';
                
                if (empty($action_type)) {
                    continue;
                }
                
                switch ($action_type) {
                    case 'move_to_folder':
                        $update_data = ['folder' => $action_value];
                        if ($action_value === 'archive') {
                            $update_data['archived'] = 1;
                            $update_data['trash'] = 0;
                        } elseif ($action_value === 'trash') {
                            $update_data['trash'] = 1;
                            $update_data['archived'] = 0;
                        } else {
                            $update_data['archived'] = 0;
                            $update_data['trash'] = 0;
                        }
                        
                        // Map system folder to IMAP folder if possible
                        if (function_exists('get_mailbox_folders_to_sync')) {
                            $folders = get_mailbox_folders_to_sync();
                            $imap_folder_map = array_flip($folders);
                            if (isset($imap_folder_map[$action_value])) {
                                $update_data['imap_folder'] = $imap_folder_map[$action_value];
                            }
                        }
                        
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_' . $type, $update_data);
                        log_activity('Action: Moved email ID ' . $email_id . ' to folder: ' . $action_value, null);
                        break;
                        
                    case 'mark_as_read':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_' . $type, ['read' => 1]);
                        log_activity('Action: Marked email ID ' . $email_id . ' as read', null);
                        break;
                        
                    case 'mark_as_important':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_' . $type, ['important' => 1]);
                        log_activity('Action: Marked email ID ' . $email_id . ' as important', null);
                        break;
                        
                    case 'add_tag':
                        if (!empty($action_value)) {
                            $CI->mailbox_model->update_mail_tag($email_id, $action_value, $type);
                            log_activity('Action: Added tag ID ' . $action_value . ' to email ID ' . $email_id, null);
                        }
                        break;
                        
                    case 'delete':
                    case 'delete_email':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_' . $type, ['trash' => 1]);
                        log_activity('Action: Deleted email ID ' . $email_id, null);
                        break;

                    default:
                        // 2.3.0 CRM actions (link_to_client, link_to_lead,
                        // capture_lead, create_task, create_ticket,
                        // assign_to_staff, snooze, star) live in
                        // mailbox_automation_helper.php, so the original actions
                        // above keep their exact behaviour.
                        if (function_exists('mailbox_apply_crm_rule_action')) {
                            mailbox_apply_crm_rule_action($action_type, $action_value, $email_id, $type);
                        }
                        break;
                }
            }
            
            // Stop processing after first matching rule (can be changed to continue)
            break;
        }
    }
}

/**
 * Legacy function name for backward compatibility
 * @deprecated Use process_mailbox_rules() instead
 */
function process_email_rules($email_id, $email_data, $staff_id)
{
    $CI = &get_instance();
    
    // Check if rules table exists
    if (!$CI->db->table_exists(db_prefix() . 'mail_rules')) {
        return;
    }
    
    // Load mailbox model if not already loaded
    if (!isset($CI->mailbox_model)) {
        $CI->load->model('mailbox_model');
    }
    
    // Get enabled rules for this staff member
    $rules = $CI->mailbox_model->get_enabled_rules($staff_id);
    
    if (empty($rules)) {
        return;
    }
    
    // Process each rule in order
    foreach ($rules as $rule) {
        $conditions = json_decode($rule['conditions'], true);
        $actions = json_decode($rule['actions'], true);
        
        if (!is_array($conditions) || !is_array($actions)) {
            continue;
        }
        
        // Check if all conditions match
        $conditions_match = true;
        foreach ($conditions as $condition) {
            if (!isset($condition['field']) || !isset($condition['operator']) || !isset($condition['value'])) {
                $conditions_match = false;
                break;
            }
            
            $field = $condition['field'];
            $operator = $condition['operator'];
            $value = strtolower(trim($condition['value']));
            
            // Get field value from email data
            $field_value = '';
            switch ($field) {
                case 'from':
                    $field_value = strtolower(isset($email_data['from_email']) ? $email_data['from_email'] : (isset($email_data['from']) ? $email_data['from'] : ''));
                    break;
                case 'subject':
                    $field_value = strtolower(isset($email_data['subject']) ? $email_data['subject'] : '');
                    break;
                case 'body':
                    $field_value = strtolower(isset($email_data['body']) ? strip_tags($email_data['body']) : '');
                    break;
                case 'to':
                    $field_value = strtolower(isset($email_data['to']) ? $email_data['to'] : '');
                    break;
            }
            
            // Check condition
            $match = false;
            switch ($operator) {
                case 'contains':
                    $match = strpos($field_value, $value) !== false;
                    break;
                case 'not_contains':
                    $match = strpos($field_value, $value) === false;
                    break;
                case 'equals':
                    $match = $field_value == $value;
                    break;
                case 'starts_with':
                    $match = strpos($field_value, $value) === 0;
                    break;
                case 'ends_with':
                    $match = substr($field_value, -strlen($value)) === $value;
                    break;
            }
            
            if (!$match) {
                $conditions_match = false;
                break;
            }
        }
        
        // If conditions match, execute actions
        if ($conditions_match) {
            foreach ($actions as $action) {
                if (!isset($action['type'])) {
                    continue;
                }
                
                switch ($action['type']) {
                    case 'move_to_folder':
                        $folder = isset($action['value']) ? $action['value'] : '';
                        if ($folder == 'archive') {
                            $CI->db->where('id', $email_id);
                            $CI->db->update(db_prefix() . 'mail_inbox', ['archived' => 1]);
                        } elseif ($folder == 'trash') {
                            $CI->db->where('id', $email_id);
                            $CI->db->update(db_prefix() . 'mail_inbox', ['trash' => 1]);
                        }
                        break;
                    case 'mark_as_read':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_inbox', ['read' => 1]);
                        break;
                    case 'mark_as_important':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_inbox', ['important' => 1]);
                        break;
                    case 'add_tag':
                        $tag_id = isset($action['value']) ? (int)$action['value'] : 0;
                        if ($tag_id > 0) {
                            $CI->db->where('id', $email_id);
                            $CI->db->update(db_prefix() . 'mail_inbox', ['tagid' => $tag_id]);
                        }
                        break;
                    case 'delete':
                        $CI->db->where('id', $email_id);
                        $CI->db->update(db_prefix() . 'mail_inbox', ['trash' => 1]);
                        break;
                }
            }
            
            // Log rule execution
            log_activity('Email rule executed: ' . $rule['name'] . ' (Rule ID: ' . $rule['id'] . ', Email ID: ' . $email_id . ')', null);
            
            // Stop processing further rules if rule matched (optional - can be changed to continue)
            // break; // Uncomment to stop after first matching rule
        }
    }
}

/**
 * Get email attachments.
 *
 * @param int    $mail_id
 * @param string $type
 *
 * @return array
 */
function get_mail_attachment($mail_id, $type='inbox')
{
    $CI = &get_instance();
    $CI->db->where('mail_id', $mail_id);
    $CI->db->where('type', $type);

    return  $CI->db->get(db_prefix().'mail_attachment')->result_array();
}

/**
 * Get email tags.
 *
 * @param int    $active
 * @param string $type
 *
 * @return array
 */
function get_mail_tags($active = true)
{
    $CI = &get_instance();
    if ($active == true) {
        $CI->db->where('active', true);
    } else if ($active == false) {
        $CI->db->where('active', false);
    }

    return  $CI->db->get(db_prefix().'mail_tags')->result_array();
}

/**
 * Get email tags.
 *
 * @param int    $active
 * @param string $type
 *
 * @return array
 */
function get_mail_templates($active = true)
{
    $CI = &get_instance();
    $CI->db->where('language', 'english');
    if ($active == true) {
        $CI->db->where('active', true);
    } else if ($active == false) {
        $CI->db->where('active', false);
    }

    return $CI->db->get(db_prefix().'emailtemplates')->result_array();
}

function mailbox_get_leads($mailbox_id, $type = 'inbox', $is_string = true) {
    $lead_names = [];
    $lead_ids = [];
    $CI = &get_instance();
    $CI->db->where($type . '_id', $mailbox_id);
    $mail_conversations = $CI->db->get(db_prefix().'mail_conversation')->result_array();
    foreach ($mail_conversations as $mail_conversation) {
        $CI->db->where('id', $mail_conversation['lead_id']);
        $lead = $CI->db->get(db_prefix().'leads')->row();
        if ($lead) {
            if (!in_array($lead->name, $lead_names)) {
                $lead_names[] = $lead->name;
            }
            if (!in_array($lead->id, $lead_ids)) {
                $lead_ids[] = $lead->id;
            }
        }
    }
    if ($is_string) {
        return implode(", ", $lead_names);
    }
    return $lead_ids;
}

function mailbox_get_client_companies($mailbox_id, $type = 'inbox', $is_string = true) {
    $client_compaies = [];
    $client_ids = [];
    $CI = &get_instance();
    $CI->db->where($type . '_id', $mailbox_id);
    $mail_clients = $CI->db->get(db_prefix().'mail_clients')->result_array();
    foreach ($mail_clients as $mail_client) {
        $CI->db->where('userid', $mail_client['client_id']);
        $client = $CI->db->get(db_prefix().'clients')->row();
        if ($client) {
            if (!in_array($client->company, $client_compaies)) {
                $client_compaies[] = $client->company;
            }
            if (!in_array($client->userid, $client_ids)) {
                $client_ids[] = $client->userid;
            }
        }
    }
    if ($is_string) {
        return implode(", ", $client_compaies);
    }
    return $client_ids;
}

/**
 * Get folders to sync for multi-folder synchronization.
 * When $staff is provided, per-staff folder settings (e.g. imap_sent_folder) are used; otherwise global options.
 *
 * @param array|null $staff Optional staff row (e.g. from cron loop) for per-staff folder names
 * @return array Array of [imap_folder => system_folder] mappings
 */
function get_mailbox_folders_to_sync($staff = null)
{
    $folders = [];
    
    // Inbox: per-staff imap_folder_scan or global mailbox_folder_scan (same check as other folders: !== '')
    $inbox_folder = 'INBOX';
    if ($staff && isset($staff['imap_folder_scan']) && $staff['imap_folder_scan'] !== '') {
        $inbox_folder = $staff['imap_folder_scan'];
    } else {
        $inbox_folder = get_option('mailbox_folder_scan') ?: 'INBOX';
    }
    $folders[$inbox_folder] = 'inbox';
    
    // Sent: per-staff imap_sent_folder or global mailbox_imap_sent_folder
    $sent_folder = $staff && isset($staff['imap_sent_folder']) && $staff['imap_sent_folder'] !== '' ? $staff['imap_sent_folder'] : get_option('mailbox_imap_sent_folder');
    if (!empty($sent_folder)) {
        $folders[$sent_folder] = 'sent';
    }
    
    $draft_folder = $staff && isset($staff['imap_draft_folder']) && $staff['imap_draft_folder'] !== '' ? $staff['imap_draft_folder'] : get_option('mailbox_imap_draft_folder');
    if (!empty($draft_folder)) {
        $folders[$draft_folder] = 'drafts';
    }
    
    $trash_folder = $staff && isset($staff['imap_trash_folder']) && $staff['imap_trash_folder'] !== '' ? $staff['imap_trash_folder'] : get_option('mailbox_imap_trash_folder');
    if (!empty($trash_folder)) {
        $folders[$trash_folder] = 'trash';
    }
    
    $spam_folder = $staff && isset($staff['imap_spam_folder']) && $staff['imap_spam_folder'] !== '' ? $staff['imap_spam_folder'] : get_option('mailbox_imap_spam_folder');
    if (!empty($spam_folder)) {
        $folders[$spam_folder] = 'spam';
    }
    
    $archive_folder = $staff && isset($staff['imap_archive_folder']) && $staff['imap_archive_folder'] !== '' ? $staff['imap_archive_folder'] : get_option('mailbox_imap_archive_folder');
    if (!empty($archive_folder)) {
        $folders[$archive_folder] = 'archive';
    }
    
    return $folders;
}

/**
 * Normalize a folder-sync fetch mode to one of the two stored values.
 *
 * @param string $sync_mode
 * @return string 'unseen' or 'all'
 */
function mailbox_normalize_sync_mode($sync_mode)
{
    return $sync_mode === 'unseen' ? 'unseen' : 'all';
}

/**
 * Ensure the mail_folder_sync table exists and carries the per-mode schema.
 *
 * Since 2.2.4 checkpoints are tracked per fetch mode ('all' vs 'unseen') so
 * toggling a staff member between "unread only" and "fetch all" cannot skip
 * messages whose UID is below the other mode's already-advanced checkpoint.
 * This also upgrades a legacy table in place (cron can run scan_email_server
 * before the admin visits the panel and triggers migration 224).
 */
function mailbox_ensure_folder_sync_schema()
{
    // Runs twice per folder per staff (get + update) on every cron scan; do the
    // schema probing at most once per request.
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $CI = &get_instance();
    $table = db_prefix() . 'mail_folder_sync';

    if (!$CI->db->table_exists($table)) {
        // A concurrent process may create it first; a failed CREATE is harmless.
        $CI->db->query('CREATE TABLE IF NOT EXISTS `' . $table . '` (
            `id` INT PRIMARY KEY AUTO_INCREMENT,
            `staff_id` INT NOT NULL,
            `folder_name` VARCHAR(100) NOT NULL,
            `sync_mode` VARCHAR(10) NOT NULL DEFAULT \'all\',
            `last_uid` INT DEFAULT 0,
            `uidvalidity` BIGINT DEFAULT 0,
            `last_sync` DATETIME DEFAULT NULL,
            `sync_enabled` TINYINT(1) DEFAULT 1,
            UNIQUE KEY `staff_folder_mode` (`staff_id`, `folder_name`, `sync_mode`),
            INDEX `idx_staff_id` (`staff_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
        $ensured = true;
        return;
    }

    // Existing installs: add the UIDVALIDITY column so a rebuilt mailbox resets
    // its checkpoint instead of silently skipping all new mail forever.
    if (!$CI->db->field_exists('uidvalidity', $table)) {
        $CI->db->query('ALTER TABLE `' . $table . '` ADD COLUMN `uidvalidity` BIGINT DEFAULT 0 AFTER `last_uid`');
    }

    // NOTE: CodeIgniter 3's DB layer does NOT throw exceptions - $CI->db->query()
    // returns false on failure (db_debug off) or halts the request (db_debug on).
    // So we probe real schema state before every DDL and never issue a statement
    // that would error on the common path. field_exists()/list_fields() cache the
    // column list per request and would go stale right after our ALTER, so we read
    // straight from SHOW COLUMNS instead.
    if (!mailbox_folder_sync_has_sync_mode_column($table)) {
        // Legacy schema (pre 2.2.4): one shared checkpoint per staff+folder.
        $added = $CI->db->query('ALTER TABLE `' . $table . '` ADD COLUMN `sync_mode` VARCHAR(10) NOT NULL DEFAULT \'all\' AFTER `folder_name`');

        // Bail (without memoizing) if the column did not actually land, so we do
        // not go on to drop the legacy unique key and leave the table keyless.
        if ($added === false || !mailbox_folder_sync_has_sync_mode_column($table)) {
            return;
        }

        // Attribute each existing checkpoint to the mode the staff member is
        // currently syncing with, so incremental sync continues unchanged and
        // the other mode starts fresh from UID 0 (dedup prevents re-imports).
        $CI->db->query('UPDATE `' . $table . '` fs
            JOIN `' . db_prefix() . 'staff` s ON s.staffid = fs.staff_id
            SET fs.sync_mode = \'unseen\'
            WHERE s.only_loop_on_unseen_emails = 1');
    }

    // Widen the unique key so both modes can hold independent rows. Idempotent,
    // and runs even when the column already existed so a partially-upgraded table
    // (column added but key never swapped) still self-heals.
    if (!mailbox_folder_sync_has_index($table, 'staff_folder_mode')) {
        if (mailbox_folder_sync_has_index($table, 'staff_folder')) {
            // Single atomic statement: no window where the table has neither key
            // and a concurrent insert could create a duplicate that blocks the ADD.
            $CI->db->query('ALTER TABLE `' . $table . '` DROP INDEX `staff_folder`, ADD UNIQUE KEY `staff_folder_mode` (`staff_id`, `folder_name`, `sync_mode`)');
        } else {
            $CI->db->query('ALTER TABLE `' . $table . '` ADD UNIQUE KEY `staff_folder_mode` (`staff_id`, `folder_name`, `sync_mode`)');
        }
    }

    $ensured = true;
}

/**
 * Whether mail_folder_sync currently has the sync_mode column (uncached probe).
 *
 * @param string $table fully-prefixed table name
 * @return bool
 */
function mailbox_folder_sync_has_sync_mode_column($table)
{
    $CI = &get_instance();
    $res = $CI->db->query('SHOW COLUMNS FROM `' . $table . '` LIKE \'sync_mode\'');

    return $res !== false && $res->num_rows() > 0;
}

/**
 * Whether the given named index exists on a table (uncached probe).
 *
 * @param string $table fully-prefixed table name
 * @param string $index_name
 * @return bool
 */
function mailbox_folder_sync_has_index($table, $index_name)
{
    $CI = &get_instance();
    $res = $CI->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $CI->db->escape($index_name));

    return $res !== false && $res->num_rows() > 0;
}

/**
 * Get last UID for a folder sync
 *
 * @param int $staff_id
 * @param string $folder_name
 * @param string $sync_mode 'all' or 'unseen' - checkpoints are per fetch mode
 * @return int
 */
/**
 * Reset a folder's UID checkpoint when the server's UIDVALIDITY has changed.
 *
 * IMAP UIDs are only meaningful for as long as UIDVALIDITY stays the same. When
 * a mailbox is rebuilt, restored from backup, or migrated between servers, the
 * counter restarts and new messages get LOWER uids than the stored checkpoint.
 * Incremental sync then skips every one of them, permanently and silently -
 * the mailbox simply stops receiving mail with no error anywhere.
 *
 * Storing the UIDVALIDITY alongside the checkpoint turns that into a one-off
 * resync instead. Message-ID deduplication (see mailbox_is_duplicate_inbox_email)
 * stops the resync creating duplicates.
 *
 * @param int    $staff_id
 * @param string $folder_name
 * @param int    $uidvalidity current value reported by the server
 * @param string $sync_mode
 *
 * @return bool true when the checkpoint was reset
 */
function mailbox_guard_uidvalidity($staff_id, $folder_name, $uidvalidity, $sync_mode = 'all')
{
    $uidvalidity = (int) $uidvalidity;
    if ($uidvalidity <= 0) {
        return false;
    }

    $CI    = &get_instance();
    $table = db_prefix() . 'mail_folder_sync';

    if (!$CI->db->table_exists($table) || !$CI->db->field_exists('uidvalidity', $table)) {
        return false;
    }

    $CI->db->where('staff_id', (int) $staff_id);
    $CI->db->where('folder_name', $folder_name);
    $CI->db->where('sync_mode', $sync_mode);
    $row = $CI->db->get($table)->row();

    if (!$row) {
        return false;
    }

    $stored = (int) $row->uidvalidity;

    // First time we have seen it: record without resetting.
    if (0 === $stored) {
        $CI->db->where('id', $row->id);
        $CI->db->update($table, ['uidvalidity' => $uidvalidity]);

        return false;
    }

    if ($stored === $uidvalidity) {
        return false;
    }

    $CI->db->where('id', $row->id);
    $CI->db->update($table, [
        'uidvalidity' => $uidvalidity,
        'last_uid'    => 0,
    ]);

    log_activity('Mailbox: UIDVALIDITY changed for folder "'.$folder_name.'" (staff '.(int) $staff_id
        .', '.$stored.' -> '.$uidvalidity.'). UID checkpoint reset; mail will be re-scanned and de-duplicated by Message-ID.', null);

    return true;
}

function get_mailbox_folder_last_uid($staff_id, $folder_name, $sync_mode = 'all')
{
    $CI = &get_instance();

    mailbox_ensure_folder_sync_schema();
    $sync_mode = mailbox_normalize_sync_mode($sync_mode);

    $CI->db->where('staff_id', $staff_id);
    $CI->db->where('folder_name', $folder_name);
    $CI->db->where('sync_mode', $sync_mode);
    $result = $CI->db->get(db_prefix() . 'mail_folder_sync')->row();

    return $result ? (int)$result->last_uid : 0;
}

/**
 * Update last UID for a folder sync
 *
 * @param int $staff_id
 * @param string $folder_name
 * @param int $last_uid
 * @param string $sync_mode 'all' or 'unseen' - checkpoints are per fetch mode
 * @return bool
 */
function update_mailbox_folder_last_uid($staff_id, $folder_name, $last_uid, $sync_mode = 'all')
{
    $CI = &get_instance();

    mailbox_ensure_folder_sync_schema();
    $sync_mode = mailbox_normalize_sync_mode($sync_mode);

    // Check if record exists
    $CI->db->where('staff_id', $staff_id);
    $CI->db->where('folder_name', $folder_name);
    $CI->db->where('sync_mode', $sync_mode);
    $exists = $CI->db->get(db_prefix() . 'mail_folder_sync')->row();

    $data = [
        'last_uid' => $last_uid,
        'last_sync' => date('Y-m-d H:i:s'),
        'sync_enabled' => 1,
    ];

    if ($exists) {
        $CI->db->where('staff_id', $staff_id);
        $CI->db->where('folder_name', $folder_name);
        $CI->db->where('sync_mode', $sync_mode);
        return $CI->db->update(db_prefix() . 'mail_folder_sync', $data);
    } else {
        $data['staff_id'] = $staff_id;
        $data['folder_name'] = $folder_name;
        $data['sync_mode'] = $sync_mode;
        return $CI->db->insert(db_prefix() . 'mail_folder_sync', $data);
    }
}

/**
 * Decide whether an IMAP-fetched message has already been imported for this staff.
 *
 * Layered checks (return true on the first match):
 *   1. RFC 5322 Message-ID is the strongest signal — globally unique per sender,
 *      survives folder moves, UIDVALIDITY changes, and re-fetches.
 *   2. IMAP UID + folder + staff — folder-scoped uniqueness; the previous behaviour.
 *   3. Composite fingerprint (staff + from_email + subject + ±10 min window) —
 *      last-resort safety net for legacy rows / malformed messages where neither
 *      Message-ID nor UID is reliable. Stops the same envelope from looping in.
 *
 * Each check is gated on the relevant columns existing so the function is safe
 * on partially-migrated installs.
 *
 * @param int    $staff_id
 * @param string $imap_folder_name
 * @param array  $email             Formatted message array from ImapService
 * @return bool
 */
function mailbox_is_duplicate_inbox_email($staff_id, $imap_folder_name, $email)
{
    $CI    = &get_instance();
    $table = db_prefix() . 'mail_inbox';

    $staff_id = (int) $staff_id;
    if ($staff_id <= 0) {
        return false;
    }

    if (isset($email['message_id'])
        && is_string($email['message_id'])
        && trim($email['message_id']) !== ''
        && $CI->db->field_exists('message_id', $table)) {
        $message_id = trim($email['message_id']);
        $CI->db->where('to_staff_id', $staff_id);
        $CI->db->where('message_id', $message_id);
        $exists = $CI->db->count_all_results($table) > 0;
        $CI->db->reset_query();
        if ($exists) {
            mailbox_debug_log('Skipped duplicate (Message-ID match): "' . ($email['subject'] ?? '') . '" [' . $message_id . '] for staff #' . $staff_id);
            return true;
        }
    }

    $email_uid = isset($email['uid']) ? (int) $email['uid'] : 0;
    if ($email_uid > 0
        && $imap_folder_name !== ''
        && $CI->db->field_exists('uid', $table)) {
        $CI->db->where('uid', $email_uid);
        $CI->db->where('to_staff_id', $staff_id);
        if ($CI->db->field_exists('imap_folder', $table)) {
            $CI->db->where('imap_folder', $imap_folder_name);
        }
        $exists = $CI->db->count_all_results($table) > 0;
        $CI->db->reset_query();
        if ($exists) {
            mailbox_debug_log('Skipped duplicate (UID+folder match): "' . ($email['subject'] ?? '') . '" UID ' . $email_uid . ' in "' . $imap_folder_name . '" for staff #' . $staff_id);
            return true;
        }
    }

    $from_email = '';
    if (!empty($email['from'])) {
        $from_raw = (string) $email['from'];
        if (preg_match('/<([^>]+)>/', $from_raw, $m)) {
            $from_email = strtolower(trim($m[1]));
        } else {
            $from_email = strtolower(trim($from_raw));
        }
    }
    $subject = isset($email['subject']) ? (string) $email['subject'] : '';

    if ($from_email !== ''
        && $subject !== ''
        && $CI->db->field_exists('from_email', $table)
        && $CI->db->field_exists('subject', $table)
        && $CI->db->field_exists('date_received', $table)) {
        $recv_ts = 0;
        if (!empty($email['date'])) {
            $parsed = strtotime((string) $email['date']);
            if ($parsed) {
                $recv_ts = $parsed;
            }
        }
        if ($recv_ts === 0) {
            $recv_ts = time();
        }

        $window_seconds = 600; // ±10 minutes absorbs server-clock skew across cron retries
        $from_ts = date('Y-m-d H:i:s', $recv_ts - $window_seconds);
        $to_ts   = date('Y-m-d H:i:s', $recv_ts + $window_seconds);

        $CI->db->where('to_staff_id', $staff_id);
        $CI->db->where('from_email', $from_email);
        $CI->db->where('subject', $subject);
        $CI->db->where('date_received >=', $from_ts);
        $CI->db->where('date_received <=', $to_ts);
        $exists = $CI->db->count_all_results($table) > 0;
        $CI->db->reset_query();
        if ($exists) {
            mailbox_debug_log('Skipped duplicate (sender+subject+time fingerprint): "' . $subject . '" from ' . $from_email . ' for staff #' . $staff_id);
            return true;
        }
    }

    return false;
}

/**
 * Default global IMAP hostname for a staff member (per-staff overrides global option).
 *
 * @param array       $staff
 * @param string|null $global_imap_server Value of mailbox_imap_server (pass to avoid repeated get_option)
 * @return string
 */
function mailbox_resolve_staff_imap_server($staff, $global_imap_server = null)
{
    if (!empty($staff['imap_server'])) {
        return trim((string) $staff['imap_server']);
    }

    if ($global_imap_server === null) {
        $global_imap_server = get_option('mailbox_imap_server');
    }
    if (is_string($global_imap_server) && trim($global_imap_server) !== '') {
        return trim($global_imap_server);
    }

    if (isset($staff['auth_method']) && $staff['auth_method'] === 'oauth2') {
        switch (strtolower((string) ($staff['oauth_provider'] ?? ''))) {
            case 'gmail':
                return 'imap.gmail.com';
            case 'outlook':
            case 'microsoft365':
            case 'microsoft':
                return 'outlook.office365.com';
        }
    }

    return '';
}

/**
 * Normalize an IMAP folder display name for locale-agnostic matching.
 *
 * @param string $name
 * @return string
 */
function mailbox_normalize_folder_name($name)
{
    $name = trim(mb_strtolower((string) $name, 'UTF-8'));
    $accents = [
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
        'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ç' => 'c', 'ñ' => 'n',
    ];

    return strtr($name, $accents);
}

/**
 * Basename of an IMAP folder path (last segment after delimiter).
 *
 * @param string $path
 * @return string
 */
function mailbox_imap_folder_basename($path)
{
    $path = (string) $path;
    if ($path === '') {
        return '';
    }
    foreach (['/', '.'] as $delimiter) {
        if (strpos($path, $delimiter) !== false) {
            $parts = explode($delimiter, $path);

            return (string) end($parts);
        }
    }

    return $path;
}

/**
 * Known localized / provider folder labels keyed by Perfex system folder type.
 * Values are normalized (see mailbox_normalize_folder_name).
 *
 * @return array<string, array<int, string>>
 */
function mailbox_special_folder_name_aliases()
{
    return [
        'sent' => [
            'sent', 'sent items', 'sent messages', 'sent mail', 'outbox',
            'elements envoyes', 'envoyes', 'elementos enviados', 'gesendet', 'gesendete elemente',
            'postausgang', 'elementi inviati', 'verzonden items', 'itens enviados',
        ],
        'drafts' => [
            'drafts', 'draft', 'draft messages', 'brouillons', 'borradores', 'entwurfe',
            'entwurf', 'bozze', 'concepten', 'rascunhos',
        ],
        'trash' => [
            'trash', 'deleted', 'deleted items', 'deleted messages', 'bin',
            'elements supprimes', 'supprimes', 'corbeille', 'papelera', 'geloscht',
            'papierkorb', 'cestino', 'prullenbak', 'lixeira',
        ],
        'spam' => [
            'spam', 'junk', 'junk email', 'junk e-mail', 'bulk mail', 'bulk',
            'courrier indesirable', 'indesirable', 'correo no deseado', 'correo basura',
            'unerwunscht', 'spamordner', 'posta indesiderata',
        ],
        'archive' => [
            'archive', 'archives', 'all mail', 'archiv', 'archivo', 'archivio',
        ],
    ];
}

/**
 * Resolve which IMAP path to open for sync (configured name, then auto-discovery).
 *
 * @param \modules\mailbox\services\ImapService $imap
 * @param string                              $configured_path Folder from settings
 * @param string                              $system_type     inbox|sent|drafts|trash|spam|archive
 * @param array<string,string>                $discovered      From discoverSpecialFolders()
 * @return string|null Usable IMAP folder path, or null if none found
 */
function mailbox_resolve_sync_folder_path($imap, $configured_path, $system_type, array $discovered)
{
    $candidates = [];
    if ($configured_path !== '') {
        $candidates[] = $configured_path;
    }
    if (!empty($discovered[$system_type])) {
        $candidates[] = $discovered[$system_type];
    }
    if ($system_type === 'inbox' && !in_array('INBOX', $candidates, true)) {
        $candidates[] = 'INBOX';
    }

    $candidates = array_values(array_unique($candidates));
    foreach ($candidates as $path) {
        if ($imap->selectFolder($path)) {
            return $path;
        }
    }

    return null;
}

/**
 * Whether Mailbox Debug Mode is enabled (Settings -> Mailbox).
 * Gates verbose diagnostic logging; off by default.
 *
 * @return bool
 */
function mailbox_is_debug_enabled()
{
    return function_exists('get_option') && get_option('mailbox_debug_mode') == '1';
}

/**
 * Write a diagnostic message to the Activity Log only when Debug Mode is on.
 * Never pass passwords, tokens or secrets (or fragments of them) to this function.
 *
 * @param string $message
 * @return void
 */
function mailbox_debug_log($message)
{
    if (mailbox_is_debug_enabled() && function_exists('log_activity')) {
        log_activity('[Mailbox Debug] ' . $message, null);
    }
}
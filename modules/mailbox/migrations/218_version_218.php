<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Fix IMAP folder name casing and add batched sync defaults
 * Version: 2.1.8
 * 
 * - Fixes mailbox_folder_scan default from 'Inbox' to 'INBOX' (RFC 3501 standard).
 *   The previous casing caused selectFolder() to fail silently on most IMAP servers.
 * - Sets mailbox_max_emails_per_sync default to 25 if still at 0 (unlimited),
 *   preventing memory exhaustion on large mailboxes.
 */
class Migration_Version_218 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        
        // Fix mailbox_folder_scan: 'Inbox' -> 'INBOX'
        // IMAP's INBOX is case-insensitive per RFC 3501, but most servers report
        // it as 'INBOX'. The php-imap library does a case-sensitive getFolder() lookup,
        // so 'Inbox' would fail to match on servers that report 'INBOX'.
        $current_folder = get_option('mailbox_folder_scan');
        if (strcasecmp($current_folder, 'inbox') === 0 && $current_folder !== 'INBOX') {
            update_option('mailbox_folder_scan', 'INBOX');
        }
        
        // Also fix per-staff imap_folder_scan for any that have 'Inbox' (case mismatch)
        if ($CI->db->field_exists('imap_folder_scan', db_prefix() . 'staff')) {
            $CI->db->query(
                "UPDATE `" . db_prefix() . "staff` SET `imap_folder_scan` = 'INBOX' 
                 WHERE LOWER(`imap_folder_scan`) = 'inbox' AND `imap_folder_scan` != 'INBOX'"
            );
        }
        
        // Set a safe default for max emails per sync if currently unlimited (0)
        // This prevents memory exhaustion when fetching from large mailboxes
        $max_per_sync = get_option('mailbox_max_emails_per_sync');
        if (empty($max_per_sync) || $max_per_sync == '0') {
            update_option('mailbox_max_emails_per_sync', '25');
        }
    }

    public function down()
    {
        // No destructive rollback needed; the old casing was a bug, not a feature.
    }
}

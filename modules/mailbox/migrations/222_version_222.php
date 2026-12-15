<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Convert mailbox tables to utf8mb4 for full Unicode support.
 * Version: 2.2.2
 *
 * Prevents silent MySQL errors when syncing emails with emoji or certain
 * accented characters (utf8mb3 vs utf8mb4 collation mismatch).
 */
class Migration_Version_222 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $prefix = db_prefix();

        $tables = [
            'mail_inbox',
            'mail_outbox',
            'mail_attachment',
            'mail_tags',
            'mail_auto_replies',
            'mail_rules',
            'mail_email_tags',
            'mail_folder_sync',
            'mail_conversation',
        ];

        foreach ($tables as $table) {
            $full = $prefix . $table;
            if (!$CI->db->table_exists($full)) {
                continue;
            }
            try {
                $CI->db->query(
                    'ALTER TABLE `' . $full . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                );
            } catch (Exception $e) {
                log_activity(
                    'Migration 222: utf8mb4 convert failed for ' . $full . ': ' . $e->getMessage(),
                    null
                );
            }
        }
    }

    public function down()
    {
        // Reverting charset can truncate data; no automatic down migration.
    }
}

<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Add composite (to_staff_id, message_id) index on mail_inbox.
 * Version: 2.2.1
 *
 * Speeds up the layered duplicate-check used by the cron mailbox sync
 * (mailbox_is_duplicate_inbox_email()). Without this index the Message-ID
 * lookup becomes a full table scan on large inboxes (10k+ rows) and the
 * dedup guard is effectively disabled by timeout, allowing the same
 * messages to be re-imported on every cron run.
 *
 * Applied via the normal migration counter so existing live installs pick
 * it up on the next module upgrade — install.php only re-runs on a full
 * (re)activation, which most upgrades do not trigger.
 */
class Migration_Version_221 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();

        if (!$CI->db->field_exists('message_id', db_prefix() . 'mail_inbox')
            || !$CI->db->field_exists('to_staff_id', db_prefix() . 'mail_inbox')) {
            return; // Required columns missing on this install; nothing to index.
        }

        $index_exists = false;
        try {
            $check = $CI->db->query(
                "SHOW INDEX FROM `" . db_prefix() . "mail_inbox` WHERE Key_name = 'idx_staff_message_id'"
            );
            if ($check && $check->num_rows() > 0) {
                $index_exists = true;
            }
        } catch (Exception $e) {
            // Index check failed; we will attempt to add it and ignore
            // a possible duplicate-key error below.
        }

        if (!$index_exists) {
            try {
                $CI->db->query(
                    'ALTER TABLE `' . db_prefix() . 'mail_inbox`
                     ADD INDEX `idx_staff_message_id` (`to_staff_id`, `message_id`)'
                );
            } catch (Exception $e) {
                log_activity(
                    'Migration 221: could not add idx_staff_message_id (may already exist): ' . $e->getMessage(),
                    null
                );
            }
        }
    }

    public function down()
    {
        $CI = &get_instance();

        try {
            $CI->db->query(
                'ALTER TABLE `' . db_prefix() . 'mail_inbox` DROP INDEX `idx_staff_message_id`'
            );
        } catch (Exception $e) {
            // Index may already be gone; nothing to do.
        }
    }
}

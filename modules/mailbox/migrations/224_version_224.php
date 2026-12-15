<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Track IMAP UID checkpoints per fetch mode in mail_folder_sync.
 * Version: 2.2.4
 *
 * The per-folder UID checkpoint used to be shared between "fetch all" mode
 * and "unread only" mode (per-staff only_loop_on_unseen_emails setting).
 * Toggling a staff account between the two modes made the next scan resume
 * from a checkpoint advanced by the OTHER mode, permanently skipping
 * messages with lower UIDs (e.g. old unread mail, or read mail never
 * imported while in unread-only mode).
 *
 * Fix: add a sync_mode column ('all' / 'unseen') and widen the unique key
 * to (staff_id, folder_name, sync_mode) so each mode keeps its own
 * checkpoint. Existing rows are attributed to the mode each staff member is
 * currently syncing with, so incremental sync continues unchanged after the
 * upgrade; the other mode starts from UID 0 and the layered inbox dedup
 * (Message-ID / UID / fingerprint) prevents duplicate imports during that
 * one-time backfill scan.
 *
 * Idempotent and safe to run after the runtime self-upgrade in
 * mailbox_ensure_folder_sync_schema() (helpers/mailbox_helper.php), which
 * covers cron executions that happen before this migration is applied.
 */
class Migration_Version_224 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();
        $table = db_prefix() . 'mail_folder_sync';

        if (!$CI->db->table_exists($table)) {
            // Fresh installs create the table (with sync_mode) via install.php
            // or on first use in mailbox_ensure_folder_sync_schema().
            return;
        }

        // CodeIgniter 3's DB layer does not throw - query() returns false on
        // failure (db_debug off) or halts the request (db_debug on). Probe real
        // schema state via SHOW and check return values instead of try/catch,
        // which would silently swallow nothing. Reads go through SHOW rather than
        // the per-request-cached field_exists() so they see our own ALTER.
        if (!$this->has_column($table, 'sync_mode')) {
            $added = $CI->db->query('ALTER TABLE `' . $table . '` ADD COLUMN `sync_mode` VARCHAR(10) NOT NULL DEFAULT \'all\' AFTER `folder_name`');

            // Do not touch the unique key if the column did not land, or we would
            // drop the legacy key and leave the table with none.
            if ($added === false || !$this->has_column($table, 'sync_mode')) {
                log_activity('Migration 224: adding sync_mode to ' . $table . ' failed; leaving legacy schema intact', null);
                return;
            }

            // Preserve incremental sync: assign each legacy checkpoint to
            // the mode its staff member currently uses.
            $CI->db->query('UPDATE `' . $table . '` fs
                JOIN `' . db_prefix() . 'staff` s ON s.staffid = fs.staff_id
                SET fs.sync_mode = \'unseen\'
                WHERE s.only_loop_on_unseen_emails = 1');
        }

        // Replace the (staff_id, folder_name) unique key with one that includes
        // sync_mode so both modes can hold independent rows. A single atomic
        // ALTER avoids a window where the table has no unique key.
        if (!$this->has_index($table, 'staff_folder_mode')) {
            if ($this->has_index($table, 'staff_folder')) {
                $CI->db->query('ALTER TABLE `' . $table . '` DROP INDEX `staff_folder`, ADD UNIQUE KEY `staff_folder_mode` (`staff_id`, `folder_name`, `sync_mode`)');
            } else {
                $CI->db->query('ALTER TABLE `' . $table . '` ADD UNIQUE KEY `staff_folder_mode` (`staff_id`, `folder_name`, `sync_mode`)');
            }
        }
    }

    private function has_column($table, $column)
    {
        $CI = &get_instance();
        $res = $CI->db->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $CI->db->escape($column));

        return $res !== false && $res->num_rows() > 0;
    }

    private function has_index($table, $index_name)
    {
        $CI = &get_instance();
        $res = $CI->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $CI->db->escape($index_name));

        return $res !== false && $res->num_rows() > 0;
    }

    public function down()
    {
        // No automatic down migration: collapsing per-mode rows back into a
        // single shared checkpoint would have to discard one mode's progress.
    }
}

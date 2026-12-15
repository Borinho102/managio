<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: schema for the 2.3.0 automation features.
 * Version: 2.3.0
 *
 * Adds:
 *   - mail_snippets   saved replies / canned responses, personal or shared,
 *                     inserted with a /slash shortcut and merge tags.
 *   - mail_followups  "remind me if they have not replied" nudges, resolved by
 *                     matching inbound in_reply_to/references against the
 *                     outbox message_id (thread_id is NOT usable here -
 *                     generate_thread_id never queries the outbox).
 *   - mail_inbox.first_response_at / sla_due_at  first-response SLA tracking.
 *   - mail_inbox.rules_applied  idempotency marker so Rules Engine v2 cannot
 *                     fire the same actions twice for one message.
 *
 * Follows the conventions of migration 224: CodeIgniter 3's DB layer does not
 * throw - query() returns false on failure (db_debug off) or halts the request
 * (db_debug on) - so real schema state is probed with SHOW before every DDL and
 * return values are checked, rather than relying on try/catch. Reads go through
 * SHOW rather than the per-request-cached field_exists() so they observe our
 * own ALTERs.
 *
 * Idempotent, and safe to run more than once.
 */
class Migration_Version_230 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();

        $this->create_snippets_table($CI);
        $this->create_followups_table($CI);
        $this->add_inbox_columns($CI);
    }

    /**
     * Saved replies. Personal by default, optionally shared with all staff.
     */
    private function create_snippets_table($CI)
    {
        $table = db_prefix() . 'mail_snippets';

        if ($CI->db->table_exists($table)) {
            return;
        }

        $CI->db->query('CREATE TABLE IF NOT EXISTS `' . $table . '` (
            `id` INT PRIMARY KEY AUTO_INCREMENT,
            `staff_id` INT NOT NULL DEFAULT 0,
            `title` VARCHAR(150) NOT NULL,
            `slug` VARCHAR(60) NOT NULL,
            `content` MEDIUMTEXT NULL,
            `is_shared` TINYINT(1) NOT NULL DEFAULT 0,
            `datecreated` DATETIME NULL,
            INDEX `idx_staff_id` (`staff_id`),
            INDEX `idx_slug` (`slug`),
            INDEX `idx_shared` (`is_shared`)
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
    }

    /**
     * Follow-up reminders on sent mail.
     *
     * outbox_id is the message we are waiting on a reply to. inbox_id is filled
     * in when the reply arrives, so a resolved reminder keeps an audit trail.
     */
    private function create_followups_table($CI)
    {
        $table = db_prefix() . 'mail_followups';

        if ($CI->db->table_exists($table)) {
            return;
        }

        $CI->db->query('CREATE TABLE IF NOT EXISTS `' . $table . '` (
            `id` INT PRIMARY KEY AUTO_INCREMENT,
            `staff_id` INT NOT NULL,
            `outbox_id` INT NOT NULL,
            `inbox_id` INT NULL DEFAULT NULL,
            `remind_at` DATETIME NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT \'pending\',
            `rel_type` VARCHAR(20) NULL DEFAULT NULL,
            `rel_id` INT NULL DEFAULT NULL,
            `note` VARCHAR(255) NULL DEFAULT NULL,
            `datecreated` DATETIME NULL,
            UNIQUE KEY `staff_outbox` (`staff_id`, `outbox_id`),
            INDEX `idx_status_remind` (`status`, `remind_at`),
            INDEX `idx_outbox_id` (`outbox_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=' . $CI->db->char_set . ';');
    }

    /**
     * SLA tracking and the rules idempotency marker.
     */
    private function add_inbox_columns($CI)
    {
        $table = db_prefix() . 'mail_inbox';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        $columns = [
            'first_response_at' => 'ALTER TABLE `' . $table . '` ADD COLUMN `first_response_at` DATETIME NULL DEFAULT NULL',
            'sla_due_at'        => 'ALTER TABLE `' . $table . '` ADD COLUMN `sla_due_at` DATETIME NULL DEFAULT NULL',
            'rules_applied'     => 'ALTER TABLE `' . $table . '` ADD COLUMN `rules_applied` TINYINT(1) NOT NULL DEFAULT 0',
        ];

        foreach ($columns as $column => $sql) {
            if ($this->has_column($table, $column)) {
                continue;
            }

            if ($CI->db->query($sql) === false) {
                log_activity('Migration 230: adding ' . $column . ' to ' . $table . ' failed', null);
            }
        }

        // Supports the "due soon" / "breached" filters without a full scan.
        if ($this->has_column($table, 'sla_due_at') && !$this->has_index($table, 'idx_sla_due_at')) {
            $CI->db->query('ALTER TABLE `' . $table . '` ADD INDEX `idx_sla_due_at` (`sla_due_at`)');
        }
    }

    /**
     * Read real schema state, bypassing CodeIgniter's per-request field cache.
     *
     * @param string $table
     * @param string $column
     *
     * @return bool
     */
    private function has_column($table, $column)
    {
        $CI    = &get_instance();
        $query = $CI->db->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $CI->db->escape($column));

        return $query && $query->num_rows() > 0;
    }

    /**
     * @param string $table
     * @param string $index_name
     *
     * @return bool
     */
    private function has_index($table, $index_name)
    {
        $CI    = &get_instance();
        $query = $CI->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $CI->db->escape($index_name));

        return $query && $query->num_rows() > 0;
    }
}

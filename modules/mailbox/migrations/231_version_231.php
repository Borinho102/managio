<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: search and list-view performance.
 * Version: 2.3.1
 *
 * mail_inbox shipped with indexes on uid, thread_id, message_id, archived and
 * snoozed_until - but NOT on to_staff_id or date_received, which are exactly
 * the two columns every inbox page uses. views/table.php filters
 * "AND to_staff_id = X" and then orders by date_received, so each list request
 * was a full table scan followed by a filesort. On a large mailbox that is the
 * dominant cost of opening the module.
 *
 * Also adds body_plain + a FULLTEXT index. Search currently runs
 * LIKE '%needle%' against the mediumtext body (views/table.php:51-59,
 * table_preview.php:47-55); a leading wildcard can never use an index, so
 * every search scans every row and decodes every HTML body.
 *
 * Same conventions as migrations 224 and 230: CodeIgniter 3's DB layer does not
 * throw, so schema state is probed with SHOW and return values are checked.
 * Idempotent and safe to re-run.
 */
class Migration_Version_231 extends App_module_migration
{
    public function up()
    {
        $CI = &get_instance();

        $this->add_inbox_indexes($CI);
        $this->add_outbox_indexes($CI);
        $this->add_fulltext_search($CI);
    }

    /**
     * Run a DDL statement, swallowing failure.
     *
     * PHP 8.1+ mysqli throws mysqli_sql_exception on error instead of returning
     * false, so a `=== false` check catches nothing and one failed ALTER would
     * abort the whole migration. Every index here is optional (search falls
     * back to LIKE, the list still works without its index), so a failure must
     * be logged and skipped, never fatal.
     *
     * @param object $CI
     * @param string $sql
     * @param string $context
     *
     * @return bool
     */
    private function safe_ddl($CI, $sql, $context = '')
    {
        try {
            $CI->db->query($sql);
            return true;
        } catch (\Throwable $e) {
            log_activity('Migration 231: ' . $context . ' skipped (' . $e->getMessage() . ')', null);
            return false;
        }
    }

    /**
     * The collation of a column, so a new column can be made to match it.
     *
     * @param object $CI
     * @param string $table
     * @param string $column
     * @param string $default
     *
     * @return string
     */
    private function column_collation($CI, $table, $column, $default = 'utf8mb4_unicode_ci')
    {
        try {
            $query = $CI->db->query('SHOW FULL COLUMNS FROM `' . $table . '` WHERE Field = ' . $CI->db->escape($column));
            if ($query && $query->num_rows() > 0) {
                $row = $query->row();
                if (!empty($row->Collation)) {
                    return $row->Collation;
                }
            }
        } catch (\Throwable $e) {
            // fall through to the default
        }

        return $default;
    }

    /**
     * The indexes the list view has always needed.
     */
    private function add_inbox_indexes($CI)
    {
        $table = db_prefix() . 'mail_inbox';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        // Composite ordered to match the list predicate exactly: equality on
        // to_staff_id, then the two boolean filters, then the sort column so
        // MySQL can walk the index instead of sorting a result set.
        $indexes = [
            'idx_staff_list'    => '(`to_staff_id`, `trash`, `archived`, `date_received`)',
            'idx_from_email'    => '(`from_email`)',
            'idx_date_received' => '(`date_received`)',
        ];

        foreach ($indexes as $name => $definition) {
            if ($this->has_index($table, $name)) {
                continue;
            }

            $this->safe_ddl($CI, 'ALTER TABLE `' . $table . '` ADD INDEX `' . $name . '` ' . $definition, 'index ' . $name);
        }
    }

    /**
     * The sent list has the same shape as the inbox list.
     */
    private function add_outbox_indexes($CI)
    {
        $table = db_prefix() . 'mail_outbox';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        if (!$this->has_index($table, 'idx_outbox_list')) {
            $this->safe_ddl($CI, 'ALTER TABLE `' . $table . '` ADD INDEX `idx_outbox_list` (`sender_staff_id`, `trash`, `date_sent`)', 'index idx_outbox_list');
        }
    }

    /**
     * Indexable search.
     *
     * body_plain holds the tag-stripped, entity-decoded text of body. Keeping
     * it in its own column means FULLTEXT indexes prose rather than markup, and
     * the original HTML body is left untouched for rendering.
     */
    private function add_fulltext_search($CI)
    {
        $table = db_prefix() . 'mail_inbox';

        if (!$CI->db->table_exists($table)) {
            return;
        }

        // body_plain MUST share subject's exact collation, or the composite
        // FULLTEXT throws MySQL error 1283 "cannot be part of FULLTEXT index".
        // A column added with no explicit collation inherits the server default
        // (utf8mb4_0900_ai_ci on MySQL 8), which differs from subject's
        // utf8mb4_unicode_ci. Match subject's real collation, on any server.
        $collation = $this->column_collation($CI, $table, 'subject');
        $charset   = strtok($collation, '_'); // e.g. utf8mb4

        if (!$this->has_column($table, 'body_plain')) {
            if (!$this->safe_ddl($CI, 'ALTER TABLE `' . $table . '` ADD COLUMN `body_plain` MEDIUMTEXT CHARACTER SET ' . $charset . ' COLLATE ' . $collation . ' NULL DEFAULT NULL', 'add body_plain')) {
                return;
            }
        } else {
            // Realign a column left in the wrong collation by an earlier build
            // (e.g. a mid-activation failure). Idempotent.
            $this->safe_ddl($CI, 'ALTER TABLE `' . $table . '` MODIFY COLUMN `body_plain` MEDIUMTEXT CHARACTER SET ' . $charset . ' COLLATE ' . $collation . ' NULL DEFAULT NULL', 'align body_plain collation');
        }

        // Backfill in bounded batches so a large mailbox does not exhaust
        // memory or hold a long transaction during activation.
        $this->backfill_body_plain($CI, $table);

        // InnoDB FULLTEXT requires MySQL 5.6+. If the engine refuses, the
        // search code falls back to LIKE, so a failure here is not fatal.
        if (!$this->has_index($table, 'idx_ft_search')) {
            $this->safe_ddl($CI, 'ALTER TABLE `' . $table . '` ADD FULLTEXT INDEX `idx_ft_search` (`subject`, `body_plain`)', 'FULLTEXT idx_ft_search');
        }
    }

    /**
     * Populate body_plain for existing rows.
     *
     * @param object $CI
     * @param string $table
     *
     * @return void
     */
    private function backfill_body_plain($CI, $table)
    {
        // The helper lives in the module helper, which may not be loaded in the
        // migration runner's context. Without it, skip the backfill rather than
        // fatal - body_plain fills in lazily as mail syncs, and FULLTEXT still
        // works (those rows just match on subject until re-synced).
        if (!function_exists('mailbox_html_to_plain_text')) {
            log_activity('Migration 231: body_plain backfill skipped (helper not loaded); it fills in on sync', null);

            return;
        }

        $batch = 500;
        $guard = 0;

        try {
            do {
                $CI->db->select('id, body');
                $CI->db->where('body_plain IS NULL');
                $CI->db->where('body IS NOT NULL');
                $CI->db->limit($batch);
                $rows = $CI->db->get($table)->result();

                foreach ($rows as $row) {
                    $CI->db->where('id', $row->id);
                    $CI->db->update($table, [
                        'body_plain' => mailbox_html_to_plain_text($row->body),
                    ]);
                }

                $guard++;
                // Hard stop at 200k rows so activation can never hang forever;
                // anything left is filled in lazily as mail is synced.
            } while (count($rows) === $batch && $guard < 400);
        } catch (\Throwable $e) {
            log_activity('Migration 231: body_plain backfill stopped early (' . $e->getMessage() . ')', null);
        }
    }

    /**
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

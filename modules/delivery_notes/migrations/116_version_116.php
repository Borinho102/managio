<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_116 extends App_module_migration
{
    public function up()
    {
        require(__DIR__ . '/../install.php');

        $CI = &get_instance();

        $legacy_pivot_table     = db_prefix() . 'purchase_order_delivery_notes';
        $legacy_item_map_table  = db_prefix() . 'delivery_note_po_item_map';
        $source_relations_table = db_prefix() . 'delivery_note_source_relations';
        $source_item_map_table  = db_prefix() . 'delivery_note_source_item_map';

        if ($CI->db->table_exists($legacy_pivot_table) && $CI->db->table_exists($source_relations_table)) {
            $CI->db->query("
                INSERT IGNORE INTO `{$source_relations_table}` (`source_type`, `source_id`, `delivery_note_id`, `created_at`)
                SELECT 'purchase_order', `purchase_order_id`, `delivery_note_id`, COALESCE(`created_at`, NOW())
                FROM `{$legacy_pivot_table}`
            ");

            $missing_pivot_rows = (int) $CI->db->query("
                SELECT COUNT(*) AS total
                FROM `{$legacy_pivot_table}` legacy
                LEFT JOIN `{$source_relations_table}` shared
                    ON shared.source_type = 'purchase_order'
                    AND shared.source_id = legacy.purchase_order_id
                    AND shared.delivery_note_id = legacy.delivery_note_id
                WHERE shared.id IS NULL
            ")->row()->total;

            if ($missing_pivot_rows > 0) {
                throw new RuntimeException('Legacy purchase order delivery note relations were not fully migrated; keeping legacy tables intact.');
            }

            $CI->db->query("DROP TABLE IF EXISTS `{$legacy_pivot_table}`");
        }

        if ($CI->db->table_exists($legacy_item_map_table) && $CI->db->table_exists($source_item_map_table)) {
            $CI->db->query("
                INSERT IGNORE INTO `{$source_item_map_table}` (`dn_item_id`, `source_item_id`)
                SELECT `dn_item_id`, `po_item_id`
                FROM `{$legacy_item_map_table}`
            ");

            $missing_item_map_rows = (int) $CI->db->query("
                SELECT COUNT(*) AS total
                FROM `{$legacy_item_map_table}` legacy
                LEFT JOIN `{$source_item_map_table}` shared
                    ON shared.dn_item_id = legacy.dn_item_id
                    AND shared.source_item_id = legacy.po_item_id
                WHERE shared.id IS NULL
            ")->row()->total;

            if ($missing_item_map_rows > 0) {
                throw new RuntimeException('Legacy purchase order item mappings were not fully migrated; keeping legacy tables intact.');
            }

            $CI->db->query("DROP TABLE IF EXISTS `{$legacy_item_map_table}`");
        }
    }

    public function down()
    {
    }
}

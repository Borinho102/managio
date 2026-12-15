<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_113 extends App_module_migration
{
    public function up()
    {
        require(__DIR__ . '/../install.php');

        $CI = &get_instance();

        $db_prefix             = db_prefix();
        $pivot_table           = $db_prefix . 'purchase_order_delivery_notes';
        $purchase_orders_table = $db_prefix . 'purchase_orders';
        $delivery_notes_table  = $db_prefix . 'delivery_notes';

        // Only proceed if the purchase_orders exist
        if (!$CI->db->table_exists($purchase_orders_table) || !$CI->db->table_exists($pivot_table)) {
            return;
        }

        // Only proceed if the old delivery_noteid column still exists on purchase_orders
        if (!$CI->db->field_exists('delivery_noteid', $purchase_orders_table)) {
            return;
        }

        // Move existing purchase_order->delivery_noteid relations into the pivot table.
        // Uses INSERT IGNORE to avoid duplicates if the migration is re-run.
        $CI->db->query("
            INSERT IGNORE INTO `{$pivot_table}` (`purchase_order_id`, `delivery_note_id`, `created_at`)
            SELECT po.`id`, po.`delivery_noteid`, NOW()
            FROM `{$purchase_orders_table}` po
            INNER JOIN `{$delivery_notes_table}` dn ON dn.`id` = po.`delivery_noteid`
            WHERE po.`delivery_noteid` IS NOT NULL
        ");
    }

    public function down()
    {
    }
}
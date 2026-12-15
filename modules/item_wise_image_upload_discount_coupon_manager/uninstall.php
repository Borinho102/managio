<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Uninstall module - Drop item_line_images table
 */
$CI = &get_instance();

$images_table = db_prefix() . 'item_line_images';

// Drop the images table
if ($CI->db->table_exists($images_table)) {
    try {
        $CI->db->query("DROP TABLE IF EXISTS `" . $images_table . "`;");
        log_activity('Item Line Discount and Image Module: Dropped item_line_images table');
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error dropping item_line_images table - ' . $e->getMessage());
    }
}

require_once __DIR__ . '/helpers/license_helper.php';

if (function_exists('delete_option')) {
    module_license_delete_options('item_wise_image_upload_discount_coupon_manager');
}


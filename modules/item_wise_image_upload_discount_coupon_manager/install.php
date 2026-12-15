<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Install module - Create table for item line images (supports multiple images)
 */
$CI = &get_instance();

$db_debug_prev = $CI->db->db_debug;
$CI->db->db_debug = false;

$decimal_places = 2;
if (function_exists('get_decimal_places')) {
    $dp = (int) get_decimal_places();
    if ($dp >= 0 && $dp <= 8) {
        $decimal_places = $dp;
    }
}

/**
 * @param object $CI
 * @param string $table
 * @return array
 */
$iw_list_fields = function ($CI, $table) {
    try {
        $columns = $CI->db->list_fields($table);
        return is_array($columns) ? $columns : [];
    } catch (Throwable $e) {
        return [];
    }
};

/**
 * @param object $CI
 * @param string $table
 * @param string $sql
 * @param string $log_ok
 */
$iw_query = function ($CI, $sql, $log_ok = '') {
    $ok = $CI->db->query($sql);
    $err = $CI->db->error();
    if (!$ok || (is_array($err) && !empty($err['code']))) {
        $msg = is_array($err) ? ($err['message'] ?? json_encode($err)) : 'query failed';
        log_activity('Item Line Discount and Image Module: SQL error - ' . $msg);
        return false;
    }
    if ($log_ok !== '') {
        log_activity($log_ok);
    }
    return true;
};

/**
 * @param array $columns
 * @param string $after_col
 * @return string
 */
$iw_after = function (array $columns, $after_col) {
    return in_array($after_col, $columns, true) ? (' AFTER `' . $after_col . '`') : '';
};

// Create table for item line images
$images_table = db_prefix() . 'item_line_images';

$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($images_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

log_activity('Item Line Discount and Image Module: Checking table ' . $images_table . ' - Exists: ' . ($table_exists ? 'yes' : 'no'));

if (!$table_exists) {
    $create_table_sql = "CREATE TABLE IF NOT EXISTS `" . $CI->db->escape_str($images_table) . "` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `item_id` int(11) NOT NULL,
        `type` varchar(50) DEFAULT 'item',
        `file_name` varchar(255) NOT NULL,
        `original_name` varchar(255) DEFAULT NULL,
        `file_size` int(11) DEFAULT NULL,
        `file_type` varchar(50) DEFAULT NULL,
        `display_order` int(11) DEFAULT 0,
        `date_created` datetime NOT NULL,
        `created_by` int(11) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `item_id` (`item_id`),
        KEY `type` (`type`),
        KEY `display_order` (`display_order`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";

    $iw_query($CI, $create_table_sql, 'Item Line Discount and Image Module: Successfully created table ' . $images_table);
} else {
    log_activity('Item Line Discount and Image Module: Table ' . $images_table . ' already exists');

    $columns = $iw_list_fields($CI, $images_table);

    if (!in_array('display_order', $columns, true)) {
        $sql = "ALTER TABLE `" . $CI->db->escape_str($images_table) . "`
            ADD COLUMN `display_order` int(11) DEFAULT 0" . $iw_after($columns, 'file_type') . ",
            ADD KEY `display_order` (`display_order`)";
        $iw_query($CI, $sql, 'Item Line Discount and Image Module: Added display_order column');
        $columns = $iw_list_fields($CI, $images_table);
    }

    if (!in_array('type', $columns, true)) {
        $sql = "ALTER TABLE `" . $CI->db->escape_str($images_table) . "`
            ADD COLUMN `type` varchar(50) DEFAULT 'item'" . $iw_after($columns, 'item_id') . ",
            ADD KEY `type` (`type`)";
        $iw_query($CI, $sql, 'Item Line Discount and Image Module: Added type column');
    }
}

// Create upload directory if it doesn't exist
$upload_path = FCPATH . 'uploads/item_line_images/';
if (!is_dir($upload_path)) {
    @mkdir($upload_path, 0755, true);
    $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
    $htaccess_content .= "    Order allow,deny\n";
    $htaccess_content .= "    Allow from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    Order deny,allow\n";
    $htaccess_content .= "    Deny from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    @file_put_contents($upload_path . '.htaccess', $htaccess_content);
}

$thumbs_path = FCPATH . 'uploads/item_line_images/thumbs/';
if (!is_dir($thumbs_path)) {
    @mkdir($thumbs_path, 0755, true);
    $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
    $htaccess_content .= "    Order allow,deny\n";
    $htaccess_content .= "    Allow from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    Order deny,allow\n";
    $htaccess_content .= "    Deny from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    @file_put_contents($thumbs_path . '.htaccess', $htaccess_content);
}

// Add discount column to itemable table if it doesn't exist
$itemable_table = db_prefix() . 'itemable';
$columns = $iw_list_fields($CI, $itemable_table);

if (!in_array('discount', $columns, true)) {
    $sql = "ALTER TABLE `" . $CI->db->escape_str($itemable_table) . "`
        ADD COLUMN `discount` decimal(15," . $decimal_places . ") DEFAULT 0.00" . $iw_after($columns, 'rate');
    if ($iw_query($CI, $sql, 'Item Line Discount and Image Module: Added discount column to itemable table')) {
        $columns[] = 'discount';
    }
} else {
    log_activity('Item Line Discount and Image Module: Discount column already exists in itemable table');
}

if (!in_array('discount_type', $columns, true)) {
    $sql = "ALTER TABLE `" . $CI->db->escape_str($itemable_table) . "`
        ADD COLUMN `discount_type` varchar(20) DEFAULT 'percent'" . $iw_after($columns, 'discount');
    $iw_query($CI, $sql, 'Item Line Discount and Image Module: Added discount_type column to itemable table');
} else {
    log_activity('Item Line Discount and Image Module: Discount_type column already exists in itemable table');
}

// Create coupons table
$coupons_table = db_prefix() . 'item_line_coupons';
$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($coupons_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

if (!$table_exists) {
    $create_table_sql = "CREATE TABLE IF NOT EXISTS `" . $CI->db->escape_str($coupons_table) . "` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `code` varchar(50) NOT NULL,
        `discount_type` varchar(20) DEFAULT 'percent',
        `discount_value` decimal(15," . $decimal_places . ") NOT NULL,
        `min_amount` decimal(15," . $decimal_places . ") DEFAULT 0.00,
        `max_uses` int(11) DEFAULT NULL,
        `used_count` int(11) DEFAULT 0,
        `valid_from` date DEFAULT NULL,
        `valid_until` date DEFAULT NULL,
        `active` tinyint(1) DEFAULT 1,
        `description` text DEFAULT NULL,
        `date_created` datetime NOT NULL,
        `created_by` int(11) DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `code` (`code`),
        KEY `active` (`active`),
        KEY `valid_until` (`valid_until`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";

    $iw_query($CI, $create_table_sql, 'Item Line Discount and Image Module: Successfully created coupons table');
} else {
    log_activity('Item Line Discount and Image Module: Coupons table already exists');
}

// Create coupon usage tracking table
$coupon_usage_table = db_prefix() . 'item_line_coupon_usage';
$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($coupon_usage_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

if (!$table_exists) {
    $create_table_sql = "CREATE TABLE IF NOT EXISTS `" . $CI->db->escape_str($coupon_usage_table) . "` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `coupon_id` int(11) NOT NULL,
        `rel_id` int(11) NOT NULL,
        `rel_type` varchar(20) NOT NULL,
        `discount_amount` decimal(15," . $decimal_places . ") NOT NULL,
        `used_by` int(11) DEFAULT NULL,
        `date_used` datetime NOT NULL,
        PRIMARY KEY (`id`),
        KEY `coupon_id` (`coupon_id`),
        KEY `rel_id` (`rel_id`, `rel_type`),
        KEY `date_used` (`date_used`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";

    $iw_query($CI, $create_table_sql, 'Item Line Discount and Image Module: Successfully created coupon usage table');
} else {
    log_activity('Item Line Discount and Image Module: Coupon usage table already exists');
}

// Add coupon_code and coupon_discount columns to invoices, proposals, and estimates tables
$tables_to_update = ['invoices', 'proposals', 'estimates'];
foreach ($tables_to_update as $table_name) {
    $table = db_prefix() . $table_name;
    $columns = $iw_list_fields($CI, $table);
    if (empty($columns)) {
        log_activity('Item Line Discount and Image Module: Skipping missing table ' . $table_name);
        continue;
    }

    if (!in_array('coupon_code', $columns, true)) {
        $sql = "ALTER TABLE `" . $CI->db->escape_str($table) . "`
            ADD COLUMN `coupon_code` varchar(50) DEFAULT NULL" . $iw_after($columns, 'discount_total');
        if ($iw_query($CI, $sql, 'Item Line Discount and Image Module: Added coupon_code column to ' . $table_name . ' table')) {
            $columns[] = 'coupon_code';
        }
    }

    if (!in_array('coupon_discount', $columns, true)) {
        $sql = "ALTER TABLE `" . $CI->db->escape_str($table) . "`
            ADD COLUMN `coupon_discount` decimal(15," . $decimal_places . ") DEFAULT 0.00" . $iw_after($columns, 'coupon_code');
        $iw_query($CI, $sql, 'Item Line Discount and Image Module: Added coupon_discount column to ' . $table_name . ' table');
    }
}

$CI->db->db_debug = $db_debug_prev;

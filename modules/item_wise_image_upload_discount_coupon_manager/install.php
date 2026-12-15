<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Install module - Create table for item line images (supports multiple images)
 */
$CI = &get_instance();

// Create table for item line images
$images_table = db_prefix() . 'item_line_images';

// Use direct SQL query to check if table exists (more reliable than table_exists())
$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($images_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

log_activity('Item Line Discount and Image Module: Checking table ' . $images_table . ' - Exists: ' . ($table_exists ? 'yes' : 'no'));

if (!$table_exists) {
    // Try to create table using direct SQL (most reliable method)
    try {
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
        
        $CI->db->query($create_table_sql);
        
        // Verify table was created
        $verify_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($images_table) . "'";
        $verify_result = $CI->db->query($verify_query);
        if ($verify_result && $verify_result->num_rows() > 0) {
            log_activity('Item Line Discount and Image Module: Successfully created and verified table ' . $images_table);
        } else {
            log_activity('Item Line Discount and Image Module: WARNING - Table creation query executed but table not found after creation');
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error creating table with direct SQL - ' . $e->getMessage());
        
        // Fallback to dbforge
        try {
            $CI->load->dbforge();
            
            $fields = [
                'id' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                    'auto_increment' => true,
                ],
                'item_id' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'unsigned' => true,
                ],
                'file_name' => [
                    'type' => 'VARCHAR',
                    'constraint' => 255,
                ],
                'original_name' => [
                    'type' => 'VARCHAR',
                    'constraint' => 255,
                    'null' => true,
                ],
                'file_size' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'file_type' => [
                    'type' => 'VARCHAR',
                    'constraint' => 50,
                    'null' => true,
                ],
                'display_order' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'date_created' => [
                    'type' => 'DATETIME',
                ],
                'created_by' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
            ];
            
            $CI->dbforge->add_field($fields);
            $CI->dbforge->add_key('id', true);
            $CI->dbforge->add_key('item_id');
            $CI->dbforge->add_key('display_order');
            $CI->dbforge->create_table($images_table, true);
            
            log_activity('Item Line Discount and Image Module: Created table using dbforge fallback');
        } catch (Exception $e2) {
            log_activity('Item Line Discount and Image Module: Failed to create table with both methods - ' . $e2->getMessage());
        }
    }
} else {
    log_activity('Item Line Discount and Image Module: Table ' . $images_table . ' already exists');
    
    // Check if display_order column exists (for upgrades from single image)
    try {
        $columns = $CI->db->list_fields($images_table);
        if (!is_array($columns)) {
            $columns = [];
        }
        
        if (!in_array('display_order', $columns)) {
            try {
                $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($images_table) . "` 
                    ADD COLUMN `display_order` int(11) DEFAULT 0 AFTER `file_type`,
                    ADD KEY `display_order` (`display_order`);");
                log_activity('Item Line Discount and Image Module: Added display_order column');
            } catch (Exception $e) {
                log_activity('Item Line Discount and Image Module: Error adding display_order column - ' . $e->getMessage());
            }
        }
        
        // Check if type column exists
        if (!in_array('type', $columns)) {
            try {
                $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($images_table) . "` 
                    ADD COLUMN `type` varchar(50) DEFAULT 'item' AFTER `item_id`,
                    ADD KEY `type` (`type`);");
                log_activity('Item Line Discount and Image Module: Added type column');
            } catch (Exception $e) {
                log_activity('Item Line Discount and Image Module: Error adding type column - ' . $e->getMessage());
            }
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error checking table columns - ' . $e->getMessage());
    }
}

// Create upload directory if it doesn't exist
$upload_path = FCPATH . 'uploads/item_line_images/';
if (!is_dir($upload_path)) {
    mkdir($upload_path, 0755, true);
    // Create .htaccess - allow images but deny scripts
    $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
    $htaccess_content .= "    Order allow,deny\n";
    $htaccess_content .= "    Allow from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    Order deny,allow\n";
    $htaccess_content .= "    Deny from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    file_put_contents($upload_path . '.htaccess', $htaccess_content);
}

// Create thumbs directory
$thumbs_path = FCPATH . 'uploads/item_line_images/thumbs/';
if (!is_dir($thumbs_path)) {
    mkdir($thumbs_path, 0755, true);
    // Create .htaccess - allow images but deny scripts
    $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
    $htaccess_content .= "    Order allow,deny\n";
    $htaccess_content .= "    Allow from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    Order deny,allow\n";
    $htaccess_content .= "    Deny from all\n";
    $htaccess_content .= "</FilesMatch>\n";
    file_put_contents($thumbs_path . '.htaccess', $htaccess_content);
}

// Add discount column to itemable table if it doesn't exist
$itemable_table = db_prefix() . 'itemable';
try {
    $columns = $CI->db->list_fields($itemable_table);
    if (!is_array($columns)) {
        $columns = [];
    }
    
    if (!in_array('discount', $columns)) {
        try {
            $decimal_places = get_decimal_places();
            $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($itemable_table) . "` 
                ADD COLUMN `discount` decimal(15," . $decimal_places . ") DEFAULT 0.00 AFTER `rate`;");
            log_activity('Item Line Discount and Image Module: Added discount column to itemable table');
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image Module: Error adding discount column - ' . $e->getMessage());
        }
    } else {
        log_activity('Item Line Discount and Image Module: Discount column already exists in itemable table');
    }
    
    // Add discount_type column to itemable table if it doesn't exist
    if (!in_array('discount_type', $columns)) {
        try {
            $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($itemable_table) . "` 
                ADD COLUMN `discount_type` varchar(20) DEFAULT 'percent' AFTER `discount`;");
            log_activity('Item Line Discount and Image Module: Added discount_type column to itemable table');
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image Module: Error adding discount_type column - ' . $e->getMessage());
        }
    } else {
        log_activity('Item Line Discount and Image Module: Discount_type column already exists in itemable table');
    }
} catch (Exception $e) {
    log_activity('Item Line Discount and Image Module: Error checking itemable table columns - ' . $e->getMessage());
}

// Create coupons table
$coupons_table = db_prefix() . 'item_line_coupons';
$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($coupons_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

if (!$table_exists) {
    try {
        $decimal_places = get_decimal_places();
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
        
        $CI->db->query($create_table_sql);
        log_activity('Item Line Discount and Image Module: Successfully created coupons table');
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error creating coupons table - ' . $e->getMessage());
    }
} else {
    log_activity('Item Line Discount and Image Module: Coupons table already exists');
}

// Create coupon usage tracking table
$coupon_usage_table = db_prefix() . 'item_line_coupon_usage';
$table_check_query = "SHOW TABLES LIKE '" . $CI->db->escape_str($coupon_usage_table) . "'";
$table_exists_result = $CI->db->query($table_check_query);
$table_exists = ($table_exists_result && $table_exists_result->num_rows() > 0);

if (!$table_exists) {
    try {
        $create_table_sql = "CREATE TABLE IF NOT EXISTS `" . $CI->db->escape_str($coupon_usage_table) . "` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `coupon_id` int(11) NOT NULL,
            `rel_id` int(11) NOT NULL,
            `rel_type` varchar(20) NOT NULL,
            `discount_amount` decimal(15," . get_decimal_places() . ") NOT NULL,
            `used_by` int(11) DEFAULT NULL,
            `date_used` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `coupon_id` (`coupon_id`),
            KEY `rel_id` (`rel_id`, `rel_type`),
            KEY `date_used` (`date_used`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";
        
        $CI->db->query($create_table_sql);
        log_activity('Item Line Discount and Image Module: Successfully created coupon usage table');
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error creating coupon usage table - ' . $e->getMessage());
    }
} else {
    log_activity('Item Line Discount and Image Module: Coupon usage table already exists');
}

// Add coupon_code and coupon_discount columns to invoices, proposals, and estimates tables
$tables_to_update = ['invoices', 'proposals', 'estimates'];
foreach ($tables_to_update as $table_name) {
    $table = db_prefix() . $table_name;
    try {
        $columns = $CI->db->list_fields($table);
        if (!is_array($columns)) {
            $columns = [];
        }
        
        if (!in_array('coupon_code', $columns)) {
            try {
                $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($table) . "` 
                    ADD COLUMN `coupon_code` varchar(50) DEFAULT NULL AFTER `discount_total`;");
                log_activity('Item Line Discount and Image Module: Added coupon_code column to ' . $table_name . ' table');
            } catch (Exception $e) {
                log_activity('Item Line Discount and Image Module: Error adding coupon_code column to ' . $table_name . ' - ' . $e->getMessage());
            }
        }
        
        if (!in_array('coupon_discount', $columns)) {
            try {
                $decimal_places = get_decimal_places();
                $CI->db->query("ALTER TABLE `" . $CI->db->escape_str($table) . "` 
                    ADD COLUMN `coupon_discount` decimal(15," . $decimal_places . ") DEFAULT 0.00 AFTER `coupon_code`;");
                log_activity('Item Line Discount and Image Module: Added coupon_discount column to ' . $table_name . ' table');
            } catch (Exception $e) {
                log_activity('Item Line Discount and Image Module: Error adding coupon_discount column to ' . $table_name . ' - ' . $e->getMessage());
            }
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image Module: Error checking ' . $table_name . ' table columns - ' . $e->getMessage());
    }
}



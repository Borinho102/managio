<?php
defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();

if (!$CI->db->table_exists(db_prefix() . 'impersonation_log')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "impersonation_log` (
      `id` INT(11) NOT NULL AUTO_INCREMENT,
      `impersonator_id` INT(11) NOT NULL,
      `impersonator_type` VARCHAR(50) NOT NULL DEFAULT 'staff',
      `impersonated_id` INT(11) NOT NULL,
      `impersonated_type` VARCHAR(50) NOT NULL,
      `ip_address` VARCHAR(45) DEFAULT NULL,
      `user_agent` VARCHAR(255) DEFAULT NULL,
      `start_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `end_time` DATETIME DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
}

if (!$CI->db->table_exists(db_prefix() . 'impersonation_activity_log')) {
    $CI->db->query('CREATE TABLE `' . db_prefix() . "impersonation_activity_log` (
      `id` INT(11) NOT NULL AUTO_INCREMENT,
      
      -- Who performed the action
      `impersonation_id` INT(11) NOT NULL,
      
      -- Context
      `module` VARCHAR(100) DEFAULT NULL,               -- e.g. 'invoices', 'contracts', 'projects'
      `action` VARCHAR(100) DEFAULT NULL,               -- e.g. 'created', 'updated', 'deleted', 'viewed'
      `reference_id` INT(11) DEFAULT NULL,          -- ID of the entity (invoice_id, contract_id, etc.)
      `reference_name` VARCHAR(191) DEFAULT NULL,   -- Optional readable name (Invoice #1001, Contract X)
      
      -- Extra details
      `hook` VARCHAR(255) DEFAULT NULL,             -- For updates: JSON with new values
      `details` LONGTEXT DEFAULT NULL,             -- For updates: JSON with new values
      
      -- System details
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      
      PRIMARY KEY (`id`),
      KEY `impersonation_id` (`impersonation_id`),
      KEY `module` (`module`),
      KEY `action` (`action`)
    ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
}

add_option('impersonation_disable', '0');
add_option('impersonation_enabled_customers', '1');
add_option('impersonation_enabled_staff', '1');
add_option('impersonation_enabled_quick_impersonation', '0');
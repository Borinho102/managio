<?php defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_200 extends App_module_migration
{
    public function up()
    {
        $CI =& get_instance();
        $table = db_prefix() . 'impersonation_log';

        // Add 'user_agent' column if it doesn't exist
        if (!$CI->db->field_exists('user_agent', $table))
        {
            $CI->db->query("ALTER TABLE `$table` 
                ADD `user_agent` VARCHAR(255) DEFAULT NULL AFTER `ip_address`");
        }

        if (!$CI->db->table_exists(db_prefix() . 'impersonation_activity_log'))
        {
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
    }
}
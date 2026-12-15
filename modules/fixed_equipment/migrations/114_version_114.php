<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_114 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
     	
     	add_option('fe_work_order_prefix', '#WO');
		add_option('fe_next_work_order_number', 1);


		if (!$CI->db->table_exists(db_prefix() . 'fe_work_orders')) {
			$CI->db->query('CREATE TABLE `' . db_prefix() . "fe_work_orders` (
			`id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
			`maintenance_id` int(11) NOT NULL,
			`asset_maintenance_id` int(11) NOT NULL,
			`work_order_number` TEXT NULL, 
			`prefix` TEXT NULL,     
			`number` int(11) NOT NULL,
			`work_description` TEXT NULL,
			`required_by_date` DATE NULL,
			`reported_by_date` DATE NULL,
			`actual_start_date` DATETIME NULL,                
			`actual_end_date`  DATETIME NULL,                
			`work_type`  TEXT NULL,                
			`work_status`  TEXT NULL,  
			`work_priority`  TEXT NULL,
			`system_type`  TEXT NULL,  
			`reported_by`  INT(11) NULL,  
			`assigned_to`  INT(11) NULL,
			`failure_type`  TEXT NULL,   
			`remedy_type`  TEXT NULL,
			`parent_location`  TEXT NULL,   
			`reference_report`  TEXT NULL, 
			`created_by`  INT(11) NULL, 
			`created_at` DATE NULL,
			PRIMARY KEY (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
		}

		if (!$CI->db->table_exists(db_prefix() . 'fe_remedy_types')) {
			$CI->db->query('CREATE TABLE `' . db_prefix() . "fe_remedy_types` (
			`id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
			`name` TEXT NOT NULL,
			`created_by`  INT(11) NULL, 
			`created_at`  DATE NULL,
			PRIMARY KEY (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ';');
		}
	}
}
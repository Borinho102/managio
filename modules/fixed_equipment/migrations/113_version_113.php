<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_113 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
     	
     	if ($CI->db->table_exists(db_prefix() . 'fe_assets')) {
		  if (!$CI->db->field_exists('acc_mapping' ,db_prefix() . 'fe_assets')) {
		    $CI->db->query("ALTER TABLE `" . db_prefix() . "fe_assets`
		      ADD COLUMN `acc_mapping` tinyint(1) NOT NULL DEFAULT '0'
		      ");
		  }
		}
		if ($CI->db->table_exists(db_prefix() . 'fe_asset_maintenances')) {
		  if (!$CI->db->field_exists('acc_mapping' ,db_prefix() . 'fe_asset_maintenances')) {
		    $CI->db->query("ALTER TABLE `" . db_prefix() . "fe_asset_maintenances`
		      ADD COLUMN `acc_mapping` tinyint(1) NOT NULL DEFAULT '0'
		      ");
		  }
		}
		if ($CI->db->table_exists(db_prefix() . 'fe_depreciation_items')) {
		  if (!$CI->db->field_exists('acc_mapping' ,db_prefix() . 'fe_depreciation_items')) {
		    $CI->db->query("ALTER TABLE `" . db_prefix() . "fe_depreciation_items`
		      ADD COLUMN `acc_mapping` tinyint(1) NOT NULL DEFAULT '0'
		      ");
		  }
		}
	}
}
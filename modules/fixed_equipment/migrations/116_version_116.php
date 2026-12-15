<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_116 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
		
		if (!$CI->db->field_exists('vehicle_id' ,db_prefix() . 'fe_checkin_assets')) {
			$CI->db->query('ALTER TABLE `' . db_prefix() . 'fe_checkin_assets`
			ADD COLUMN `vehicle_id` int(11) NULL
			');
		}

	}
}
<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_110 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
		if (!$CI->db->field_exists('shipping_fee' ,db_prefix() . 'invoices')) {
          $CI->db->query('ALTER TABLE `' . db_prefix() . 'invoices`
              ADD COLUMN `shipping_fee` DECIMAL(15,2) NULL DEFAULT "0.00"
              ');
      }

      if (!$CI->db->field_exists('woo_order_number' ,db_prefix() . 'invoices')) { 
          $CI->db->query('ALTER TABLE `' . db_prefix() . "invoices`
              ADD COLUMN `woo_order_number` VARCHAR(200) null
              ;");
      }
  }
}



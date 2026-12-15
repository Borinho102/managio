<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_111 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
		 // V1.1.1
    add_option('fe_mark_old_delivery_note_created_packing_list', 0, 1);
  }
}
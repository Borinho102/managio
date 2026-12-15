<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_117 extends App_module_migration
{
    public function up()
    {
        // Seed Dynamic Document Labeling default options for existing installations
        add_option('dn_ddl_include_serial_number',  '0');
        add_option('dn_ddl_number_format_override',  '0');
        add_option('dn_ddl_unique_reference_check',  '1');
    }

    public function down()
    {
    }
}

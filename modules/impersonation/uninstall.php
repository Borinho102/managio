<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();
$CI->db->query('DROP TABLE IF EXISTS `' . db_prefix() . 'impersonation_log`');
$CI->db->query('DROP TABLE IF EXISTS `' . db_prefix() . 'impersonation_activity_log`');

delete_option('impersonation_disable');
delete_option('impersonation_enabled_customers');
delete_option('impersonation_enabled_staff');
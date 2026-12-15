<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();

// Add options
$options = [
    'delivery_note_prefix' => 'DN-',
    'next_delivery_note_number' => 1,
    'delete_only_on_last_delivery_note' => '1',
    'delivery_note_number_decrement_on_delete' => '1',
    'allow_staff_view_delivery_notes_assigned' => '1',
    'view_delivery_note_only_logged_in' => '0',
    'allow_delivery_note_signing_without_login' => '0',
    'show_sale_agent_on_delivery_notes' => '1',
    'show_project_on_delivery_note' => '1',
    'delivery_note_number_format' => 1,
    'delivery_notes_pipeline_limit' => '50',
    'default_delivery_notes_pipeline_sort' => 'pipeline_order',
    'default_delivery_notes_pipeline_sort_type' => 'asc',
    'predefined_clientnote_delivery_note' => '',
    'predefined_terms_delivery_note' => '',
    'show_pdf_signature_delivery_note' => '1',
    'delivery_note_accept_identity_confirmation' => '1',
    'delivery_note_signatory_allowed_fields' => json_encode(['name', 'date', 'ip']),
    'delivery_note_items_hidden_fields' => json_encode(['rate', 'amount', 'tax']),
    'delivery_note_allow_transfer_of_non_similar_custom_fields' => '1',
    'delivery_note_allow_creating_from_estimate' => '1',
    'delivery_note_allow_creating_from_invoice' => '1',
    'delivery_note_allow_creating_from_purchase_order' => '1',
    'delivery_note_allow_multiple_from_estimate' => '1',
    'delivery_note_allow_multiple_from_invoice' => '1',
    'delivery_note_allow_multiple_from_purchase_order' => '0',
    'delivery_note_source_display_layout' => 'default',
    'delivery_note_po_qty_mode' => 'tracking',
    'delivery_note_hide_zero_qty_items' => '0',
    'delivery_note_allow_convert_to_invoice' => '1',
    'show_delivery_note_status_widget_on_dashboard' => '1',
    'delivery_note_total_rows_hidden' => json_encode(['subtotal', 'discount', 'taxes', 'adjustment']),
    // Dynamic Document Labeling
    'delivery_note_ddl_enabled'       => '0',
    'dn_ddl_include_serial_number'    => '0',
    'dn_ddl_number_format_override'   => '0',
    'dn_ddl_unique_reference_check'   => '1',
];

foreach ($options as $name => $default_value) {
    add_option($name, $default_value);
}

if (
    get_option('delivery_note_source_display_layout') === ''
    && get_option('delivery_note_po_display_layout') !== ''
) {
    update_option('delivery_note_source_display_layout', get_option('delivery_note_po_display_layout'));
}

// Create tables
$table = db_prefix() . 'delivery_notes';
if (!$CI->db->table_exists($table)) {
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `sent` tinyint(1) NOT NULL DEFAULT '0',
            `datesend` datetime DEFAULT NULL,
            `clientid` int NOT NULL,
            `deleted_customer_name` varchar(100) DEFAULT NULL,
            `project_id` int NOT NULL DEFAULT '0',
            `number` int NOT NULL,
            `prefix` varchar(50) DEFAULT NULL,
            `number_format` int NOT NULL DEFAULT '0',
            `hash` varchar(32) DEFAULT NULL,
            `datecreated` datetime NOT NULL,
            `date` date NOT NULL,
            `currency` int NOT NULL,
            `subtotal` decimal(15,2) NOT NULL,
            `total_tax` decimal(15,2) NOT NULL DEFAULT '0.00',
            `total` decimal(15,2) NOT NULL,
            `adjustment` decimal(15,2) DEFAULT NULL,
            `addedfrom` int NOT NULL,
            `status` int NOT NULL DEFAULT '1',
            `clientnote` text,
            `adminnote` text,
            `discount_percent` decimal(15,2) DEFAULT '0.00',
            `discount_total` decimal(15,2) DEFAULT '0.00',
            `discount_type` varchar(30) DEFAULT NULL,
            `invoiceid` int DEFAULT NULL,
            `invoiced_date` datetime DEFAULT NULL,
            `terms` text,
            `reference_no` varchar(100) DEFAULT NULL,
            `sale_agent` int NOT NULL DEFAULT '0',
            `billing_street` varchar(200) DEFAULT NULL,
            `billing_city` varchar(100) DEFAULT NULL,
            `billing_state` varchar(100) DEFAULT NULL,
            `billing_zip` varchar(100) DEFAULT NULL,
            `billing_country` int DEFAULT NULL,
            `shipping_street` varchar(200) DEFAULT NULL,
            `shipping_city` varchar(100) DEFAULT NULL,
            `shipping_state` varchar(100) DEFAULT NULL,
            `shipping_zip` varchar(100) DEFAULT NULL,
            `shipping_country` int DEFAULT NULL,
            `include_shipping` tinyint(1) NOT NULL,
            `show_shipping_on_delivery_note` tinyint(1) NOT NULL DEFAULT '1',
            `show_quantity_as` int NOT NULL DEFAULT '1',
            `pipeline_order` int DEFAULT '1',
            `is_expiry_notified` int NOT NULL DEFAULT '0',
            `acceptance_firstname` varchar(50) DEFAULT NULL,
            `acceptance_lastname` varchar(50) DEFAULT NULL,
            `acceptance_email` varchar(100) DEFAULT NULL,
            `acceptance_date` datetime DEFAULT NULL,
            `acceptance_ip` varchar(40) DEFAULT NULL,
            `signature` varchar(40) DEFAULT NULL,
            `short_link` varchar(100) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `clientid` (`clientid`),
            KEY `currency` (`currency`),
            KEY `project_id` (`project_id`),
            KEY `sale_agent` (`sale_agent`),
            KEY `status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ";"
    );

    // Update last project avialble features to include the module. This ensure new projects have delivery notes enabled by defautl.
    $CI->load->model('projects_model');
    $last_project_settings = $CI->projects_model->get_last_project_settings();
    if (count($last_project_settings)) {
        $key                                          = array_search('available_features', array_column($last_project_settings, 'name'));
        $last_project_settings[$key]['value'] = unserialize($last_project_settings[$key]['value']);
        $last_project_id = $last_project_settings[$key]['project_id'];
        $last_project_features = $last_project_settings[$key]['value'];
        if (!in_array('delivery_notes', $last_project_features)) {
            $last_project_features['delivery_notes'] = 1;
            $new_last_project_features = serialize($last_project_features);
            $CI->projects_model->db->where('name', 'available_features');
            $CI->projects_model->db->where('project_id', $last_project_id);
            $CI->projects_model->db->update(db_prefix() . 'project_settings', ['value' => $new_last_project_features]);
        }
    }
}

if (!$CI->db->field_exists('created_by', $table)) {
    $CI->db->query("ALTER TABLE `$table` ADD `created_by` int DEFAULT NULL");
}

$table = db_prefix() . 'contacts';
if (!$CI->db->field_exists('delivery_note_emails', $table)) {
    $CI->db->query("ALTER TABLE `$table` ADD `delivery_note_emails` tinyint(1) NOT NULL DEFAULT '1'");
}

$table = db_prefix() . 'estimates';
if (!$CI->db->field_exists('delivery_noteid', $table)) {
    $CI->db->query("ALTER TABLE `$table` ADD `delivery_noteid` int DEFAULT NULL");
}

$table = db_prefix() . 'invoices';
if (!$CI->db->field_exists('delivery_noteid', $table)) {
    $CI->db->query("ALTER TABLE `$table` ADD `delivery_noteid` VARCHAR(200) DEFAULT NULL");
}

// Create signatory tables
$table = db_prefix() . 'delivery_note_staff_signatures';
if (!$CI->db->table_exists($table)) {
    $CI->db->query(
        "CREATE TABLE IF NOT EXISTS `" . $table . "` (
            `id` int NOT NULL AUTO_INCREMENT,
            `staff_id` int NOT NULL,
            `delivery_noteid` int NOT NULL,
            `signature_title` varchar(100) NOT NULL,
            `acceptance_firstname` varchar(50) DEFAULT NULL,
            `acceptance_lastname` varchar(50) DEFAULT NULL,
            `acceptance_email` varchar(100) DEFAULT NULL,
            `acceptance_date` datetime DEFAULT NULL,
            `acceptance_ip` varchar(40) DEFAULT NULL,
            `signature` varchar(40) DEFAULT NULL,
            `datecreated` datetime NOT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ";"
    );
}

if ($CI->db->table_exists($table) && $CI->db->field_exists('delivery_note_id', $table)) {
    $CI->db->query("ALTER TABLE `$table` CHANGE `delivery_note_id` `delivery_noteid` INT NOT NULL");
}

$email_templates = [];
$email_templates[] = [
    'type' => 'delivery_note',
    'slug' => 'delivery-note-send-to-client',
    'name' => 'Send Delivery Note to Customer',
    'subject' => 'Delivery Note # {delivery_note_number}',
    'message' => '<span style="font-size: 12pt;">Dear {contact_firstname} {contact_lastname},</span><br /><br /><span style="font-size: 12pt;">Please find the attached delivery note <strong># {delivery_note_number}</strong></span><br /><br /><span style="font-size: 12pt;"><strong>Delivery Note status:</strong> {delivery_note_status}</span><br /><br /><span style="font-size: 12pt;">You can view the delivery note on the following link: <a href="{delivery_note_link}">{delivery_note_number}</a></span><br /><br /><span style="font-size: 12pt;">We look forward to your communication.</span><br /><br /><span style="font-size: 12pt;">Kind Regards,</span><br /><span style="font-size: 12pt;">{email_signature}<br /></span>'
];

$email_templates[] = [
    'type' => 'delivery_note',
    'slug' => 'delivery-note-cancelled-to-staff',
    'name' => 'Delivery Note Cancelled (Sent to Staff)',
    'subject' => 'Cancelled Delivery Note Notification',
    'message' => '<span style="font-size: 12pt;">Hello {staff_firstname} {staff_lastname},</span><br /><br /><span style="font-size: 12pt;">The delivery note with number <strong># {delivery_note_number}</strong> has been marked as cancelled by {editor_firstname} {editor_staff_lastname}</span><br /><br /><span style="font-size: 12pt;">You can view the details on the following link: <a href="{delivery_note_link}">{delivery_note_number}</a></span><br /><br /><span style="font-size: 12pt;">{email_signature}</span>',
];

$email_templates[] = [
    'type' => 'delivery_note',
    'slug' => 'delivery-note-delivered-to-staff',
    'name' => 'Delivery Note Delivered (Sent to Staff)',
    'subject' => 'Delivered Delivery Note Notification',
    'message' => '<span style="font-size: 12pt;">Hello {staff_firstname} {staff_lastname},</span><br /><br /><span style="font-size: 12pt;">The delivery note with number <strong># {delivery_note_number}</strong> has been marked as delivered by {editor_staff_firstname} {editor_staff_lastname}</span><br /><br /><span style="font-size: 12pt;">You can view the details on the following link: <a href="{delivery_note_link}">{delivery_note_number}</a></span><br /><br /><span style="font-size: 12pt;">{email_signature}</span>',
];

$email_templates[] = [
    'type' => 'delivery_note',
    'slug' => 'delivery-note-status-updated-to-staff',
    'name' => 'Delivery Note Status Updated (Sent to Staff)',
    'subject' => 'Delivery Note Status Change Notification',
    'message' => '<span style="font-size: 12pt;">Hello {staff_firstname} {staff_lastname},</span><br /><br /><span style="font-size: 12pt;">The delivery note with number <strong># {delivery_note_number}</strong> has been marked as <b>{delivery_note_status}</b> by {editor_staff_firstname} {editor_staff_lastname}</span><br /><br /><span style="font-size: 12pt;">You can view the details on the following link: <a href="{delivery_note_link}">{delivery_note_number}</a></span><br /><br /><span style="font-size: 12pt;">{email_signature}</span>',
];

$CI->load->model('emails_model');
$fromname = '{companyname} | CRM';
foreach ($email_templates as $t) {
    //this helper check buy slug and create if not exist by slug
    create_email_template($t['subject'], $t['message'], $t['type'], $t['name'], $t['slug']);
}

// Add delivery notes to default contact permission list
$default_contact_permissions =  unserialize(get_option('default_contact_permissions'));
if (!in_array(DELIVERY_NOTE_MODULE_CONTACT_PERMISSION_ID, $default_contact_permissions)) {
    $default_contact_permissions[] = DELIVERY_NOTE_MODULE_CONTACT_PERMISSION_ID;
    $default_contact_permissions = serialize($default_contact_permissions);
    update_option('default_contact_permissions', $default_contact_permissions);
}

_maybe_create_upload_path(get_upload_path_by_type(DELIVERY_NOTE_MODULE_NAME));

// Table to store per-item remaining snapshot at the time a DN is created/updated
$remaining_table = db_prefix() . 'delivery_note_item_remaining';
if (!$CI->db->table_exists($remaining_table)) {
    $CI->db->query("
        CREATE TABLE IF NOT EXISTS `{$remaining_table}` (
            `id` int NOT NULL AUTO_INCREMENT,
            `delivery_note_id` int NOT NULL,
            `item_id` int NOT NULL,
            `remaining_qty` decimal(15,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_dn_item` (`delivery_note_id`, `item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ";
    ");
}

$source_relations_table = db_prefix() . 'delivery_note_source_relations';
if (!$CI->db->table_exists($source_relations_table)) {
    $CI->db->query("
        CREATE TABLE IF NOT EXISTS `{$source_relations_table}` (
            `id` int NOT NULL AUTO_INCREMENT,
            `source_type` varchar(50) NOT NULL,
            `source_id` int NOT NULL,
            `delivery_note_id` int NOT NULL,
            `created_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_source_delivery_note` (`source_type`, `source_id`, `delivery_note_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ";
    ");
}

$source_item_map_table = db_prefix() . 'delivery_note_source_item_map';
if (!$CI->db->table_exists($source_item_map_table)) {
    $CI->db->query("
        CREATE TABLE IF NOT EXISTS `{$source_item_map_table}` (
            `id` int NOT NULL AUTO_INCREMENT,
            `dn_item_id` int NOT NULL,
            `source_item_id` int NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_dn_item_id` (`dn_item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=" . $CI->db->char_set . ";
    ");
}

if ($CI->db->table_exists(db_prefix() . 'estimates') && $CI->db->table_exists($source_relations_table)) {
    $CI->db->query("
        INSERT IGNORE INTO `{$source_relations_table}` (`source_type`, `source_id`, `delivery_note_id`, `created_at`)
        SELECT 'estimate', `id`, `delivery_noteid`, NOW()
        FROM `" . db_prefix() . "estimates`
        WHERE `delivery_noteid` IS NOT NULL
    ");
}
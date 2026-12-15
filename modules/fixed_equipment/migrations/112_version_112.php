<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_112 extends App_module_migration
{
	public function up()
	{    
		$CI = &get_instance();
     // V1.1.2
		create_email_template("Issue Status Changed", '<p><span style="font-size: 12pt;">Hi {staff_firstname}</span><br><br><span style="font-size: 12pt;"><strong>Issue</strong> has been changed status to <strong>{status}</strong></span><br><br><span style="font-size: 12pt;"><strong>Name:</strong> {issue_id}</span><br><span style="font-size: 12pt;">You can view the Issue on the following link: <a href="{issue_url}">{issue_id}</a></span><br><br><span style="font-size: 12pt;">Kind Regards,</span><br><span style="font-size: 12pt;">{email_signature}</span></p>', "fixed_equipment", "Issue Status Changed (Sent to Staff)", "issue-status-changed-sent-to-staff");

		create_email_template("Issue Status Changed", '<p><span style="font-size: 12pt;">Hi {contact_firstname} {contact_lastname}</span><br><br><span style="font-size: 12pt;"><strong>Issue</strong> has been changed status to <strong>{status}</strong></span><br><br><span style="font-size: 12pt;"><strong>Name:</strong> {issue_id}</span><br><span style="font-size: 12pt;">You can view the Issue on the following link: <a href="{issue_url}">{issue_id}</a></span><br><br><span style="font-size: 12pt;">Kind Regards,</span><br><span style="font-size: 12pt;">{email_signature}</span></p>', "fixed_equipment", "Issue Status Changed (Sent to Customer Contacts)", "issue-status-changed-sent-to-customer-contacts");

		create_email_template("New Issue Opened", '<p><span style="font-size: 12pt;">Hi {contact_firstname} {contact_lastname}</span><br /><br /><span style="font-size: 12pt;">New Issue has been opened related to Order {order_number}: {asset_id}</span><br /><br /><span style="font-size: 12pt;"><strong>Subject:</strong> {issue_subject}</span><span style="font-size: 12pt;"><br /></span><br /><span style="font-size: 12pt;"><strong>Issue message:</strong></span><br /><span style="font-size: 12pt;">{issue_summary}</span><br /><br /><span style="font-size: 12pt;">You can view the Issue on the following link: <a href="{issue_url}">#{issue_id}</a><br /><br />Kind Regards,</span><br /><span style="font-size: 12pt;">{email_signature}</span></p>', "fixed_equipment", "New Issue Opened (Opened by Staff, Sent to Customer)", "new-issue-opened-opened-by-staff-sent-to-customer");

		create_email_template("New Issue Created", '<p><span style="font-size: 12pt;">New Issue has been opened related to Order {order_number}: {asset_id}</span><br /><br /><span style="font-size: 12pt;"><strong>Subject:</strong> {issue_subject}</span><span style="font-size: 12pt;"><br /></span><br /><span style="font-size: 12pt;"><strong>Issue message:</strong></span><br /><span style="font-size: 12pt;">{issue_summary}</span><br /><br /><span style="font-size: 12pt;">You can view the Issue on the following link: <a href="{issue_url}">#{issue_id}</a><br /><br />Kind Regards,</span><br /><span style="font-size: 12pt;">{email_signature}</span></p>', "fixed_equipment", "New Issue Created (Opened by Customer, Sent to Staff Members)", "new-issue-created-opened-by-customer-sent-to-staff-members");
	}
}
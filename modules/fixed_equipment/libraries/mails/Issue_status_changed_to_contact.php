<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Issue_status_changed_to_contact extends App_mail_template
{

    protected $issue;


    public $slug = 'issue-status-changed-sent-to-customer-contacts';

    public function __construct($issue)
    {
        parent::__construct();

        $this->issue = $issue;


        // For SMS and merge fields for email
        $this->set_merge_fields('issue_status_changed_to_contact_merge_fields', $this->issue);
    }
    public function build()
    {
        $this->to($this->issue->contact_email);
    }
}

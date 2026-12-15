<?php

defined('BASEPATH') or exit('No direct script access allowed');

class New_issue_created_to_staff extends App_mail_template
{

    protected $issue;


    public $slug = 'new-issue-created-opened-by-customer-sent-to-staff-members';

    public function __construct($issue)
    {
        parent::__construct();

        $this->issue = $issue;


        // For SMS and merge fields for email
        $this->set_merge_fields('new_issue_created_to_staff_merge_fields', $this->issue);
    }
    public function build()
    {

        $this->to($this->issue->staff_email);
        
    }
}

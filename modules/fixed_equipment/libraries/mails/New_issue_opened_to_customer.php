<?php

defined('BASEPATH') or exit('No direct script access allowed');

class New_issue_opened_to_customer extends App_mail_template
{

    protected $issue;


    public $slug = 'new-issue-opened-opened-by-staff-sent-to-customer';

    public function __construct($issue)
    {
        parent::__construct();

        $this->issue = $issue;


        // For SMS and merge fields for email
        $this->set_merge_fields('new_issue_opened_to_customer_merge_fields', $this->issue);
    }
    public function build()
    {

        $this->to($this->issue->contact_email);
        
    }
}

<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Issue_status_changed extends App_mail_template
{

    protected $issue;
    public $slug = 'issue-status-changed-sent-to-staff';

    public function __construct($issue)
    {
        parent::__construct();

        $this->issue = $issue;

        // For SMS and merge fields for email
        $this->set_merge_fields('issue_status_changed_merge_fields', $this->issue);
    }
    public function build()
    {

        $this->to($this->issue->staff_email);
        
    }
}

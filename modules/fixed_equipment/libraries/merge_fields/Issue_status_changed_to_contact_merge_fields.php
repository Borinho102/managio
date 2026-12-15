<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Issue_status_changed_to_contact_merge_fields extends App_merge_fields
{
    public function build()
    {
        return [
            [
                'name'      => 'Contact Firstname',
                'key'       => '{contact_firstname}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],
            ],
            [
                'name'      => 'Contact Lastname',
                'key'       => '{contact_lastname}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],
            ],

            [
                'name'      => 'Issue Status',
                'key'       => '{status}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],
            [
                'name'      => 'Issue Number',
                'key'       => '{issue_id}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],
            [
                'name'      => 'Issue URL',
                'key'       => '{issue_url}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],
            [
                'name'      => 'Issue Subject',
                'key'       => '{issue_subject}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],
            [
                'name'      => 'Issue Brief Description',
                'key'       => '{issue_summary}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],
            [
                'name'      => 'Related Asset',
                'key'       => '{asset_id}',
                'available' => [
                ],

                'templates' => [
                    'issue-status-changed-sent-to-customer-contacts',
                ],

            ],

        ];
    }


    /**
     * Merge field for appointments
     * @param  mixed $teampassword 
     * @return array
     */
    public function format($issue)
    {
        $fields = [];

        if (!$issue) {
            return $fields;
        }

        $fields['{contact_firstname}']                  =  $issue->contact_firstname;
        $fields['{contact_lastname}']                  =  $issue->contact_lastname;
        $fields['{status}']                  =  $issue->status;
        $fields['{issue_id}']                  =  $issue->code;
        $fields['{issue_url}']                  =  site_url('fixed_equipment/fixed_equipment_client/issue_detail/'.$issue->id);
        $fields['{issue_subject}']                  =  $issue->ticket_subject;
        $fields['{issue_summary}']                  =  $issue->issue_summary;
        $fields['{asset_id}']                  =  fe_get_asset_model_name($issue->asset_id);

        return $fields;
    }


}

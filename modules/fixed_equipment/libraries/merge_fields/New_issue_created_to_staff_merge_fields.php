<?php

defined('BASEPATH') or exit('No direct script access allowed');

class New_issue_created_to_staff_merge_fields extends App_merge_fields
{
    public function build()
    {
        return [
            [
                'name'      => 'Staff Name (Assigned staff to handle the issue)',
                'key'       => '{staff_firstname}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],
            ],

            [
                'name'      => 'Order Number',
                'key'       => '{order_number}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Issue Status',
                'key'       => '{status}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Issue Number',
                'key'       => '{issue_id}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Issue URL',
                'key'       => '{issue_url}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Issue Subject',
                'key'       => '{issue_subject}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Issue Brief Description',
                'key'       => '{issue_summary}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
                ],

            ],
            [
                'name'      => 'Related Asset',
                'key'       => '{asset_id}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-created-opened-by-customer-sent-to-staff-members',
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

        $fields['{staff_firstname}']                  =  get_staff_full_name($issue->assigned_id);
        $fields['{order_number}']                  =  $issue->order_number;
        $fields['{status}']                  =  $issue->status;
        $fields['{issue_id}']                  =  $issue->code;
        $fields['{issue_url}']                  =   admin_url('fixed_equipment/issue_detail/'.$issue->id);
        $fields['{issue_subject}']                  =  $issue->ticket_subject;
        $fields['{issue_summary}']                  =  $issue->issue_summary;
        $fields['{asset_id}']                  =  fe_get_asset_model_name($issue->asset_id);

        return $fields;
    }


}

<?php

defined('BASEPATH') or exit('No direct script access allowed');

class New_issue_opened_to_customer_merge_fields extends App_merge_fields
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
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],
            ],
            [
                'name'      => 'Contact Lastname',
                'key'       => '{contact_lastname}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],
            ],
            [
                'name'      => 'Order Number',
                'key'       => '{order_number}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],
            ],

            [
                'name'      => 'Issue Status',
                'key'       => '{status}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],

            ],
            [
                'name'      => 'Issue Number',
                'key'       => '{issue_id}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],

            ],
            [
                'name'      => 'Issue URL',
                'key'       => '{issue_url}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],

            ],
            [
                'name'      => 'Issue Subject',
                'key'       => '{issue_subject}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],

            ],
            [
                'name'      => 'Issue Brief Description',
                'key'       => '{issue_summary}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
                ],

            ],
            [
                'name'      => 'Related Asset',
                'key'       => '{asset_id}',
                'available' => [
                ],

                'templates' => [
                    'new-issue-opened-opened-by-staff-sent-to-customer',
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
        $fields['{order_number}']                  =  $issue->order_number;
        $fields['{status}']                  =  $issue->status;
        $fields['{issue_id}']                  =  $issue->code;
        $fields['{issue_url}']                  =  site_url('fixed_equipment/fixed_equipment_client/issue_detail/'.$issue->id);
        $fields['{issue_subject}']                  =  $issue->ticket_subject;
        $fields['{issue_summary}']                  =  $issue->issue_summary;
        $fields['{asset_id}']                  =  fe_get_asset_model_name($issue->asset_id);

        return $fields;
    }


}

<?php

defined('BASEPATH') or exit('No direct script access allowed');

$aColumns = [
	'id',
	'code',
	'created_id',
	'created_type',
	'client_id',
	'cart_id',
	'assigned_id',
	'ticket_subject',
	'issue_summary',
	'ticket_type',
	
	'status',
	'datecreated',
];
$sIndexColumn = 'id';
$sTable = db_prefix() . 'fe_tickets';

$where = [];
$join= [];
$filter = [];


$client_filter = $this->ci->input->post('client_filter');
$category_filter = $this->ci->input->post('category_filter');
$priority_filter = $this->ci->input->post('priority_filter');
$ticket_status_filter = $this->ci->input->post('ticket_status_filter');

$statusIds = [];

foreach (fe_ticket_status() as $status) {
    if ($this->ci->input->post('issue_status_' . $status['id'])) {
        array_push($statusIds, $status['id']);
    }
}
if (count($statusIds) > 0) {
    array_push($filter, 'OR status IN ("' . implode('", "', $statusIds) . '")');
}

if (count($filter) > 0) {
    array_push($where, 'AND (' . prepare_dt_filter($filter) . ')');
}

if (isset($client_filter)) {
	$where_client_ft = '';
	foreach ($client_filter as $client_id) {
		if ($client_id != '') {
			if ($where_client_ft == '') {
				$where_client_ft .= 'AND ('.db_prefix().'fe_tickets.client_id = "' . $client_id . '"';
			} else {
				$where_client_ft .= ' or '.db_prefix().'fe_tickets.client_id = "' . $client_id . '"';
			}
		}
	}
	if ($where_client_ft != '') {
		$where_client_ft .= ')';
		array_push($where, $where_client_ft);
	}
}

if (isset($priority_filter)) {
	$where_priority_ft = '';
	foreach ($priority_filter as $priority_level) {
		if ($priority_level != '') {
			if ($where_priority_ft == '') {
				$where_priority_ft .= 'AND ('.db_prefix().'fe_tickets.priority_level = "' . $priority_level . '"';
			} else {
				$where_priority_ft .= ' or '.db_prefix().'fe_tickets.priority_level = "' . $priority_level . '"';
			}
		}
	}
	if ($where_priority_ft != '') {
		$where_priority_ft .= ')';
		array_push($where, $where_priority_ft);
	}
}

if (isset($ticket_status_filter)) {
	$where_ticket_status_ft = '';
	foreach ($ticket_status_filter as $status) {
		if ($status != '') {
			if ($where_ticket_status_ft == '') {
				$where_ticket_status_ft .= 'AND ('.db_prefix().'fe_tickets.status = "' . $status . '"';
			} else {
				$where_ticket_status_ft .= ' or '.db_prefix().'fe_tickets.status = "' . $status . '"';
			}
		}
	}
	if ($where_ticket_status_ft != '') {
		$where_ticket_status_ft .= ')';
		array_push($where, $where_ticket_status_ft);
	}
}


$result = data_tables_init($aColumns, $sIndexColumn, $sTable, $join, $where, ['id','created_id','created_type','client_id','assigned_id','issue_summary','priority_level','ticket_type','internal_note','status','datecreated','dateupdated']);

$output = $result['output'];
$rResult = $result['rResult'];

foreach ($rResult as $aRow) {
	$row = [];

	$row[] = $aRow['id'];

	$name = '<a href="' . admin_url('fixed_equipment/issue_detail/' . $aRow['id'] ).'" >' . $aRow['code'] . '</a>';
	$name .= '<div class="row-options">';
	$name .= '<a href="' . admin_url('fixed_equipment/issue_detail/' . $aRow['id'] ).'" >' . _l('view') . '</a>';

	if((has_permission('fixed_equipment_order_list', '', 'edit') || is_admin())){
		if($aRow['status'] == 'open'){
			$name .= ' | <a href="' . admin_url('fixed_equipment/add_edit_issue/' . $aRow['id'] ).'" >' . _l('edit') . '</a>';
		}
	}

	if ((has_permission('fixed_equipment_order_list', '', 'delete') || is_admin()) ) {
		$name .= ' | <a href="' . admin_url('fixed_equipment/delete_issue/' . $aRow['id'] ).'" class="text-danger _delete" >' . _l('delete') . '</a>';
	}

	$name .= '</div>';
	$row[] = $name;

	if($aRow['created_type'] == 'staff'){
		$row[] = get_staff_full_name($aRow['created_id']);
	}else{
		$row[] = get_contact_full_name($aRow['created_id']);
	}

	$row[] = $aRow['created_type'];

	$row[] = '<a href="'.admin_url('clients/client/'.$aRow['client_id']).'" target="_blank">'.get_company_name($aRow['client_id']).'</a>';
	$row[] = '<a href="'.admin_url('fixed_equipment/view_order_detailt/'.$aRow['cart_id']).'" target="_blank">'.fe_get_order_number($aRow['cart_id']).'</a>';
	$row[] = get_staff_full_name($aRow['assigned_id']);
	$row[] = $aRow['ticket_subject'];
	$row[] = $aRow['issue_summary'];
	$row[] = render_fe_issue_status_html($aRow['id'], 'ticket_status', $aRow['status']);

	$row[] = _dt($aRow['datecreated']);


	$output['aaData'][] = $row;
}


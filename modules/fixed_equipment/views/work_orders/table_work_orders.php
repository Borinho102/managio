<?php

defined('BASEPATH') or exit('No direct script access allowed');

$aColumns = [
    db_prefix().'fe_work_orders.id as id',
    'work_order_number',
    'asset_maintenance_id',
    'maintenance_id',
    'parent_location',
    'required_by_date',
    'reported_by_date',
    'actual_start_date',
    'actual_end_date',
    'reported_by',
    'assigned_to',
    'work_status',
    'title',
    ];

$join = [
    'LEFT JOIN ' . db_prefix() . 'fe_assets ON ' . db_prefix() . 'fe_assets.id = ' . db_prefix() . 'fe_work_orders.asset_maintenance_id',
    'LEFT JOIN ' . db_prefix() . 'fe_asset_maintenances ON ' . db_prefix() . 'fe_asset_maintenances.id = ' . db_prefix() . 'fe_work_orders.maintenance_id',
];

$sIndexColumn = 'id';
$sTable       = db_prefix() . 'fe_work_orders';

$where  = [];

$user = get_staff_user_id();
if(!has_permission('fixed_equipment_work_order', '', 'view')){
    array_push($where, 'AND (created_by = '.$user.' OR assigned_to = '.$user.' OR reported_by = '.$user.')');
}

if ($this->ci->input->post('status') ) {
    array_push($where, 'AND work_status = "'.$this->ci->input->post('status').'"');
}

if ($this->ci->input->post('location') ) {
    array_push($where, 'AND parent_location = "'.$this->ci->input->post('location').'"');
}

if ($this->ci->input->post('from_date')
    && $this->ci->input->post('from_date') != '') {
    array_push($where, 'AND date(reported_by_date) >= "'.to_sql_date($this->ci->input->post('from_date')).'"');
}

if ($this->ci->input->post('to_date')
    && $this->ci->input->post('to_date') != '') {
    array_push($where, 'AND date(reported_by_date) <= "'.to_sql_date($this->ci->input->post('to_date')).'"');
}


if(isset($maintenance_id) && $maintenance_id != ''){
     array_push($where, 'AND maintenance_id = '.$maintenance_id);
}

$filter = [];


$result = data_tables_init($aColumns, $sIndexColumn, $sTable, $join, $where, [ db_prefix().'fe_work_orders.id as id', 'title', 'assets_name'
]);

$output  = $result['output'];
$rResult = $result['rResult'];

foreach ($rResult as $aRow) {
    $row = [];

    $row[] = '<div class="checkbox"><input type="checkbox" value="' . $aRow['id'] . '"><label></label></div>';

    $row[] = '<a href="'.admin_url('fixed_equipment/work_order_detail/'.$aRow['id']).'">'.$aRow['work_order_number'].'</a>';

    $row[] = '<a href="'.admin_url('fixed_equipment/detail_asset/'.$aRow['asset_maintenance_id'].'?tab=details').'">'.$aRow['assets_name'].'</a>';

    $row[] = $aRow['title'];

    if(!is_null($aRow['parent_location']) && $aRow['parent_location'] != ''){

        $row[] = _l('fe_'.$aRow['parent_location']);
    }else{
        $row[] = '';
    }

    $row[] = _d($aRow['required_by_date']);

    $row[] = _d($aRow['reported_by_date']);

    $row[] = _dt($aRow['actual_start_date']);

    $row[] = _dt($aRow['actual_end_date']);

    $row[] = '<a href="'.admin_url('staff/profile/'.$aRow['reported_by']).'">'.get_staff_full_name($aRow['reported_by']).'</a>';

    $row[] = '<a href="'.admin_url('staff/profile/'.$aRow['assigned_to']).'">'.get_staff_full_name($aRow['assigned_to']).'</a>';


    $row[] = fe_format_work_order_status($aRow['work_status']);


    $options = '';

    if(has_permission('fixed_equipment_work_order', '', 'edit')){
        $options .= '<a href="'.admin_url('fixed_equipment/work_order/'.$aRow['id']).'" class="btn btn-icon btn-warning"><i class="fa fa-pencil"></i><a>';
    }


    if(has_permission('fixed_equipment_work_order', '', 'delete')){
        $options .= '<a href="'.admin_url('fixed_equipment/delete_work_order/'.$aRow['id']).'" class="btn btn-icon btn-danger _delete"><i class="fa fa-remove"></i><a>';
    }

    $row[] = $options;

    $output['aaData'][] = $row;
}

echo json_encode($output);
die();

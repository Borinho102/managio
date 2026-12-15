<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
        	<div class="panel_s panel-table-full">
                <div class="panel-body">

                	<h4 class="no-margin font-bold"><i class="fa fa-box" aria-hidden="true"></i> <?php echo new_html_entity_decode($title); ?></h4>
                    <hr class="hr-panel-heading" />

                    <div class="row mbot15"> 
                        <div class="col-md-12"> 
                        	<?php if(has_permission('fixed_equipment_work_order', '', 'create')){ ?>
                        		<a href="<?php echo admin_url('fixed_equipment/work_order'); ?>" class="btn btn-info"><?php echo _l('new_work_order'); ?></a>
                        	<?php } ?>

                        </div>
                    </div>


                    <div class="row mbot15"> 
                        <div class="col-md-3">

                        	<?php 
                        		$statuses = fe_list_work_order_status();
                                echo render_select('status',$statuses,array('id','name'),'','',array('data-width'=>'100%','data-none-selected-text'=>_l('fe_filter_by_status')),array(),'no-mbot','',true); ?>
                        </div>

                        <div class="col-md-3">
                            <?php 
                                $parent_locations = fe_list_work_order_parent_locations();
                                echo render_select('location',$parent_locations,array('id','name'),'','',array('data-width'=>'100%','data-none-selected-text'=>_l('fe_filter_by_parent_location')),array(),'no-mbot','',true); ?>
                        </div>

                        <div class="col-md-2">
                            <?php echo render_date_input('from_date','','', ['placeholder' => _l('fe_from_date')]); ?>
                        </div>
                        <div class="col-md-2">
                            <?php echo render_date_input('to_date','','', ['placeholder' => _l('fe_to_date')]); ?>
                        </div>
                    </div>


                    <hr class="hr-panel-heading" />
                    <div class="clearfix"></div>

                    <div class="modal bulk_actions" id="table_work_order_bulk_actions" tabindex="-1" role="dialog">
                        <div class="modal-dialog" role="document">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                    <h4 class="modal-title"><?php echo _l('bulk_actions'); ?></h4>
                                </div>
                                <div class="modal-body">
                                    <?php if (has_permission('fixed_equipment_work_order', '', 'delete') || is_admin()) {?>
                                        <div class="checkbox checkbox-danger">
                                            <input type="checkbox" name="mass_delete" id="mass_delete">
                                            <label for="mass_delete"><?php echo _l('mass_delete'); ?></label>
                                        </div>
                                    <?php }?>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-default" data-dismiss="modal"><?php echo _l('close'); ?></button>

                                    <?php if (has_permission('fixed_equipment_work_order', '', 'delete') || is_admin()) {?>
                                        <a href="#" class="btn btn-primary" onclick="staff_delete_bulk_action(this); return false;"><?php echo _l('confirm'); ?></a>
                                    <?php }?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (has_permission('fixed_equipment_work_order', '', 'delete')) {?>
                        <a href="#"  onclick="staff_bulk_actions(); return false;" data-toggle="modal" data-table=".table-work_orders" data-target="#leads_bulk_actions" class=" hide bulk-actions-btn table-btn"><?php echo _l('bulk_actions'); ?></a>
                    <?php }?>

                    <?php
                        $table_data = [];
                                

                               $table_data = array_merge($table_data, [
                                '<span class="hide"> - </span><div class="checkbox mass_select_all_wrap"><input type="checkbox" id="mass_select_all" data-to-table="work_orders"><label></label></div>',
                                _l('fe_work_order_number'),
                                _l('fe_asset_name'),
                                _l('fe_maintenance_title'),
                                _l('fe_parent_location'),
                                _l('fe_required_by_date'),
                                _l('fe_reported_date'),
                                _l('fe_actual_start_date'),
                                _l('fe_actual_end_date'),
                                _l('fe_reported_by'),
                                _l('fe_assigned_to'),
                                _l('fe_status'),
                                _l('fe_action'),
                              ]);

                               echo render_datatable($table_data, 
                                'work_orders',
                                ['customizable-table'],
                                ['id' => 'table-work_orders',
                                'data-last-order-identifier' => 'work_orders',
                                'data-default-order' => get_table_last_order('work_orders'),
                                ]
                       ); ?>


                </div>
            </div>

        </div>
    </div>
</div>
<?php init_tail(); ?>
<?php require 'modules/fixed_equipment/assets/js/work_orders/manage_js.php';?>
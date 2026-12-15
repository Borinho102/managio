<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
        	<div class="col-md-12">
        		<h4 class=""><?php echo new_html_entity_decode($title); ?></h4>
        	</div>
            <?php echo form_open_multipart($this->uri->uri_string(),array('id'=>'work-order-form')); ?>
            <div class="col-md-12">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_details'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="row">
                            <?php
                                   $next_number = get_option('fe_next_work_order_number');

                                   $prefix = get_option('fe_work_order_prefix');

                                 
                                     $__number = $next_number;
                                     if(isset($work_order)){
                                       $__number = $work_order->number;
                                       $prefix = $work_order->prefix;
                                     }
                                   

                                   $_work_order_number = str_pad($__number, 5, '0', STR_PAD_LEFT);

                                   $data_original_number = isset($work_order) ? $work_order->number : 'false';
                                   ?>
                                
                                <div class="col-md-6">
                                  <div class="form-group">
                                     <label for="work_order_number"><span class="text-danger">* </span><?php echo _l('fe_work_order_number'); ?></label>
                                         <?php 
                                          echo form_hidden('prefix', $prefix);
                                           echo form_hidden('number', $__number);


                                           $work_order_number = isset($work_order) ? $work_order->work_order_number : $prefix.$_work_order_number;
                                        ?>

                                        <input type="text" name="work_order_number" required="true" class="form-control" value="<?php echo new_html_entity_decode($work_order_number); ?>" >
                                  </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="maintenance_id"><span class="text-danger">* </span><?php echo _l('fe_asset_maintenances'); ?></label>
                                    <?php $maintenance_id = (isset($work_order) ? $work_order->maintenance_id : '');
                                    echo render_select('maintenance_id', $asset_maintenances, array('id', 'assets_name', 'title'), '', $maintenance_id, ['required' => 'true']); ?>
                                </div>
                                <div class="col-md-12">
                                    <?php $work_description = (isset($work_order) ? $work_order->work_description : '');
                                    echo render_textarea('work_description', 'fe_work_description', $work_description); ?>
                                </div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="col-md-6">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_dates'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="col-md-6">
                            <?php $required_by_date = (isset($work_order) ? $work_order->required_by_date : date('Y-m-d'));
                            echo render_date_input('required_by_date', 'fe_required_by_date', $required_by_date); ?>
                        </div>

                        <div class="col-md-6">
                            <?php $reported_by_date = (isset($work_order) ? $work_order->reported_by_date : date('Y-m-d'));
                            echo render_date_input('reported_by_date', 'fe_reported_date', $reported_by_date); ?>
                        </div>

                        <div class="col-md-6">
                            <?php $actual_start_date = (isset($work_order) ? $work_order->actual_start_date : date('Y-m-d H:i:s'));
                            echo render_datetime_input('actual_start_date', 'fe_actual_start_date', $actual_start_date); ?>
                        </div>

                        <div class="col-md-6">
                            <?php $actual_end_date = (isset($work_order) ? $work_order->actual_end_date : date('Y-m-d H:i:s', strtotime('+1 months', strtotime(date('Y-m-d')))));
                            echo render_datetime_input('actual_end_date', 'fe_actual_end_date', $actual_end_date); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_work_information'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="col-md-6">
                            <?php 
                            $work_types = fe_list_work_order_type();
                            $work_type = (isset($work_order) ? $work_order->work_type : '');
                            echo render_select('work_type', $work_types, array('id', 'name'), 'fe_work_type', $work_type); ?>
                        </div>

                        <div class="col-md-6">
                            <?php 
                            $work_stautuses = fe_list_work_order_status();
                            $work_status = (isset($work_order) ? $work_order->work_status : '');
                            echo render_select('work_status', $work_stautuses, array('id', 'name'), 'fe_work_stautus', $work_status); ?>
                        </div>

                        <div class="col-md-6">
                            <?php 
                            $work_priorities = fe_list_work_order_priorities();
                            $work_priority = (isset($work_order) ? $work_order->work_priority : '');
                            echo render_select('work_priority', $work_priorities, array('id', 'name'), 'fe_work_priority', $work_priority); ?>
                        </div>


                        <div class="col-md-6">
                            <?php 
                            $system_types = fe_list_work_order_system_type();
                            $system_type = (isset($work_order) ? $work_order->system_type : '');
                            echo render_select('system_type', $system_types, array('id', 'name'), 'fe_system_type', $system_type); ?>
                        </div>

                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_assignment'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="col-md-6">
                            <?php $login_user_id = get_staff_user_id();
                            $reported_by = (isset($work_order) ? $work_order->reported_by : $login_user_id);
                            echo render_select('reported_by', $staffs, array('staffid', 'full_name'), 'fe_reported_by', $reported_by); ?>
                        </div>

                         <div class="col-md-6">
                            <?php 
                            $assigned_to = (isset($work_order) ? $work_order->assigned_to : $login_user_id);
                            echo render_select('assigned_to', $staffs, array('staffid', 'full_name'), 'fe_assigned_to', $assigned_to); ?>
                        </div>

                       

                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_analysis'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="col-md-6">
                            <?php
                            $failure_types = fe_list_work_order_failure_types();
                            $failure_type = (isset($work_order) ? $work_order->failure_type : '');
                            echo render_select('failure_type', $failure_types, array('id', 'name'), 'fe_failure_type', $failure_type); ?>
                        </div>

                         <div class="col-md-6">
                            <?php 
                            $remedy_type = (isset($work_order) ? $work_order->remedy_type : '');
                            echo render_select('remedy_type', $remedy_types, array('id', 'name'), 'fe_remedy_type' , $remedy_type); ?>
                        </div>

                       

                    </div>
                </div>
            </div>


            <div class="col-md-12">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_additional_information'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="col-md-6">
                            <?php
                            $parent_locations = fe_list_work_order_parent_locations();
                            $parent_location = (isset($work_order) ? $work_order->parent_location : '');
                            echo render_select('parent_location', $parent_locations, array('id', 'name'), 'fe_parent_location', $parent_location); ?>
                        </div>

                         <div class="col-md-6">
                            <?php 
                            $reference_report = (isset($work_order) ? $work_order->reference_report : '');
                            echo render_input('reference_report', 'fe_reference_report', $reference_report); ?>
                        </div>

                        <div class="attachments_area">
                            <div class=" attachments">
                                <div class="attachment">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="attachment" class="control-label"><?php echo _l('fe_attachment') ?></label>
                                            <div class="input-group">
                                                <input type="file" extension="jpg,png,pdf,doc,zip,rar" filesize="67108864" class="form-control" name="attachments[0]" accept=".jpg,.png,.pdf,.doc,.zip,.rar,image/jpeg,image/png,application/pdf,application/msword,application/x-zip,application/x-rar">
                                                <span class="input-group-btn">
                                                    <button class="btn btn-default add_more_attachments" data-max="6" type="button"><i class="fa fa-plus"></i></button>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            
                            </div>
                        </div>

                        <?php if(isset($work_order)){ ?>
                            <div class="col-md-12" id="work_order_pv_file">
                            <?php
                                $file_html = '';
                                if(count($work_order_attachments) > 0){
                                    $file_html .= '<hr />';
                                    foreach ($work_order_attachments as $f) {
                                        $href_url = site_url(FIXED_EQUIPMENT_PATH.'work_orders/'.$f['rel_id'].'/'.$f['file_name']).'" download';
                                                        if(!empty($f['external'])){
                                                          $href_url = $f['external_link'];
                                                        }
                                       $file_html .= '<div class="mbot15 row inline-block full-width" data-attachment-id="'. $f['id'].'">
                                      <div class="col-md-8">
                                         <a name="preview-work_order-btn" onclick="preview_work_order_btn(this); return false;" rel_id = "'. $f['rel_id']. '" id = "'.$f['id'].'" href="Javascript:void(0);" class="mbot10 mright5 btn btn-success pull-left" data-toggle="tooltip" title data-original-title="'. _l('preview_file').'"><i class="fa fa-eye"></i></a>
                                         <div class="pull-left"><i class="'. get_mime_class($f['filetype']).'"></i></div>
                                         <a href=" '. $href_url.'" target="_blank" download>'.$f['file_name'].'</a>
                                         <br />
                                         <small class="text-muted">'.$f['filetype'].'</small>
                                      </div>
                                      <div class="col-md-4 text-right">';
                                        if($f['staffid'] == get_staff_user_id() || is_admin()){
                                        $file_html .= '<a href="#" class="text-danger" onclick="delete_work_order_attachment('. $f['id'].'); return false;"><i class="fa fa-times"></i></a>';
                                        } 
                                       $file_html .= '</div></div>';
                                    }
                                    echo new_html_entity_decode($file_html);
                                }
                             ?>
                            </div>

                            <div id="work_order_file_data"></div>
                        <?php } ?>
                       

                    </div>
                </div>
            </div>

            <div class="btn-bottom-toolbar text-right">
                <a href="<?php echo admin_url('fixed_equipment/work_orders'); ?>" class="btn btn-default"><?php echo _l('close') ?></a>
                <button type="submit" class="btn btn-primary"><?php echo _l('submit') ?></button>
            </div>

            <?php echo form_close(); ?>

        </div>
    </div>
</div>
<?php init_tail(); ?>
<?php require 'modules/fixed_equipment/assets/js/work_orders/work_order_js.php';?>
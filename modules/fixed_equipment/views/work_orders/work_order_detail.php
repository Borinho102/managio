<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
        	<div class="col-md-12">
        		<h4 class=""><?php echo new_html_entity_decode($title); ?></h4>
        	</div>

            <div class="col-md-12">
                <div class="panel_s panel-table-full">
                    <div class="panel-body">
                        <h4 class="no-margin font-bold"><?php echo _l('fe_details'); ?></h4>
                        <hr class="hr-panel-heading" />

                        <div class="row">
                            <div class="col-md-6">
                                <p class="bold"><?php echo _l('fe_maintenance_title'); ?></p>
                                <p class=""><?php echo fe_maintenance_title($work_order->maintenance_id); ?></p>
                            </div>

                            <div class="col-md-6">
                                <p class="bold"><?php echo _l('fe_asset_name'); ?></p>
                                <p class=""><?php echo fe_item_name($work_order->asset_maintenance_id); ?></p>
                            </div>
                            
                        
                            <div class="col-md-12 mtop15">
                                <?php $work_description = (isset($work_order) ? $work_order->work_description : '');
                                 ?>

                                <p class="bold"><?php echo _l('fe_work_description'); ?></p>
                                <p class=""><?php echo new_html_entity_decode($work_description); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="col-md-6">
                        <div class="panel_s panel-table-full">
                            <div class="panel-body">
                                <h4 class="no-margin font-bold"><?php echo _l('fe_dates'); ?></h4>
                                <hr class="hr-panel-heading" />

                                <div class="col-md-6">
                                    <?php $required_by_date = (isset($work_order) ? $work_order->required_by_date : date('Y-m-d'));
                                    ?>

                                    <p class="bold"><?php echo _l('fe_required_by_date'); ?></p>
                                    <p class=""><?php echo _d($required_by_date); ?></p>
                                </div>

                                <div class="col-md-6">
                                    <?php $reported_by_date = (isset($work_order) ? $work_order->reported_by_date : date('Y-m-d'));
                                    ?>

                                    <p class="bold"><?php echo _l('fe_reported_date'); ?></p>
                                    <p class=""><?php echo _d($reported_by_date); ?></p>
                                </div>

                                <div class="col-md-6 mtop15">
                                    <?php $actual_start_date = (isset($work_order) ? $work_order->actual_start_date : date('Y-m-d'));
                                    ?>

                                    <p class="bold"><?php echo _l('fe_actual_start_date'); ?></p>
                                    <p class=""><?php echo _dt($actual_start_date); ?></p>
                                </div>

                                <div class="col-md-6 mtop15">
                                    <?php $actual_end_date = (isset($work_order) ? $work_order->actual_end_date : date('Y-m-d', strtotime('+1 months', strtotime(date('Y-m-d'))))); ?>

                                    <p class="bold"><?php echo _l('fe_actual_end_date'); ?></p>
                                    <p class=""><?php echo _dt($actual_end_date); ?></p>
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
                                    <?php $work_type = ($work_order->work_type != '' ? _l('fe_'.$work_order->work_type) : '');?>

                                    <p class="bold"><?php echo _l('fe_work_stautus'); ?></p>
                                    <p class=""><?php echo new_html_entity_decode($work_type); ?></p>
                                </div>

                                <div class="col-md-6">
                                    <?php  $work_status = ($work_order->work_status != ''  ? _l('fe_'.$work_order->work_status) : ''); ?>

                                    <p class="bold"><?php echo _l('fe_work_stautus'); ?></p>
                                    <p class=""><?php echo new_html_entity_decode($work_status); ?></p>
                                </div>

                                <div class="col-md-6 mtop15">
                                    <?php $work_priority = ($work_order->work_priority != '' ? _l('fe_'.$work_order->work_priority) : ''); ?>

                                    <p class="bold"><?php echo _l('fe_work_priority'); ?></p>
                                    <p class=""><?php echo new_html_entity_decode($work_priority); ?></p>
                                </div>


                                <div class="col-md-6 mtop15">
                                    <?php $system_type = ($work_order->system_type != '' ? _l('fe_'.$work_order->system_type) : '');?>

                                    <p class="bold"><?php echo _l('fe_system_type'); ?></p>
                                    <p class=""><?php echo new_html_entity_decode($system_type); ?></p>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="col-md-6">
                        <div class="panel_s panel-table-full">
                            <div class="panel-body">
                                <h4 class="no-margin font-bold"><?php echo _l('fe_assignment'); ?></h4>
                                <hr class="hr-panel-heading" />

                                <div class="col-md-6">
                                    <?php $login_user_id = get_staff_user_id();
                                    $reported_by = (isset($work_order) ? $work_order->reported_by : $login_user_id); ?>

                                    <p class="bold"><?php echo _l('fe_reported_by'); ?></p>
                                    <p class=""><?php echo get_staff_full_name($reported_by); ?></p>
                                </div>

                                <div class="col-md-6">
                                    <?php $assigned_to = (isset($work_order) ? $work_order->assigned_to : $login_user_id);?>

                                    <p class="bold"><?php echo _l('fe_assigned_to'); ?></p>
                                    <p class=""><?php echo get_staff_full_name($assigned_to); ?></p>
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
                                    $failure_type = ($work_order->failure_type != '' ? _l('fe_'.$work_order->failure_type) : '');
                                    ?>

                                    <p class="bold"><?php echo _l('fe_failure_type'); ?></p>
                                    <p class=""><?php echo new_html_entity_decode($failure_type); ?></p>
                                </div>

                                <div class="col-md-6">
                                    <?php 
                                    $remedy_type = (isset($work_order) ? $work_order->remedy_type : ''); ?>

                                    <p class="bold"><?php echo _l('fe_remedy_type'); ?></p>
                                    <p class=""><?php echo fe_get_remedy_type_name($remedy_type); ?></p>
                                </div>

                                

                            </div>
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
                            $parent_location = ( $work_order->parent_location != '' ? _l('fe_'.$work_order->parent_location) : ''); ?>

                            <p class="bold"><?php echo _l('fe_parent_location'); ?></p>
                            <p class=""><?php echo new_html_entity_decode($parent_location); ?></p>
                        </div>

                         <div class="col-md-6">
                            <?php $reference_report = (isset($work_order) ? $work_order->reference_report : ''); ?>
                            <p class="bold"><?php echo _l('fe_reference_report'); ?></p>
                            <p class=""><?php echo new_html_entity_decode($reference_report); ?></p>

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


        </div>
    </div>
</div>
<?php init_tail(); ?>
<?php require 'modules/fixed_equipment/assets/js/work_orders/work_order_js.php';?>
<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php hooks()->do_action('head_element_client'); ?>
<h4 class="tw-mt-0 tw-mb-3 tw-font-semibold tw-text-lg tw-text-neutral-700 section-heading section-heading-projects">
    <?php echo _l('fe_assets'); ?>
</h4>

<div class="panel_s">
    <div class="panel-body">
        <table class="table dt-table table-projects" data-order-col="2" data-order-type="desc">
            <thead>
                <tr>
                    <th><?php echo _l('fe_asset_name'); ?></th>
                    <th><?php echo _l('fe_quantity'); ?></th>
                    <th><?php echo _l('fe_order_number'); ?></th>
                    <th><?php echo _l('fe_order_date'); ?></th>
                    <th><?php echo _l('fe_total_issue'); ?></th>
                    <th><?php echo _l('fe_issue_closed'); ?></th>
                    <th><?php echo _l('fe_new_issue'); ?></th>
                    <th><?php echo _l('fe_view_issue'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($asset_list as $key => $asset) { ?>
                    <?php 
                    $all_issues = [];
                    $total_issues = 0;
                    $issues_closed = 0;
                     ?>
                    <?php if(preg_match('/^model_/', $key)){ ?>
                        <?php 
                        $key_explode = explode('_', $key);
                        $model_id = isset($key_explode[1]) ? $key_explode[1] : 0;
                        $cart_id = isset($key_explode[2]) ? $key_explode[2] : 0;
                        $issue_open = $this->fixed_equipment_model->get_issue(false, 'cart_id = '.$asset['cart_id'].' AND status != "closed" AND model_id = '.$model_id);
                        $order_issues_closed = $this->fixed_equipment_model->get_issue(false, 'cart_id = '.$asset['cart_id'].' AND status = "closed" AND model_id = '.$model_id);
                        $all_issues = array_merge($issue_open, $order_issues_closed);
                        ?>
                    <?php }else{ ?>
                        <?php 
                        $key_explode = explode('_', $key);
                        $asset_id = isset($key_explode[0]) ? $key_explode[0] : 0;
                        $issue_open = $this->fixed_equipment_model->get_issue(false, 'cart_id = '.$asset['cart_id'].' AND status != "closed" AND asset_id = '.$asset_id);
                        $order_issues_closed = $this->fixed_equipment_model->get_issue(false, 'cart_id = '.$asset['cart_id'].' AND status = "closed" AND asset_id = '.$asset_id);
                        $all_issues = array_merge($issue_open, $order_issues_closed);

                        ?>
                    <?php } ?>

                    <?php 
                        $total_issues = count($all_issues);
                        $issues_closed = count($order_issues_closed);
                     ?>
                <tr>
                    <td><?php echo fe_htmldecode($asset['assets_name']); ?>
                    <?php if($asset['type'] == 'booking'){ ?>
                        &nbsp;&nbsp;&nbsp;&nbsp;<span class="badge badge-primary"><?php echo _l('fe_booking') ?></span>
                    <?php } ?>
                </td>
                    <td><?php echo fe_htmldecode($asset['quantity']); ?></td>
                    <td>
                        <a href="<?php echo site_url('fixed_equipment/fixed_equipment_client/view_order_detail/' . $asset['order_number']); ?>"><?php echo fe_htmldecode($asset['order_number']); ?></a>
                    </td>
                    <td><?php echo _d($asset['datecreator']); ?></td>
                    
                    <td><?php echo html_entity_decode($total_issues); ?></td>
                    <td><?php echo html_entity_decode($issues_closed); ?></td>
                    <td>
                        <?php if(count($issue_open) > 0 && 1==2){ ?>
                            <a href="<?php echo site_url('fixed_equipment/fixed_equipment_client/issue_detail/'.$issue_open[0]['id']); ?>" class="btn btn-warning"><?php echo _l('fe_view_issue'); ?></a>
                        <?php }else{ ?>

                            <?php if(preg_match('/^model_/', $key)){ ?>
                                <?php 
                                $key_explode = explode('_', $key);
                                $model_id = isset($key_explode[1]) ? $key_explode[1] : 0;
                                $cart_id = isset($key_explode[2]) ? $key_explode[2] : 0;
                                ?>
                                <a href="<?php echo site_url('fixed_equipment/fixed_equipment_client/add_edit_issue/0/'.$asset['cart_id'].'/'.$model_id); ?>" class="btn btn-danger"><?php echo _l('fe_new_issue'); ?></a>
                            <?php }else{ ?>
                                <?php 
                                $key_explode = explode('_', $key);
                                $asset_id = isset($key_explode[0]) ? $key_explode[0] : 0;
                                ?>
                                <a href="<?php echo site_url('fixed_equipment/fixed_equipment_client/add_edit_issue/0/'.$asset['cart_id'].'/0/'.$asset_id); ?>" class="btn btn-danger"><?php echo _l('fe_new_issue'); ?></a>

                            <?php } ?>

                        <?php } ?>


                    </td>
                    <td>
                         <?php if(count($all_issues) > 0){ ?>
                            <div class="col-md-12">
                                    <select name="view_issue_closes" id="view_issue_closes" class="selectpicker" data-live-search="true" data-width="100%" data-none-selected-text="<?php echo _l('fe_The_issue_is_closed'); ?>"  >
                                        <option value=""></option>
                                        <?php foreach($all_issues as $issues_closed) { ?>

                                            <?php 
                                            $get_status          = get_fe_issue_status_by_id($issues_closed['status'], 'staff');
                                            $outputStatus = '['.$get_status['name'].']';
                                            ?>

                                            <option value="<?php echo site_url('fixed_equipment/fixed_equipment_client/issue_detail/'.$issues_closed['id']) ; ?>"><?php  echo html_entity_decode($outputStatus); ?> <?php echo html_entity_decode($issues_closed['code'].' '.$issues_closed['ticket_subject']); ?></option>
                                        <?php } ?>
                                    </select>
                            </div>
                        <?php } ?>
                    </td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php hooks()->do_action('client_pt_footer_js'); ?>
<?php require 'modules/fixed_equipment/assets/js/clients/assets/asset_management_js.php';?>






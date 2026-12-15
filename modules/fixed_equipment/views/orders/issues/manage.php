<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>

<div id="wrapper">
	<div class="content">
		<div class="row">
			<div class="col-md-12">
				<div class="panel_s">
					<div class="panel-body">


						<div class="row">
							<div  class="col-md-3 leads-filter-column">
								<div class="form-group">
									<select name="client_filter[]" id="client_filter" data-live-search="true" class="selectpicker" multiple="true" data-actions-box="true" data-width="100%" data-none-selected-text="<?php echo _l('client'); ?>">
										<?php foreach($clients as $client) { ?>
											<option value="<?php echo new_html_entity_decode($client['userid']); ?>"><?php echo new_html_entity_decode($client['company']); ?></option>
										<?php } ?>
									</select>
								</div>
							</div> 
							
							
							 

						</div>

						<div class="row mbot15 ">
							<div class="col-md-12">
								<h4 class="tw-mt-0 tw-font-semibold tw-text-lg tw-flex tw-items-center">
									<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
									stroke-width="1.5" stroke="currentColor"
									class="tw-w-5 tw-h-5 tw-text-neutral-500 tw-mr-1.5">
									<path stroke-linecap="round" stroke-linejoin="round"
									d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
								</svg>

								<span>
									<?php echo _l('fe_issue_summary'); ?>
								</span>
							</h4>

							<?php
							$_where = '';
							if (!has_permission('projects', '', 'view')) {
								$_where = 'id IN (SELECT project_id FROM ' . db_prefix() . 'project_members WHERE staff_id=' . get_staff_user_id() . ')';
							}
							?>
						</div>
						<div class="_filters _hidden_inputs _filter_data">
							<?php
							foreach ($fe_ticket_status as $status) {
								$value = $status['id'];
								if ($status['filter_default'] == false && !$this->input->get('status')) {
									$value = '';
								} elseif ($this->input->get('status')) {
									$value = ($this->input->get('status') == $status['id'] ? $status['id'] : '');
								}
								echo form_hidden('issue_status_' . $status['id'], $value); ?>

								<?php $where = ($_where == '' ? '' : $_where . ' AND ') . 'status = "' . $status['id'].'"'; ?>

								<div class="col-md-2 list-status issues-status"  onclick="fe_dt_custom_view('issue_status_<?php echo new_html_entity_decode($status['id']); ?>','.table-ticket_table','issue_status_<?php echo new_html_entity_decode($status['id']); ?>',true); return false;">
									<a href="#" class=" " data-cview="<?php echo 'issue_status_' . $status['id']; ?>" style="background-color:<?php echo new_html_entity_decode($status['color']); ?>">
										<h4 class="bold text-uppercase text-success cs-portal-h-cancelled"><?php echo new_html_entity_decode($status['name']); ?></h4>
										<span class="bold cs-portal-h-cancelled tw-text-lg"><?php echo total_rows(db_prefix() . 'fe_tickets', $where); ?></span>
									</a>
								</div>


								<?php
							} ?>
							
						</div>
					</div>
					<hr class="hr-panel-separator" />

						<?php render_datatable(array(
							_l('id'),
							_l('fe_code'),
							_l('fe_created_id'),
							_l('fe_created_type'),
							_l('client'),
							_l('fe_order_number'),
							_l('fe_assigned_to'),
							_l('fe_subject'),
							_l('fe_brief_description'),
							_l('fe_status'),
							_l('fe_date_created'),
						),'ticket_table'); ?>

					</div>
				</div>
			</div>
			<div class="clearfix"></div>
		</div>
		<?php echo form_close(); ?>
		<div class="btn-bottom-pusher"></div>
	</div>
</div>
<div id="modal_wrapper"></div>

<?php init_tail(); ?>

<?php 
require 'modules/fixed_equipment/assets/js/orders/issues/issue_manage_js.php';
require 'modules/fixed_equipment/assets/js/orders/issues/issue_js.php';

?>
</body>
</html>

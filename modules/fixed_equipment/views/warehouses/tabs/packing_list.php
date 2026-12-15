<div class="row">
	<div class="col-md-12">
		<div class="row">    
			<div class="_buttons col-md-3">
				<?php if (has_permission('fixed_equipment_inventory', '', 'create') || is_admin()) { ?>
					<a href="<?php echo admin_url('fixed_equipment/packing_list'); ?>"class="btn btn-info pull-left mright10 display-block">
						<?php echo _l('fe_add'); ?>
					</a>
				<?php } ?>

			</div>

		</div>

		<br/>
		<div class="row">
			<div class="col-md-2">
				<?php echo render_date_input('from_date', 'from_date', $from_date); ?>
			</div>
			<div class="col-md-2">
				<?php echo render_date_input('to_date', 'to_date', $to_date); ?>
			</div>
			<div class="col-md-3">
				<?php echo render_select('staff_id[]', $staffs, array('staffid', array('full_name')), 'als_staff', '', ['multiple' => true, 'data-width' => '100%', 'class' => 'selectpicker', 'data-live-search' => "true"], array(), '', '', false); ?>
			</div>
			<div class="col-md-3">
				<?php echo render_select('delivery_id[]', $get_goods_delivery, array('id', array('goods_delivery_code')), 'stock_export', '', ['multiple' => true, 'data-width' => '100%', 'class' => 'selectpicker', 'data-live-search' => "true"], array(), '', '', false); ?>
			</div>
			<?php 
			$packing_list_status = [];
			$packing_list_status[] = [
				'id' => 1,
				'label' => _l('approved'),
			];
			$packing_list_status[] = [
				'id' => 5,
				'label' => _l('not_yet_approve'),
			];
			$packing_list_status[] = [
				'id' => -1,
				'label' => _l('reject'),
			];
			
			?>
			<div class="col-md-2">
				<?php echo render_select('status_id[]', $packing_list_status, array('id', array('label')), 'fe_status', $status_id, ['multiple' => true, 'data-width' => '100%', 'class' => 'selectpicker'], array(), '', '', false); ?>
			</div>


		</div>
		<br/>
	</div>
	<div class="col-md-12" id="small-table">
		<?php render_datatable(array(
			_l('id'),
			_l('fe_packing_list_number'),
			_l('customer_name'),
			_l('fe_wh_dimension'),
			_l('fe_volume_m3_label'),
			_l('fe_total_amount'),
			_l('fe_discount_total'),
			_l('fe_total_after_discount'),
			_l('fe_date_created'),
			_l('fe_status'),
			_l('fe_delivery_status'),
		),'table_manage_packing_list',['delivery_sm' => 'delivery_sm']); ?>
	</div>
</div>
<script>var hidden_columns = [3,4,8];</script>


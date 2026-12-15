<?php hooks()->do_action('head_element_client'); ?>
<div id="wrapper">
	<div class="content">
		<div class="row">
			<?php
			echo form_open($this->uri->uri_string(),array('id'=>'invoice-form','class'=>'_transaction_form invoice-form'));
			?>
			<input type="hidden" name="id">
			<input type="hidden" name="customer" value="<?php echo fe_htmldecode($userid); ?>">

			<div class="col-md-12">
				<?php $this->load->view('client/pre_order/includes/invoice_template'); ?>
			</div>
			<?php echo form_close(); ?>
		</div>
	</div>
</div>

<?php hooks()->do_action('client_pt_footer_js'); ?>
<?php require 'modules/fixed_equipment/assets/js/clients/pre_order/create_pre_order_js.php';?>

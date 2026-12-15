<script>

	var signaturePad;
	var croppedCtx;

	(function($) {
		"use strict";

		var data_send_mail = {};
		<?php if(isset($send_mail_approve) && 1 == 2){ 
			?>
			data_send_mail = <?php echo json_encode($send_mail_approve); ?>;
			data_send_mail.rel_id = <?php echo new_html_entity_decode($packing_list->id); ?>;
			data_send_mail.rel_type = '5';

			data_send_mail.addedfrom = <?php echo new_html_entity_decode($packing_list->staff_id); ?>;

			$.get(admin_url+'fixed_equipment/send_mail', data_send_mail).done(function(response){
				response = JSON.parse(response);

			}).fail(function(error) {

			});
		<?php } ?>

		$('select[name="customer_name"]').on('change',function(){

			var data_select = {};
			data_select.userid = $('select[name="customer_name"]').val();

			$.post(admin_url + 'fixed_equipment/get_primary_contact',data_select).done(function(response){
				response = JSON.parse(response);
				$('input[name="email"]').val(response.primary_email);
			});

		});

	  // Manually add goods delivery activity
		$("#wh_enter_activity").on('click', function() {
			"use strict"; 

			var message = $('#wh_activity_textarea').val();
			var goods_delivery_id = $('input[name="_attachment_sale_id"]').val();

			if (message === '') { return; }
			$.post(admin_url + 'fixed_equipment/add_activity', {
				goods_delivery_id: goods_delivery_id,
				activity: message,
				rel_type: 'packing_list',
			}).done(function(response) {
				response = JSON.parse(response);
				if(response.status == true){
					alert_float('success', response.message);
					window.location.reload();
				}else{
					alert_float('danger', response.message);
				}
			}).fail(function(data) {
				alert_float('danger', data.message);
			});
		});

	})(jQuery);

	$(window).on('load', function() {
		<?php if(isset($send_notify) && $send_notify != 0){ ?>
			var notify_data = {};
			notify_data.rel_id = <?php echo html_entity_decode($send_notify['rel_id']); ?>;
			notify_data.rel_type = '<?php echo html_entity_decode($send_notify['rel_type']); ?>';
			$.post(admin_url+'fixed_equipment/send_notify', notify_data).done(function(response){

			});
		<?php } ?>
	});

	function signaturePadChanged() {
		"use strict";

		var input = document.getElementById('signatureInput');
		var $signatureLabel = $('#signatureLabel');
		$signatureLabel.removeClass('text-danger');

		if (signaturePad.isEmpty()) {
			$signatureLabel.addClass('text-danger');
			input.value = '';
			return false;
		}

		$('#signatureInput-error').remove();
		var partBase64 = signaturePad.toDataURLAndRemoveBlanks();
		partBase64 = partBase64.split(',')[1];
		input.value = partBase64;
	}




	function signature_clear(){
		"use strict";

		var canvas = document.getElementById("signature");
		var signaturePad = new SignaturePad(canvas, {
			maxWidth: 2,
			onEnd:function(){

			}
		});
		signaturePad.clear();
		$('input[name="signature"]').val('');

	}

	function sign_request(id){
		"use strict";
		var signature_val = $('input[name="signature"]').val();
		if(signature_val.length > 0){
			change_request_approval_status(id,1, true);
			$('.sign_request_class').prop('disabled', true);
			$('.sign_request_class').html('<?php echo _l('wait_text'); ?>');
			$('.clear').prop('disabled', true);
		}else{
			alert_float('warning', '<?php echo _l('please_sign_the_form'); ?>');
			$('.sign_request_class').prop('disabled', false);
			$('.clear').prop('disabled', false);
		}
	}

	function approve_request(id){
		"use strict";

	//check before approval
		var data = {};
		data.rel_id = <?php echo new_html_entity_decode($packing_list->id); ?>;
		data.rel_type = '5';

		data.addedfrom = <?php echo new_html_entity_decode($packing_list->staff_id); ?>;
		$("body").append('<div class="dt-loader"></div>');
		$.post(admin_url + 'fixed_equipment/packing_list_check_before_approval', data).done(function(response){
			response = JSON.parse(response);
			$("body").find('.dt-loader').remove();
			if (response.success === true || response.success == 'true') {
				change_request_approval_status(id,1);
			}else{
				alert_float('warning', response.message, 5000);

			}
		});
	}
	function deny_request(id){
		"use strict";
		change_request_approval_status(id,-1);
	}

	function change_request_approval_status(id, status, sign_code){
		"use strict";

		var data = {};
		data.rel_id = id;
		data.rel_type = '5';

		data.approve = status;

		if(status == 1){
			$('.approve_request_class').prop('disabled', true);
			$('.approve_request_class').html('<?php echo _l('wait_text'); ?>');

			if(sign_code == true){
				data.signature = $('input[name="signature"]').val();
			}else{
				data.note = $('textarea[name="reason"]').val();
			}
			$.post(admin_url + 'fixed_equipment/approve_request/' + id, data).done(function(response){
				response = JSON.parse(response); 
				if (response.success === true || response.success == 'true') {
					alert_float('success', response.message);
					window.location.reload();
				}
			});

		}else{
			if(sign_code == true){
				data.signature = $('input[name="signature"]').val();
			}else{
				data.note = $('textarea[name="reason"]').val();
			}
			$.post(admin_url + 'fixed_equipment/approve_request/' + id, data).done(function(response){
				response = JSON.parse(response); 
				if (response.success === true || response.success == 'true') {
					alert_float('success', response.message);
					window.location.reload();
				}
			});
		}

	}

	function send_request_approve(id){
		"use strict";

		var data = {};
		data.rel_id = <?php echo new_html_entity_decode($packing_list->id); ?>;
		data.rel_type = '5';

		data.addedfrom = <?php echo new_html_entity_decode($packing_list->staff_id); ?>;
		$("body").append('<div class="dt-loader"></div>');
		$.post(admin_url + 'fixed_equipment/send_request_approve', data).done(function(response){
			response = JSON.parse(response);
			$("body").find('.dt-loader').remove();
			if (response.success === true || response.success == 'true') {
				alert_float('success', response.message);
				window.location.reload();
			}else{
				alert_float('warning', response.message);

			}
		});
	}

	function accept_action() {
		"use strict";
		$('#add_action').modal('show');
	}

	function get_goods_delivery_ajax(id, invoice_id) {
		"use strict"; 
		var data={};
		data.id =  id;
		$.post(admin_url + 'fixed_equipment/get_delivery_ajax', data).done(function(response){
			response = JSON.parse(response);

			$("select[name='customer_name']").html('');
			$("select[name='customer_name']").append(response.options);
			$('input[name="email"]').val(response.primary_email);

			$("select[name='customer_name']").selectpicker('refresh');
		});

		$('#additional_goods_delivery').html('');
		$('#additional_goods_delivery').append(hidden_input('goods_delivery',id));

		$('#goods_delivery_invoice_id').html('');
		$('#goods_delivery_invoice_id').append(hidden_input('invoice_id',invoice_id));

		$('#send_goods_delivery').modal('show');
	}



	function delete_wh_activitylog(wrapper, id) {
		"use strict"; 

		if (confirm_delete()) {
			requestGetJSON('fixed_equipment/delete_activitylog/' + id).done(function(response) {
				if (response.success === true || response.success == 'true') { $(wrapper).parents('.feed-item').remove(); }
			}).fail(function(data) {
				alert_float('danger', data.responseText);
			});
		}
	}


</script>


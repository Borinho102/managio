<script>

	(function($) {
		"use strict";

		var InvoiceServerParams = {
			"from_date": "input[name='from_date']",
			"to_date": "input[name='to_date']",
			"staff_id": "select[name='staff_id[]']",
			"delivery_id": "select[name='delivery_id[]']",
			"status_id": "select[name='status_id[]']",
		};


		var table_manage_packing_list = $('.table-table_manage_packing_list');
		initDataTable(table_manage_packing_list, admin_url+'fixed_equipment/table_manage_packing_list',[],[], InvoiceServerParams, [0 ,'desc']);

		$('.packing_list_sm').DataTable().columns([0]).visible(false, false);

		$('input[name="from_date"], input[name="to_date"], select[name="staff_id[]"], select[name="delivery_id[]"], select[name="status_id[]"]').on('change', function() {
			table_manage_packing_list.DataTable().ajax.reload();
		});
	})(jQuery);

	function delivery_status_mark_as(status, task_id, type) {
	"use strict";
		
		url = 'fixed_equipment/delivery_status_mark_as/' + status + '/' + task_id + '/' + type;
		var taskModalVisible = $('#task-modal').is(':visible');
		url += '?single_task=' + taskModalVisible;
		$("body").append('<div class="dt-loader"></div>');

		requestGetJSON(url).done(function (response) {
			$("body").find('.dt-loader').remove();
			if (response.success === true || response.success == 'true') {

				var av_tasks_tables = ['.table-table_packing_list', '.table-table_manage_packing_list'];
				$.each(av_tasks_tables, function (i, selector) {
					if ($.fn.DataTable.isDataTable(selector)) {
						$(selector).DataTable().ajax.reload(null, false);
					}
				});
				alert_float('success', response.message);
			}
		});
	}

</script>
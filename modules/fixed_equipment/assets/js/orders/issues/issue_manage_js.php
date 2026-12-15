
<script>

	(function($) {
		"use strict";

		var InvoiceServerParams={
			"client_filter": "[name='client_filter[]']",
			"category_filter": "[name='category_filter[]']",
			"priority_filter": "[name='priority_filter[]']",
			"ticket_status_filter": "[name='ticket_status_filter[]']",

		};

		$.each($('._hidden_inputs._filters input'), function() {
			InvoiceServerParams[$(this).attr('name')] = '[name="' + $(this).attr('name') + '"]';
		});

		var ticket_table = $('.table-ticket_table');
		initDataTable(ticket_table, admin_url+'fixed_equipment/issue_table',[0],[0], InvoiceServerParams, [0 ,'desc']);

		$.each(InvoiceServerParams, function(i, obj) {
			$('select' + obj).on('change', function() {  
				ticket_table.DataTable().ajax.reload();
			});
		});

		$('#date_add').on('change', function() {
			ticket_table.DataTable().ajax.reload().columns.adjust().responsive.recalc();
		});

		var hidden_columns = [0];
		$('.table-ticket_table').DataTable().columns(hidden_columns).visible(false, false);
	})(jQuery);
	
	function fe_dt_custom_view(value, table, custom_input_name, clear_other_filters) {
		"use strict";

		var name =
		typeof custom_input_name == "undefined" ? "custom_view" : custom_input_name;
		if (typeof clear_other_filters != "undefined") {
			var filters = $("._filter_data div");
			$.each(filters, function () {
				var input_name = $(this).find("a").attr("data-cview");
				$('._filters input[name="' + input_name + '"]').val("");
			});
		}
		var _cinput = do_filter_active(name);
		if (_cinput != name) {
			value = "";
		}
		$('input[name="' + name + '"]').val(value);
		$(table).DataTable().ajax.reload();
	}

</script>
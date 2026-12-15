<script>
	
(function($) {
"use strict";

var work_orderServerParams = {
	"status": "[name='status']",
	"location": "[name='location']",
    "from_date": 'input[name="from_date"]',
    "to_date": 'input[name="to_date"]',
    };

var table_work_orders = $('.table-work_orders');    
initDataTable('.table-work_orders', window.location.href, [0], [0],
        work_orderServerParams, [1, 'desc']);

 $.each(work_orderServerParams, function(i, obj) {
    $('select' + obj).on('change', function() {  
        table_work_orders.DataTable().ajax.reload()
            .columns.adjust();
    });
});

 $('input[name="from_date"]').on('change', function() {
        table_work_orders.DataTable().ajax.reload()
                .columns.adjust();
    });
    $('input[name="to_date"]').on('change', function() {
        table_work_orders.DataTable().ajax.reload()
                .columns.adjust();
    });



})(jQuery);


function staff_bulk_actions(){
    'use strict';

    $('#table_work_order_bulk_actions').modal('show');
}

   // Leads bulk action
function staff_delete_bulk_action(event) {
    'use strict';

    if (confirm_delete()) {
      var mass_delete = $('#mass_delete').prop('checked');

      if(mass_delete == true){
        var ids = [];
        var data = {};

        data.mass_delete = true;
        data.rel_type = 'work_order';

        var rows = $('#table-work_orders').find('tbody tr');
        $.each(rows, function() {
          var checkbox = $($(this).find('td').eq(0)).find('input');
          if (checkbox.prop('checked') === true) {
            ids.push(checkbox.val());
        }
    });

        data.ids = ids;
        $(event).addClass('disabled');
        setTimeout(function() {
          $.post(admin_url + 'fixed_equipment/delete_bulk_action', data).done(function() {
            window.location.reload();
        }).fail(function(data) {
            $('#table_work_order_bulk_actions').modal('hide');
            alert_float('danger', data.responseText);
        });
    }, 200);
    }else{
        window.location.reload();
    }

}
}
</script>
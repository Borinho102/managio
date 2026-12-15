<script>
	

//preview work_order attachment
function preview_work_order_btn(invoker){
  "use strict"; 
    var id = $(invoker).attr('id');
    var rel_id = $(invoker).attr('rel_id');
    view_work_order_file(id, rel_id);
}

function view_work_order_file(id, rel_id) {
  "use strict"; 
      $('#work_order_file_data').empty();
      $("#work_order_file_data").load(admin_url + 'fixed_equipment/file_work_order/' + id + '/' + rel_id, function(response, status, xhr) {
          if (status == "error") {
              alert_float('danger', xhr.statusText);
          }
      });
}
function close_modal_preview(){
  "use strict"; 
 $('._project_file').modal('hide');
}

function delete_work_order_attachment(id) {
  "use strict"; 
    if (confirm_delete()) {
        requestGet('fixed_equipment/delete_work_order_attachment/' + id).done(function(success) {
            
                $("#work_order_pv_file").find('[data-attachment-id="' + id + '"]').remove();
            
        }).fail(function(error) {
            alert_float('danger', error.responseText);
        });
    }
  }
</script>

/**
 * add depreciation
 */
function add_remedy_type(){
    "use strict";
	$('#add').modal('show');
	$('#add .add-title').removeClass('hide');
	$('#add .edit-title').addClass('hide');
	$('#add input[name="id"]').val('');
}

/**
 * edit depreciation
 */
function edit_remedy_type(el){
    "use strict";
	$('#add').modal('show');
	$('#add .add-title').addClass('hide');
	$('#add .edit-title').removeClass('hide');
	$('#add input[name="id"]').val($(el).data('id'));
	$('#add input[name="name"]').val($(el).data('name'));

}
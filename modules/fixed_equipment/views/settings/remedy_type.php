<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div  class="row">
<?php if(is_admin() || 
    has_permission('fixed_equipment_work_order', '', 'create')
  
){ ?>
   <div class="col-md-12">
      <button class="btn btn-primary" onclick="add_remedy_type(); return false;"><?php echo _l('fe_add'); ?></button>
   </div>
   <div class="clearfix"></div>
   <br>
   <div class="clearfix"></div>
   <?php } ?>
   <div  class="col-md-12">
      <table class="table dt-table scroll-responsive">
       <thead>
         <tr>
            <th><?php echo _l('id'); ?></th>
            <th><?php echo _l('fe_name'); ?></th>
            <th><?php echo _l('options'); ?></th>
         </tr>
      </thead>
      <tbody>
         <?php foreach($remedy_types as $type){ ?>
            <tr>
               <td><?php echo new_html_entity_decode($type['id']); ?></td>
               <td><?php echo new_html_entity_decode($type['name']); ?></td>
               <td>
                  <a href="javascript:void(0);" onclick="edit_remedy_type(this); return false;" data-name="<?php echo html_entity_decode($type['name']); ?>" data-id="<?php echo html_entity_decode($type['id']); ?>" class="btn bt-icon btn-warning"><i class="fa fa-pencil"></i></a>

                  <a href="<?php echo admin_url('fixed_equipment/delete_remedy_type/'.$type['id']); ?>" class="_delete btn bt-icon btn-danger"><i class="fa fa-remove"></i></a>
               </td>
            </tr>

         <?php } ?>
      </tbody>
      <tfoot>
         <td></td>
         <td></td>

      </tfoot>
   </table>
</div>
</div>

<div class="modal fade" id="add" tabindex="-1" role="dialog">
 <div class="modal-dialog">
  <div class="modal-content">
   <div class="modal-header">
    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
    <h4 class="modal-title">
     <span class="add-title"><?php echo _l('fe_add_remedy_type'); ?></span>
     <span class="edit-title hide"><?php echo _l('fe_edit_remedy_type'); ?></span>
  </h4>
</div>
<?php echo form_open(admin_url('fixed_equipment/add_remedy_type'),array('id'=>'form_remedy_type')); ?>              
<div class="modal-body">
 <div class="row">
   <input type="hidden" name="id" value="">  
   <div class="col-md-12">
      <?php echo render_input('name','fe_name', '', 'text', ['required' => 'true']); ?>
   </div>

</div>
</div>
<div class="modal-footer">
  <button type="button" class="btn btn-default" data-dismiss="modal"><?php echo _l('close'); ?></button>
  <button type="submit" class="btn btn-info"><?php echo _l('submit'); ?></button>
</div>
<?php echo form_close(); ?>                   
</div> 
</div> 
</div> 
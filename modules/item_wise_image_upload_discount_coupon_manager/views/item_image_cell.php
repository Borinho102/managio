<?php
defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->helper('item_line_image/item_line_image');

$item_id = isset($item['id']) ? $item['id'] : 0;
$index = isset($index) ? $index : 0;
$items_indicator = isset($items_indicator) ? $items_indicator : 'items';

$image_url = '';
$image_name = '';

if ($item_id > 0) {
    $image_data = get_item_line_image($item_id);
    if ($image_data) {
        $image_url = get_item_line_image_url($image_data);
        $image_name = $image_data['file_name'];
    }
}
?>
<td class="item-image-cell">
    <div class="item-image-upload-wrapper">
        <input type="file" name="<?= $items_indicator; ?>[<?= $index; ?>][item_image]" class="item-image-upload" accept="image/*" data-item-id="<?= $item_id; ?>" style="display: none;">
        <div class="item-image-preview-container">
            <?php if ($image_url): ?>
                <img src="<?= $image_url; ?>" class="item-image-preview" alt="Item Image">
                <button type="button" class="btn btn-sm btn-danger item-image-remove" data-item-id="<?= $item_id; ?>"><i class="fa fa-times"></i></button>
                <input type="hidden" name="<?= $items_indicator; ?>[<?= $index; ?>][item_image_existing]" value="<?= $image_name; ?>">
            <?php else: ?>
                <div class="item-image-placeholder">
                    <i class="fa fa-image"></i>
                    <span><?= _l('item_line_image_upload'); ?></span>
                </div>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-sm btn-default item-image-upload-btn" data-item-id="<?= $item_id; ?>">
            <i class="fa fa-upload"></i> <?= $image_url ? _l('item_line_image_change') : _l('item_line_image_upload'); ?>
        </button>
    </div>
</td>



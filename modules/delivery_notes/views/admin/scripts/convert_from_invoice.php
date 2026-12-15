<?php defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('delivery_notes/Delivery_notes_model');

if (defined('CUSTOMIZATION_REQ_ENV') && CUSTOMIZATION_REQ_ENV == 'myfs') {
    if (empty($invoice->estimateid)) {
        $estimate = $this->estimates_model->db->where('invoiceid', $invoice->id)->get(db_prefix() . 'estimates')->row();
        $invoice->estimateid = $estimate->id ?? '';
    }
    if (empty($invoice->estimateid ?? '') && empty($invoice->delivery_noteid ?? '') && empty($invoice->deposit_from_estimate_id ?? '')) {
        return;
    }
}

$linked_delivery_notes = $CI->delivery_notes_model->get_delivery_notes_by_source('invoice', $invoice->id);
$has_linked_dns        = !empty($linked_delivery_notes);
$linked_dn_count       = count($linked_delivery_notes);
$allow_creating        = (int) get_option('delivery_note_allow_creating_from_invoice');
$allow_multiple        = $CI->delivery_notes_model->source_allows_multiple('invoice');
$display_layout        = get_option('delivery_note_source_display_layout');
$use_inline_list       = ($display_layout === 'inline_list');
$can_create_new        = $allow_creating && staff_can('create', 'delivery_notes') && !empty($invoice->clientid);
$all_items_delivered   = false;

if ($allow_multiple && $has_linked_dns) {
    $remaining_map = $CI->delivery_notes_model->get_remaining_items_for_source('invoice', $invoice->id);
    if (!empty($remaining_map)) {
        $all_items_delivered = array_sum(array_column($remaining_map, 'remaining')) <= 0;
    }
}

$show_convert_btn = $can_create_new
    && (!$has_linked_dns || $allow_multiple)
    && !$all_items_delivered;
?>

<div class="invoice_to_delivery_note pull-right">
    <?php if ($show_convert_btn) { ?>
    <div class="btn-group pull-right mleft5" data-toggle="tooltip"
        data-title="<?= _l('estimate_convert_to_delivery_note_full'); ?>">
        <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true"
            aria-expanded="false">
            <?php echo _l('estimate_convert_to_delivery_note'); ?> <span class="caret"></span>
        </button>
        <ul class="dropdown-menu">
            <?php if ($allow_multiple) : ?>
            <li><a
                    href="<?php echo admin_url('delivery_notes/prepare_from_invoice/' . $invoice->id); ?>"><?php echo _l('delivery_note_specify_quantities'); ?></a>
            </li>
            <li class="divider"></li>
            <?php endif; ?>
            <li><a
                    href="<?php echo admin_url('delivery_notes/convert_from_invoice/' . $invoice->id); ?>"><?php echo _l('convert_and_save_as_delivered'); ?></a>
            </li>
            <li class="divider"></li>
            <li><a
                    href="<?php echo admin_url('delivery_notes/convert_from_invoice/' . $invoice->id . '?save_as_new=true'); ?>"><?php echo _l('convert'); ?></a>
            </li>
        </ul>
    </div>
    <?php } ?>

    <?php if ($has_linked_dns) : ?>
    <div class="invoice_dn_links <?= !$allow_multiple && $linked_dn_count === 1 ? 'tw-inline-flex' : 'tw-flex'; ?> tw-justify-end tw-mb-4 tw-flex-wrap tw-space-x-0.5 tw-space-y-0.5"
        data-layout="<?php echo $display_layout; ?>" data-inline-preview="<?php echo $allow_multiple ? '1' : '0'; ?>">
        <?php if ($use_inline_list) : ?>
        <?php foreach ($linked_delivery_notes as $link) :
                    $formatted_dn = format_delivery_note_number($link->delivery_note_id);
                    if (empty($formatted_dn)) {
                        continue;
                    }
                ?>
        <a href="<?php echo admin_url('delivery_notes/list_delivery_notes/' . $link->delivery_note_id); ?>"
            class="btn btn-primary dn-inline-item">
            <?php echo $formatted_dn; ?>
        </a>
        <?php endforeach; ?>
        <?php elseif (!$allow_multiple && $linked_dn_count === 1) : ?>
        <?php
                $dn_id        = $linked_delivery_notes[0]->delivery_note_id;
                $formatted_dn = format_delivery_note_number($dn_id);
                if (!empty($formatted_dn)) :
                ?>
        <a href="<?php echo admin_url('delivery_notes/list_delivery_notes/' . $dn_id); ?>"
            class="btn btn-primary mleft10 pull-right">
            <?php echo $formatted_dn; ?>
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
(function() {
    var buttonsArea = document.querySelector('.panel-body ._buttons .pull-right');
    var convertContainer = document.querySelector('.invoice_to_delivery_note');

    if (convertContainer && buttonsArea) {
        buttonsArea.appendChild(convertContainer);
    }

    var dnLinksContainer = document.querySelector('.invoice_dn_links');
    if (dnLinksContainer) {
        var layout = dnLinksContainer.getAttribute('data-layout');
        var inlinePreview = dnLinksContainer.getAttribute('data-inline-preview') === '1';
        if (layout === 'inline_list' && inlinePreview) {
            var previewElement = document.querySelector('#invoice-preview, .invoice-preview, #tab_invoice');
            if (previewElement) {
                previewElement.insertAdjacentElement('beforebegin', dnLinksContainer);
            } else if (buttonsArea) {
                buttonsArea.appendChild(dnLinksContainer);
            }
        } else if (buttonsArea) {
            buttonsArea.appendChild(dnLinksContainer);
        }
    }
})();
</script>
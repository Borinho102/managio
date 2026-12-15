<?php defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('delivery_notes/Delivery_notes_model');

$source_type = $source_type ?? '';
$source_id = isset($source_id) ? (int) $source_id : 0;
$tab_id = $tab_id ?? '';
$empty_lang_key = $empty_lang_key ?? 'no_delivery_notes_found';
$amount_heading_lang_key = $amount_heading_lang_key ?? 'delivery_note_total';
$tab_anchor_controls = $tab_anchor_controls ?? ['tab_notes'];

$linked = $CI->delivery_notes_model->get_delivery_notes_by_source($source_type, $source_id);

$delivery_notes_rows = [];
if (!empty($linked)) {
    $dn_ids = array_map(function ($link) {
        return (int) $link->delivery_note_id;
    }, $linked);

    $delivery_notes_rows = $CI->db
        ->select(db_prefix() . 'delivery_notes.id, date, status, total, ' . db_prefix() . 'currencies.name as currency_name')
        ->from(db_prefix() . 'delivery_notes')
        ->join(db_prefix() . 'currencies', db_prefix() . 'currencies.id = ' . db_prefix() . 'delivery_notes.currency', 'left')
        ->where_in(db_prefix() . 'delivery_notes.id', $dn_ids)
        ->order_by(db_prefix() . 'delivery_notes.id', 'ASC')
        ->get()->result();
}
?>

<div role="tabpanel" class="tab-pane ptop10" id="<?php echo e($tab_id); ?>">
    <?php if (empty($delivery_notes_rows)) : ?>
    <p class="text-muted"><?php echo _l($empty_lang_key); ?></p>
    <?php else : ?>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?php echo _l('delivery_note_dt_table_heading_number'); ?></th>
                    <th><?php echo _l('delivery_note_dt_table_heading_date'); ?></th>
                    <th><?php echo _l('delivery_note_dt_table_heading_status'); ?></th>
                    <th class="text-right"><?php echo _l($amount_heading_lang_key); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($delivery_notes_rows as $dn) : ?>
                <tr>
                    <td>
                        <a href="<?php echo admin_url('delivery_notes/list_delivery_notes/' . $dn->id); ?>">
                            <?php echo format_delivery_note_number($dn->id); ?>
                        </a>
                    </td>
                    <td><?php echo _d($dn->date); ?></td>
                    <td><?php echo format_delivery_note_status($dn->status, 'inline-block', true); ?></td>
                    <td class="text-right"><?php echo app_format_money($dn->total, $dn->currency_name); ?></td>
                    <td class="text-right">
                        <a href="<?php echo admin_url('delivery_notes/list_delivery_notes/' . $dn->id); ?>"
                            class="btn btn-default btn-xs">
                            <i class="fa fa-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
(function() {
    var tabId = <?php echo json_encode($tab_id); ?>;
    var tabLink = document.querySelector('a[aria-controls="' + tabId + '"]');
    if (!tabLink) {
        return;
    }

    var anchorControls = <?php echo json_encode(array_values($tab_anchor_controls)); ?>;
    var anchor = null;

    for (var i = 0; i < anchorControls.length; i++) {
        anchor = document.querySelector('a[aria-controls="' + anchorControls[i] + '"]');
        if (anchor) {
            break;
        }
    }

    if (!anchor) {
        return;
    }

    anchor.closest('li').insertAdjacentElement('afterend', tabLink.closest('li'));
})();
</script>

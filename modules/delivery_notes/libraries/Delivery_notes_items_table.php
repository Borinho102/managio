<?php

defined('BASEPATH') or exit('No direct script access allowed');

include_once(APPPATH . 'libraries/App_items_table_template.php');

class Delivery_notes_items_table extends App_items_table_template
{
    public function __construct($transaction, $type, $for = 'html', $admin_preview = false)
    {
        // Required
        $this->type          = strtolower($type);
        $this->admin_preview = $admin_preview;
        $this->for           = $for;

        $this->set_transaction($transaction);
        $this->set_items($transaction->items);

        parent::__construct();
    }

    public function get_items()
    {
        return $this->items;
    }

    public function total_quantity()
    {
        if ($this->can_show_field('amount')) return app_format_money($this->transaction->total, $this->transaction->currency_name);

        $total = 0;
        foreach ($this->items as $item) {
            $total += floatval($item['qty']);
        }
        return $total;
    }

    protected function show_tax_per_item()
    {
        return $this->can_show_field('tax') &&
            $this->tax_per_item && hooks()->apply_filters('show_tax_per_item', true, [
                'type'        => $this->type,
                'transaction' => $this->transaction,
            ]);
    }

    public function can_show_field($field)
    {
        if ($this->for == 'html' && delivery_note_hide_fields_only_in_pdf()) return true;

        return !delivery_note_item_field_hidden($field);
    }

    /**
     * Load remaining qty snapshot for a delivery note from the DB.
     * Returns an array keyed by item_id => remaining_qty.
     *
     * @param int $delivery_note_id
     * @return array
     */
    public static function load_remaining_snapshot($delivery_note_id)
    {
        $ci = get_instance();
        $snapshot = [];
        if ($ci->db->table_exists(db_prefix() . 'delivery_note_item_remaining')) {
            $rows = $ci->db
                ->where('delivery_note_id', (int) $delivery_note_id)
                ->get(db_prefix() . 'delivery_note_item_remaining')
                ->result();
            foreach ($rows as $row) {
                $snapshot[(int) $row->item_id] = (float) $row->remaining_qty;
            }
        }
        return $snapshot;
    }

    /**
     * Calculate live remaining qty for each item in a tracked-source delivery note.
     *
     * @param int $delivery_note_id
     * @return array
     */
    public static function load_live_remaining($delivery_note_id)
    {
        $ci = get_instance();
        $ci->load->model('delivery_notes/Delivery_notes_model');

        if (!$ci->db->table_exists(db_prefix() . 'delivery_note_source_item_map')) {
            return [];
        }

        $relation = $ci->delivery_notes_model->get_delivery_note_source_relation($delivery_note_id);
        if (!$relation) {
            return [];
        }

        $remaining_by_source_item = $ci->delivery_notes_model->get_remaining_items_for_source($relation->source_type, $relation->source_id);
        if (empty($remaining_by_source_item)) {
            return [];
        }

        $dn_items = get_items_by_type('delivery_note', (int) $delivery_note_id);
        if (empty($dn_items)) {
            return [];
        }
        $dn_item_ids = array_column($dn_items, 'id');
        $mappings    = $ci->db->where_in('dn_item_id', $dn_item_ids)->get(db_prefix() . 'delivery_note_source_item_map')->result();

        $result = [];
        foreach ($mappings as $mapping) {
            $source_item_id = (int) $mapping->source_item_id;
            if (isset($remaining_by_source_item[$source_item_id])) {
                $result[(int) $mapping->dn_item_id] = $remaining_by_source_item[$source_item_id]['remaining'];
            }
        }
        return $result;
    }

    /**
     * Returns an empty string when no remaining data exists or remaining == 0.
     *
     * @param int   $item_id
     * @param array $remaining_snapshot  output of load_remaining_snapshot()
     * @return string
     */
    public static function remaining_tag_html($item_id, array $remaining_snapshot)
    {
        $item_id = (int) $item_id;
        if (!isset($remaining_snapshot[$item_id])) {
            return '';
        }
        $remaining = $remaining_snapshot[$item_id];
        if ($remaining == 0) {
            return '';
        }
        $color = $remaining < 0 ? '#c0392b' : '#888888';
        return '<br><small style="color:' . $color . ';white-space:nowrap;">'
            . '[' . floatVal($remaining) . ' ' . _l('delivery_note_remaining') . ']'
            . '</small>';
    }

    /**
     * Builds the actual table items rows preview
     * @return string
     */
    public function items()
    {
        $html = '';

        // Load per-item remaining for this DN when it is linked to a tracked source.
        if (get_option('delivery_note_po_qty_mode') === 'live_remaining') {
            $remaining_snapshot = self::load_live_remaining($this->transaction->id);
        } else {
            $remaining_snapshot = self::load_remaining_snapshot($this->transaction->id);
        }

        $descriptionItemWidth = $this->get_description_item_width();

        $regularItemWidth  = $this->get_regular_items_width(6);
        $customFieldsItems = $this->get_custom_fields_for_table();

        if ($this->for == 'html') {
            $descriptionItemWidth = $descriptionItemWidth - 5;
            $regularItemWidth     = $regularItemWidth - 5;
        }

        $i = 1;

        $hide_zero_qty = get_option('delivery_note_hide_zero_qty_items') == '1';

        foreach ($this->items as $item) {
            if ($hide_zero_qty && floatval($item['qty']) == 0) {
                continue;
            }

            $itemHTML = '';

            // Open table row
            $itemHTML .= '<tr' . $this->tr_attributes($item) . '>';

            // Table data number
            $itemHTML .= '<td' . $this->td_attributes() . ' align="center" width="5%">' . $i . '</td>';

            $itemHTML .= '<td class="description" align="left;" width="' . $descriptionItemWidth . '%">';

            /**
             * Item description
             */
            if (!empty($item['description'])) {
                $itemHTML .= '<span style="font-size:' . $this->get_pdf_font_size() . 'px;"><strong>'
                    . $this->period_merge_field($item['description'])
                    . '</strong></span>';

                if (!empty($item['long_description'])) {
                    $itemHTML .= '<br />';
                }
            }

            /**
             * Item long description
             */
            if (!empty($item['long_description'])) {
                $itemHTML .= '<span style="color:#424242;">' . $this->period_merge_field($item['long_description']) . '</span>';
            }

            $itemHTML .= '</td>';

            /**
             * Item custom fields
             */
            foreach ($customFieldsItems as $custom_field) {
                $itemHTML .= '<td align="left" width="' . $regularItemWidth . '%">' . get_custom_field_value($item['id'], $custom_field['id'], 'items') . '</td>';
            }

            /**
             * Item quantity
             */
            $itemHTML .= '<td align="right" width="' . $regularItemWidth . '%">' . floatVal($item['qty']);

            /**
             * Maybe item has added unit?
             */
            if ($item['unit']) {
                $itemHTML .= ' ' . $item['unit'];
            }

            /**
             * Show remaining balance from PO if a snapshot was stored and remaining != 0
             */
            $itemHTML .= self::remaining_tag_html($item['id'], $remaining_snapshot);

            $itemHTML .= '</td>';

            /**
             * Item rate
             * @var string
             */
            $rate = hooks()->apply_filters(
                'item_preview_rate',
                app_format_money($item['rate'], $this->transaction->currency_name, $this->exclude_currency()),
                ['item' => $item, 'transaction' => $this->transaction]
            );

            if ($this->can_show_field('rate'))
                $itemHTML .= '<td align="right" width="' . $regularItemWidth . '%">' . $rate . '</td>';

            /**
             * Items table taxes HTML custom function because it's too general for all features/options
             * @var string
             */
            if ($this->can_show_field('tax'))
                $itemHTML .= $this->taxes_html($item, $regularItemWidth);

            /**
             * Possible action hook user to include tax in item total amount calculated with the quantiy
             * eq Rate * QTY + TAXES APPLIED
             */
            $item_amount_with_quantity = hooks()->apply_filters(
                'item_preview_amount_with_currency',
                app_format_money(($item['qty'] * $item['rate']), $this->transaction->currency_name, $this->exclude_currency()),
                $item,
                $this->transaction,
                $this->exclude_currency()
            );

            if ($this->can_show_field('amount'))
                $itemHTML .= '<td class="amount" align="right" width="' . $regularItemWidth . '%">' . $item_amount_with_quantity . '</td>';

            // Close table row
            $itemHTML .= '</tr>';

            $html .= $itemHTML;

            $i++;
        }

        return $html;
    }

    /**
     * Html headings preview
     * @return string
     */
    public function html_headings()
    {
        $html = '<tr>';
        $html .= '<th align="center">' . $this->number_heading() . '</th>';
        $html .= '<th class="description" width="' . $this->get_description_item_width() . '%" align="left">' . $this->item_heading() . '</th>';

        $customFieldsItems = $this->get_custom_fields_for_table();
        foreach ($customFieldsItems as $cf) {
            $html .= '<th class="custom_field" align="left">' . $cf['name'] . '</th>';
        }

        $html .= '<th align="right">' . $this->qty_heading() . '</th>';

        if ($this->can_show_field('rate'))
            $html .= '<th align="right">' . $this->rate_heading() . '</th>';

        if ($this->can_show_field('tax') && $this->show_tax_per_item()) {
            $html .= '<th align="right">' . $this->tax_heading() . '</th>';
        }
        if ($this->can_show_field('amount'))
            $html .= '<th align="right">' . $this->amount_heading() . '</th>';
        $html .= '</tr>';

        return $html;
    }

    /**
     * PDF headings preview
     * @return string
     */
    public function pdf_headings()
    {
        $descriptionItemWidth = $this->get_description_item_width();
        $regularItemWidth     = $this->get_regular_items_width(6);
        $customFieldsItems    = $this->get_custom_fields_for_table();

        $tblhtml = '<tr height="30" bgcolor="' . get_option('pdf_table_heading_color') . '" style="color:' . get_option('pdf_table_heading_text_color') . ';">';

        $tblhtml .= '<th width="5%;" align="center">' . $this->number_heading() . '</th>';
        $tblhtml .= '<th width="' . $descriptionItemWidth . '%" align="left">' . $this->item_heading() . '</th>';

        foreach ($customFieldsItems as $cf) {
            $tblhtml .= '<th width="' . $regularItemWidth . '%" align="left">' . $cf['name'] . '</th>';
        }

        $tblhtml .= '<th width="' . $regularItemWidth . '%" align="right">' . $this->qty_heading() . '</th>';

        if ($this->can_show_field('rate'))
            $tblhtml .= '<th width="' . $regularItemWidth . '%" align="right">' . $this->rate_heading() . '</th>';

        if ($this->show_tax_per_item()) {
            $tblhtml .= '<th width="' . $regularItemWidth . '%" align="right">' . $this->tax_heading() . '</th>';
        }
        if ($this->can_show_field('amount'))
            $tblhtml .= '<th width="' . $regularItemWidth . '%" align="right">' . $this->amount_heading() . '</th>';

        $tblhtml .= '</tr>';
        return $tblhtml;
    }

    /**
     * Check for period merge field for recurring invoices
     *
     * @return string
     */
    protected function period_merge_field($text)
    {
        if ($this->type != 'invoice') {
            return $text;
        }

        // Is subscription invoice
        if (!property_exists($this->transaction, 'recurring_type')) {
            return $text;
        }

        $startDate       = $this->transaction->date;
        $originalInvoice = $this->transaction->is_recurring_from ?
            $this->ci->invoices_model->get($this->transaction->is_recurring_from) :
            $this->transaction;

        if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $startDate)) {
            $startDate = to_sql_date($startDate);
        }

        if ($originalInvoice->custom_recurring == 0) {
            $originalInvoice->recurring_type = 'month';
        }

        $nextDate = date('Y-m-d', strtotime(
            '+' . $originalInvoice->recurring . ' ' . strtoupper($originalInvoice->recurring_type),
            strtotime($startDate)
        ));

        return str_ireplace('{period}', _d($startDate) . ' - ' . _d(date('Y-m-d', strtotime('-1 day', strtotime($nextDate)))), $text);
    }

    protected function get_description_item_width()
    {
        $item_width = hooks()->apply_filters('item_description_td_width', 38);

        // If show item taxes is disabled in PDF we should increase the item width table heading
        return $this->show_tax_per_item() == 0 ? $item_width + 15 : $item_width;
    }

    protected function commonFields()
    {
        return ['rate', 'amount'];
    }

    protected function get_regular_items_width($adjustment)
    {
        $descriptionItemWidth = $this->get_description_item_width();
        $customFieldsItems    = $this->get_custom_fields_for_table();
        // Calculate headings width, in case there are custom fields for items
        $totalheadings = $this->show_tax_per_item() == 1 ? 4 : 3;
        foreach ($this->commonFields() as $field) {
            if (!$this->can_show_field($field) && $totalheadings > 0) {
                $totalheadings = $totalheadings - 1;
                $adjustment--;
            }
        }
        $totalheadings += count($customFieldsItems);

        return (100 - ($descriptionItemWidth + $adjustment)) / $totalheadings;
    }
}

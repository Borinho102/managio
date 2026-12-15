<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Zero-Quantity Item Filter
 *
 * When delivery_note_hide_zero_qty_items = 1, any line item with qty == 0
 * is removed from the document at save time, not just hidden in the PDF.
 *
 * Covers both create (before_delivery_note_added) and
 * update (before_delivery_note_updated) paths.
 */

// ---------------------------------------------------------------------------
// On create: strip zero-qty items before the DN is inserted
// ---------------------------------------------------------------------------
hooks()->add_filter('before_delivery_note_added', function ($hook_data) {
    if (get_option('delivery_note_hide_zero_qty_items') != '1') {
        return $hook_data;
    }

    if (!empty($hook_data['items'])) {
        $hook_data['items'] = array_values(array_filter(
            $hook_data['items'],
            function ($item) {
                return (float) ($item['qty'] ?? 0) != 0;
            }
        ));
    }

    return $hook_data;
}, 10, 1);

// ---------------------------------------------------------------------------
// On update: move zero-qty existing items to removed_items; strip zero-qty
// new items before they are inserted
// ---------------------------------------------------------------------------
hooks()->add_filter('before_delivery_note_updated', function ($hook_data, $id) {

    if (get_option('delivery_note_hide_zero_qty_items') != '1') {
        return $hook_data;
    }

    // Existing items being updated — if qty hits 0, schedule for removal
    if (!empty($hook_data['items'])) {
        $keep   = [];
        $remove = isset($hook_data['removed_items']) ? $hook_data['removed_items'] : [];

        foreach ($hook_data['items'] as $item) {
            if ((float) ($item['qty'] ?? 1) == 0 && !empty($item['itemid'])) {
                $remove[] = $item['itemid'];
            } else {
                $keep[] = $item;
            }
        }

        $hook_data['items']         = $keep;
        $hook_data['removed_items'] = array_unique($remove);
    }

    // New items being added in the same save — strip zero-qty entries
    if (!empty($hook_data['newitems'])) {
        $hook_data['newitems'] = array_values(array_filter(
            $hook_data['newitems'],
            function ($item) {
                return (float) ($item['qty'] ?? 0) != 0;
            }
        ));
    }

    return $hook_data;
}, 10, 2);
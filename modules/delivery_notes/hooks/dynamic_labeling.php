<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Dynamic Document Labeling (Reference Number Override)
 *
 * When a Delivery Note has a Reference Number set, its document label is
 * overridden to use that reference instead of the sequential number:
 *   DN-000001/03/2026  →  DN-FEDEX12345/03/2026
 *
 * Invoices converted from a DN automatically inherit the same reference:
 *   INV-000001/03/2026  →  INV-FEDEX12345/03/2026
 *
 * Settings (Admin → Settings → Finance → Delivery Notes):
 *   dn_ddl_include_serial_number   – also append the padded sequential number
 *   dn_ddl_number_format_override  – force a specific number format (1-4)
 */

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

if (!function_exists('dn_ddl_format_with_reference')) {
    /**
     * Build a document label using the reference number instead of the sequential
     * number, preserving the prefix and date suffix of the configured format.
     *
     * @param int      $number_format  Document number format (1-4)
     * @param string   $prefix         Document prefix e.g. "DN-"
     * @param string   $date           Document date (Y-m-d or strtotime-compatible)
     * @param string   $reference_no   Reference number replacing the sequential number
     * @param int|null $sequential     Raw sequential number; used when $include_serial is true
     * @param bool     $include_serial Append padded sequential number after reference
     * @return string
     */
    function dn_ddl_format_with_reference($number_format, $prefix, $date, $reference_no, $sequential = null, $include_serial = false)
    {
        $reference_no = trim((string) ($reference_no ?? ''));
        $ts           = strtotime($date);

        $core = $reference_no;
        if ($include_serial && $sequential !== null) {
            $padding = (int) get_option('number_padding_prefixes');
            $padded  = str_pad((int) $sequential, $padding, '0', STR_PAD_LEFT);
            $core    = $reference_no . '-' . $padded;
        }

        if ($number_format == 1) {
            return $prefix . $core;
        } elseif ($number_format == 2) {
            return $prefix . date('Y', $ts) . '/' . $core;
        } elseif ($number_format == 3) {
            return $prefix . $core . '-' . date('y', $ts);
        } elseif ($number_format == 4) {
            return $prefix . $core . '/' . date('m', $ts) . '/' . date('Y', $ts);
        }

        return $prefix . $core;
    }
}

if (!function_exists('dn_ddl_get_dn_reference')) {
    /**
     * Fetch reference_no for a delivery note with per-request static cache.
     *
     * @param  int         $dn_id
     * @return string|null Trimmed reference_no, or null if not set
     */
    function dn_ddl_get_dn_reference($dn_id)
    {
        static $cache = [];

        $id = (int) $dn_id;
        if ($id <= 0) {
            return null;
        }

        if (array_key_exists($id, $cache)) {
            return $cache[$id];
        }

        $row = get_instance()->db
            ->select('reference_no')
            ->from(db_prefix() . 'delivery_notes')
            ->where('id', $id)
            ->get()->row();

        $ref        = $row ? trim((string) ($row->reference_no ?? '')) : '';
        $cache[$id] = $ref !== '' ? $ref : null;

        return $cache[$id];
    }
}

if (!function_exists('dn_ddl_get_invoice_reference')) {
    /**
     * Resolve reference_no for an invoice from its source delivery note(s).
     * When multiple DNs were merged (comma-separated delivery_noteid), the first
     * one that has a reference_no is used.
     *
     * @param  int         $invoice_id
     * @return string|null
     */
    function dn_ddl_get_invoice_reference($invoice_id)
    {
        static $cache = [];

        $id = (int) $invoice_id;
        if ($id <= 0) {
            return null;
        }

        if (array_key_exists($id, $cache)) {
            return $cache[$id];
        }

        $cache[$id] = null;

        $invoice = get_instance()->db
            ->select('delivery_noteid')
            ->from(db_prefix() . 'invoices')
            ->where('id', $id)
            ->get()->row();

        if (!$invoice || empty($invoice->delivery_noteid)) {
            return null;
        }

        foreach (array_filter(array_map('intval', explode(',', $invoice->delivery_noteid))) as $dn_id) {
            $ref = dn_ddl_get_dn_reference($dn_id);
            if ($ref !== null) {
                $cache[$id] = $ref;
                break;
            }
        }

        return $cache[$id];
    }
}

if (!function_exists('dn_ddl_resolve_settings')) {
    /**
     * Read DDL settings and resolve the effective number_format.
     *
     * @param  int   $doc_number_format  The document's own number_format
     * @return array ['number_format' => int, 'include_serial' => bool]
     */
    function dn_ddl_resolve_settings($doc_number_format)
    {
        $override = (int) get_option('dn_ddl_number_format_override');
        return [
            'number_format'  => $override > 0 ? $override : (int) $doc_number_format,
            'include_serial' => (bool) (int) get_option('dn_ddl_include_serial_number'),
        ];
    }
}

// ---------------------------------------------------------------------------
// Unique Reference Check Helpers
// ---------------------------------------------------------------------------

if (!function_exists('dn_ddl_reference_exists_in_dn')) {
    /**
     * Check whether another delivery note already uses the given reference_no.
     *
     * @param  string $reference_no
     * @param  int    $exclude_id  DN ID to exclude (the one being edited, 0 for new)
     * @return bool
     */
    function dn_ddl_reference_exists_in_dn($reference_no, $exclude_id = 0)
    {
        if ($reference_no === '') {
            return false;
        }
        $db = get_instance()->db;
        $db->select('id')->from(db_prefix() . 'delivery_notes')->where('reference_no', $reference_no);
        if ($exclude_id > 0) {
            $db->where('id !=', (int) $exclude_id);
        }
        return $db->get()->num_rows() > 0;
    }
}

if (!function_exists('dn_ddl_reference_exists_in_invoice')) {
    /**
     * Check whether another invoice already carries the given reference_no via its source DN.
     *
     * @param  string $reference_no
     * @param  int    $exclude_invoice_id  Invoice ID to exclude (0 for new)
     * @return bool
     */
    function dn_ddl_reference_exists_in_invoice($reference_no, $exclude_invoice_id = 0)
    {
        if ($reference_no === '') {
            return false;
        }
        $db         = get_instance()->db;
        $prefix     = db_prefix();
        $ref_safe   = $db->escape($reference_no);
        $exclude_id = (int) $exclude_invoice_id;

        $sql = "SELECT i.id FROM {$prefix}invoices i
                INNER JOIN {$prefix}delivery_notes dn
                    ON FIND_IN_SET(dn.id, i.delivery_noteid) > 0
                WHERE dn.reference_no = {$ref_safe}"
            . ($exclude_id > 0 ? " AND i.id != {$exclude_id}" : '')
            . ' LIMIT 1';

        return $db->query($sql)->num_rows() > 0;
    }
}

// ---------------------------------------------------------------------------
// Hooks
// ---------------------------------------------------------------------------
if ((int)get_option('delivery_note_ddl_enabled') === 1) {

    hooks()->add_filter('format_delivery_note_number', function ($number, $data) {
        $id = $data['id'] ?? 0;
        if (!$id) {
            return $number;
        }

        $ref = dn_ddl_get_dn_reference($id);
        if ($ref === null) {
            return $number;
        }

        $dn = $data['delivery_note'] ?? null;
        if (!$dn || !isset($dn->number_format, $dn->prefix, $dn->date, $dn->number)) {
            $dn = get_instance()->db
                ->select('number_format, prefix, date, number')
                ->from(db_prefix() . 'delivery_notes')
                ->where('id', $id)
                ->get()->row();
        }

        if (!$dn) {
            return $number;
        }

        $s = dn_ddl_resolve_settings($dn->number_format);
        return dn_ddl_format_with_reference($s['number_format'], $dn->prefix, $dn->date, $ref, $dn->number, $s['include_serial']);
    }, 10, 2);


    hooks()->add_filter('format_invoice_number', function ($number, $data) {
        // Preserve the "DRAFT" label
        $invoice = $data['invoice'] ?? null;
        if ($invoice && (int) ($invoice->status ?? 0) === 6) {
            return $number;
        }

        $id = (int) ($data['id'] ?? 0);
        if (!$id) {
            return $number;
        }

        $ref = dn_ddl_get_invoice_reference($id);
        if ($ref === null) {
            return $number;
        }

        if (!$invoice || !isset($invoice->number_format, $invoice->prefix, $invoice->date, $invoice->number)) {
            $invoice = get_instance()->db
                ->select('number_format, prefix, date, number, status')
                ->from(db_prefix() . 'invoices')
                ->where('id', $id)
                ->get()->row();
        }

        if (!$invoice || (int) $invoice->status === 6) {
            return $number;
        }

        $s = dn_ddl_resolve_settings($invoice->number_format);
        return dn_ddl_format_with_reference($s['number_format'], $invoice->prefix, $invoice->date, $ref, $invoice->number, $s['include_serial']);
    }, 10, 2);

    // ---------------------------------------------------------------------------
    // Unique Reference Validation Hooks
    // ---------------------------------------------------------------------------

    /**
     * Hook: validate unique reference when saving a DN via form (add or edit).
     * Fires: delivery_note_pre_save_validate($error_or_null, $data, $dn_id)
     */
    hooks()->add_filter('delivery_note_pre_save_validate', function ($error, $data, $dn_id) {
        if ($error) {
            return $error;
        }
        if ((int) get_option('dn_ddl_unique_reference_check') !== 1) {
            return null;
        }
        if ((bool) (int) get_option('dn_ddl_include_serial_number')) {
            return null; // serial numbers differentiate documents; duplicates are fine
        }

        $ref = trim((string) ($data['reference_no'] ?? ''));
        if ($ref === '') {
            return null;
        }

        if (dn_ddl_reference_exists_in_dn($ref, (int) $dn_id)) {
            return _l('dn_ddl_duplicate_reference_error', htmlspecialchars($ref));
        }

        return null;
    }, 10, 3);

    /**
     * Hook: validate unique reference when anything is converted/copied to a new DN.
     * Fires: delivery_note_pre_create_validate($error_or_null, $new_dn_data)
     */
    hooks()->add_filter('delivery_note_pre_create_validate', function ($error, $data) {
        if ($error) {
            return $error;
        }
        if ((int) get_option('dn_ddl_unique_reference_check') !== 1) {
            return null;
        }
        if ((bool) (int) get_option('dn_ddl_include_serial_number')) {
            return null;
        }

        $ref = trim((string) ($data['reference_no'] ?? ''));
        if ($ref === '') {
            return null;
        }

        if (dn_ddl_reference_exists_in_dn($ref, 0)) {
            return _l('dn_ddl_duplicate_reference_error', htmlspecialchars($ref));
        }

        return null;
    }, 10, 2);

    /**
     * Hook: validate unique reference when a DN is converted to an invoice.
     * Fires: delivery_note_to_invoice_pre_create_validate($error_or_null, $new_invoice_data)
     */
    hooks()->add_filter('delivery_note_to_invoice_pre_create_validate', function ($error, $invoice_data) {
        if ($error) {
            return $error;
        }
        if ((int) get_option('dn_ddl_unique_reference_check') !== 1) {
            return null;
        }
        if ((bool) (int) get_option('dn_ddl_include_serial_number')) {
            return null;
        }

        $dn_ids = array_filter(array_map('intval', explode(',', (string) ($invoice_data['delivery_noteid'] ?? ''))));
        foreach ($dn_ids as $dn_id) {
            $ref = dn_ddl_get_dn_reference($dn_id);
            if ($ref !== null && dn_ddl_reference_exists_in_invoice($ref, 0)) {
                return _l('dn_ddl_duplicate_reference_error', htmlspecialchars($ref));
            }
        }

        return null;
    }, 10, 2);
}
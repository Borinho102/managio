<?php
/**
 * Coupon injection code for PDF views
 * This file is included in PDF view files to inject coupon display
 * It should be included right after the discount section, before taxes
 */
// Inject coupon for invoices
if (isset($invoice) && !empty($invoice->coupon_code) && isset($invoice->coupon_discount) && (float)$invoice->coupon_discount > 0) {
    if (isset($tbltotal)) {
        $tbltotal .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($invoice->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($invoice->coupon_discount, $invoice->currency_name) . '</td>
    </tr>';
    }
}

// Inject coupon for proposals
if (isset($proposal) && !empty($proposal->coupon_code) && isset($proposal->coupon_discount) && (float)$proposal->coupon_discount > 0) {
    if (isset($items_html)) {
        $items_html .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($proposal->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($proposal->coupon_discount, $proposal->currency_name) . '</td>
    </tr>';
    }
}

// Inject coupon for estimates
if (isset($estimate) && !empty($estimate->coupon_code) && isset($estimate->coupon_discount) && (float)$estimate->coupon_discount > 0) {
    if (isset($tbltotal)) {
        $tbltotal .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($estimate->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($estimate->coupon_discount, $estimate->currency_name) . '</td>
    </tr>';
    }
}


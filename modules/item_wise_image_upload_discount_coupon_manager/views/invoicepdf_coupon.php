<?php
/**
 * Coupon injection snippet for invoice PDF
 * This code should be inserted after discount row, before taxes
 */
if (isset($invoice) && !empty($invoice->coupon_code) && isset($invoice->coupon_discount) && (float)$invoice->coupon_discount > 0) {
    $tbltotal .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($invoice->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($invoice->coupon_discount, $invoice->currency_name) . '</td>
    </tr>';
}


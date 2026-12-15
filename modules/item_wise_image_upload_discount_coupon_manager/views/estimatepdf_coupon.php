<?php
/**
 * Coupon injection snippet for estimate PDF
 * This code should be inserted after discount row, before taxes
 */
if (isset($estimate) && !empty($estimate->coupon_code) && isset($estimate->coupon_discount) && (float)$estimate->coupon_discount > 0) {
    $tbltotal .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($estimate->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($estimate->coupon_discount, $estimate->currency_name) . '</td>
    </tr>';
}


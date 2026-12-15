<?php
/**
 * Coupon injection snippet for proposal PDF
 * This code should be inserted after discount row, before taxes
 */
if (isset($proposal) && !empty($proposal->coupon_code) && isset($proposal->coupon_discount) && (float)$proposal->coupon_discount > 0) {
    $items_html .= '
    <tr>
        <td align="right" width="85%"><strong>' . _l('coupon_code') . ' (' . e($proposal->coupon_code) . '):</strong></td>
        <td align="right" width="15%">-' . app_format_money($proposal->coupon_discount, $proposal->currency_name) . '</td>
    </tr>';
}


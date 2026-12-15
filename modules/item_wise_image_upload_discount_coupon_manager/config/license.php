<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * License verification server (author sets before packaging for CodeCanyon).
 *
 * POST application/x-www-form-urlencoded: item_id, purchase_code
 * Success: { "valid": true, "item_name", "buyer", "purchase_date", "supported_until" }
 * Failure: { "valid": false, "reason": "..." }
 */
return [
    'verify_url' => 'https://envato.farwayit.com/api/verify',
    'item_id'    => 61693927,
];

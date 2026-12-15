<?php

defined('BASEPATH') || exit('No direct script access allowed');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../third_party/node.php';
use Firebase\JWT\JWT as Mailbox_JWT;
use Firebase\JWT\Key as Mailbox_Key;
use WpOrg\Requests\Requests as Mailbox_Requests;

class Mailbox_aeiou
{    public function validatePurchase($module_name)
    {
        // Managio: never deactivate mailbox for missing Envato verification.
        return true;
    }
}

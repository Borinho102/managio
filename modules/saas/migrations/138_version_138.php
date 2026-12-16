<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Publish Custom PDF in the SaaS module catalog and enable it for Invest Logistic.
 */
class Migration_Version_138 extends App_module_migration
{
    public function up()
    {
        if (function_exists('saas_ensure_custom_pdf_catalog')) {
            saas_ensure_custom_pdf_catalog();
        }
        if (function_exists('saas_enable_custom_pdf_for_invest_logistic')) {
            saas_enable_custom_pdf_for_invest_logistic();
        }
    }
}

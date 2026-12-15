<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Fix duplicate Message-ID headers (RFC 5322 compliance)
 * Version: 2.1.9
 * 
 * Code-only fix — no database changes required.
 * Removes the broken reflection-based Message-ID header cleanup that was
 * corrupting CI_Email's _headers array and causing duplicate Message-ID
 * headers in sent emails. Gmail and other strict MTAs reject such messages
 * as RFC 5322 non-compliant.
 */
class Migration_Version_219 extends App_module_migration
{
    public function up()
    {
        // No database changes — this migration is a code-only fix.
    }

    public function down()
    {
        // No rollback needed.
    }
}

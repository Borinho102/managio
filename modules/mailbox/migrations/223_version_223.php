<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migration: Register the mailbox_debug_mode option (Settings -> Mailbox).
 * Version: 2.2.3
 *
 * Debug Mode gates verbose diagnostic logging (connection details, messages
 * found per folder, duplicate-skip reasons, folder-state dumps). Off by
 * default. The option row must exist for the settings page to be able to
 * save it - Perfex's settings handler only updates existing options.
 *
 * Applied via the normal migration counter so existing live installs pick
 * it up on the next module upgrade — install.php only re-runs on a full
 * (re)activation, which most upgrades do not trigger.
 */
class Migration_Version_223 extends App_module_migration
{
    public function up()
    {
        if (get_option('mailbox_debug_mode') === false || get_option('mailbox_debug_mode') === '') {
            add_option('mailbox_debug_mode', '0');
        }
    }

    public function down()
    {
        // Keep the option; it is harmless and removing it would lose the
        // admin's chosen setting on a version rollback.
    }
}

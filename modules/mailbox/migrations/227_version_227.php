<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Placeholder migration - keeps the migration sequence contiguous.
 *
 * The module numbers migrations as version * 100 (2.2.4 -> 224, 2.3.0 -> 230,
 * 2.3.1 -> 231). Versions 2.2.5 through 2.2.9 were never released, which left a
 * 225-229 gap that Perfex's migration integrity check flags as
 * "gap in the migration sequence". These no-op migrations close the gap
 * without touching any schema. They do nothing and are always safe to run.
 */
class Migration_Version_227 extends App_module_migration
{
    public function up()
    {
        // Intentionally empty. See the file header.
    }
}

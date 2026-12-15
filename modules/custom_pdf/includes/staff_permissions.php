<?php

/*
 * Inject permissions Feature and Capabilities for custom pdf module
 */
hooks()->add_filter('staff_permissions', function ($permissions) {
    $viewGlobalName = _l('permission_view');
    $allPermissionsArray = [
        'view' => $viewGlobalName,
        'create' => _l('permission_create'),
        'edit' => _l('permission_edit'),
    ];
    $permissions['custompdf'] = [
        'name' => _l('custom_pdf'),
        'capabilities' => $allPermissionsArray,
    ];

    return $permissions;
});
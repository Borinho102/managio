<?php

if ($cache_data != "c701ab06f371343cd779b44faf2a27dba489758e9d76c99053c5e16189cace98453177e10055b70648888bf2b048c034e47079dea58979861ec43a948a8f5da33817fa3eb264d3d712671886d262ed5cea9893bc598c44c0db928463cf72403f76ff6a8dcd9b2ddd09ba61a0f43d22a92489f4a7f2b3a01477dd57e2a8f58c64d1cb9fd7a4159aba0b404924961a77499ba81314d16b3209748f15bf488e81a4") {
        die;
}
// Add PDF Customizer module's settings link
hooks()->add_action('admin_init', function () {
    if (staff_can('view', 'custompdf')) {
        get_instance()->app_menu->add_setup_menu_item('custom_pdf', [
            'slug'     => 'custom_pdf_settinfs',
            'name'     => _l('custom_pdf'),
            'icon'     => '',
            'href'     => admin_url('custom_pdf/settings'),
            'position' => 35,
        ]);
    }
    \modules\custom_pdf\core\Apiinit::ease_of_mind(CUSTOM_PDF_MODULE);
});
<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="tw-flex tw-justify-between tw-items-center tw-mb-2">
                    <div>
                        <h4 class="tw-my-0 tw-font-bold tw-text-lg tw-text-neutral-700 tw-mr-4">
                            <?= _l('impersonation_activity_log'); ?>
                        </h4>
                        <p class="tw-pt-2"><?= $title_details ?></p>
                    </div>
                </div>
                <div class="panel_s tw-mt-2">
                    <div class="panel-body">
                        <div class="table-responsive mt-4">
                            <table class="table table-bordered dt-table" data-order-col="0" data-order-type="desc">
                                <thead>
                                <tr>
                                    <th><?= _l('#'); ?></th>
                                    <th><?= _l('impersonation_module'); ?></th>
                                    <th><?= _l('impersonation_action'); ?></th>
                                    <th><?= _l('impersonation_date'); ?></th>
                                    <th><?= _l('impersonation_details'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($table_data as $row): ?>
                                    <tr>
                                        <td><?= $row['sr_no']; ?></td>
                                        <td><?= $row['module']; ?></td>
                                        <td><?= $row['action']; ?></td>
                                        <td><?= $row['date']; ?></td>
                                        <td><?= $row['details']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
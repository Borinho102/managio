<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="tw-flex tw-justify-between tw-items-center tw-mb-2">
                    <div class="tw-flex tw-items-center">
                        <h4 class="tw-my-0 tw-font-bold tw-text-lg tw-text-neutral-700 tw-mr-4">
                            <?= _l('impersonation_log'); ?>
                        </h4>
                    </div>
                    <div class="tw-space-x-3 tw-flex tw-items-center">
                        <?php if(isset($input_data) && !empty($input_data)){ ?>
                            <a href="<?= admin_url('impersonation/log'); ?>"
                               class="btn btn-default">
                                <?= _l('impersonation_clear_filter'); ?>
                            </a>
                        <?php } ?>
                        <?php if(isset($input_data) && !empty($input_data)){ ?>
                            <button type="button" data-toggle="modal" data-target="#impersonationFilterModal" title="<?= _l('filter'); ?>"
                                    class="btn btn-primary">
                                <?= _l('filter'); ?>
                            </button>
                        <?php }else{ ?>
                            <button type="button" data-toggle="modal" data-target="#impersonationFilterModal" title="<?= _l('filter'); ?>"
                                    class="btn btn-default">
                                <?= _l('filter'); ?>
                            </button>
                        <?php } ?>
                        <?php if(staff_can('can_clear_log', IMPERSONATION_MODULE_NAME)) { ?>
                        <a href="<?= admin_url('impersonation/clear_log'); ?>"
                           class="btn btn-danger _delete">
                            <?= _l('impersonation_clear_log'); ?>
                        </a>
                        <?php } ?>
                    </div>
                </div>
                <div class="panel_s tw-mt-2">
                    <div class="panel-body">
                        <div class="table-responsive mt-4">
                            <table class="table table-bordered dt-table" data-order-col="0" data-order-type="desc">
                                <thead>
                                    <tr>
                                        <th><?= _l('#'); ?></th>
                                        <th><?= _l('impersonation_by'); ?></th>
                                        <th><?= _l('impersonation_to'); ?></th>
                                        <th><?= _l('impersonation_user_type'); ?></th>
                                        <th><?= _l('impersonation_ip_address'); ?></th>
                                        <th><?= _l('impersonation_device'); ?></th>
                                        <th><?= _l('impersonation_start_time'); ?></th>
                                        <th><?= _l('impersonation_end_time'); ?></th>
                                        <th><?= _l('impersonation_duration'); ?></th>
                                        <th><?= _l('impersonation_action'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($table_data as $row): ?>
                                    <tr>
                                        <td><?= $row['sr_no']; ?></td>
                                        <td><?= $row['impersonator']; ?></td>
                                        <td><?= $row['impersonated']; ?></td>
                                        <td><?= $row['user_type']; ?></td>
                                        <td><?= $row['ip']; ?></td>
                                        <td><?= $row['device']; ?></td>
                                        <td><?= $row['start_time']; ?></td>
                                        <td><?= $row['end_time']; ?></td>
                                        <td><?= $row['duration']; ?></td>
                                        <td><?= $row['action']; ?></td>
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
<div class="modal fade" id="impersonationFilterModal" tabindex="-1" role="dialog" aria-labelledby="impersonationFilterModalLabel">
    <div class="modal-dialog" role="document">
        <form class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
                <h4 class="modal-title">
                    <span><?= _l('filter'); ?></span>
                </h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="impersonation_filter_user_type"><?= _l('impersonation_user_type'); ?></label>
                    <select id="impersonation_filter_user_type" name="user_type" class="form-control selectpicker">
                        <option value="all" <?= isset($input_data['user_type']) && $input_data['user_type'] == 'all' ? 'selected' : ''; ?>><?= _l('impersonation_all'); ?></option>
                        <option value="staff" <?= isset($input_data['user_type']) && $input_data['user_type'] == 'staff' ? 'selected' : ''; ?>><?= _l('impersonation_staff'); ?></option>
                        <option value="customer" <?= isset($input_data['user_type']) && $input_data['user_type'] == 'customer' ? 'selected' : ''; ?>><?= _l('impersonation_customer'); ?></option>
                    </select>
                </div>
                <div class="form-group" id="impersonation_filter_user_type_fg" <?= isset($input_data['user_type']) ? ($input_data['user_type'] == 'all' ? 'style="display: none;"' : '') : 'style="display: none;' ?>>
                    <label for="impersonation_filter_user"><?= _l('impersonation_user'); ?></label>
                    <select id="impersonation_filter_user" name="user" class="form-control selectpicker" data-live-search="true">
                        <option value="all" <?= isset($input_data['user']) && $input_data['user'] == 'all' ? 'selected' : ''; ?>><?= _l('all'); ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="start_date"><?= _l('impersonation_start_date'); ?></label>
                    <input type="date" name="start_date" class="form-control datepicker" value="<?= isset($input_data['start_date']) ? $input_data['start_date'] : ''; ?>">
                </div>
                <div class="form-group">
                    <label for="end_date"><?= _l('impersonation_end_date'); ?></label>
                    <input type="date" name="end_date" class="form-control datepicker" value="<?= isset($input_data['end_date']) ? $input_data['end_date'] : ''; ?>">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"><?= _l('close'); ?></button>
                <button type="submit" id="impersonation-submit-btn" class="btn btn-primary"><?= _l('filter'); ?></button>
            </div>
        </form>
    </div>
</div>
<?php init_tail(); ?>
<script>
    $( document ).ready(function()
    {
        fetchImpersonationFilterUser();

        $('#impersonation_filter_user_type').on('change', function ()
        {
            var user_type = $(this).val();
            if (user_type == 'all')
            {
                $('#impersonation_filter_user_type_fg').hide();
            }
            else
            {
                $('#impersonation_filter_user_type_fg').show();
                fetchImpersonationFilterUser();
            }
        });

        function fetchImpersonationFilterUser()
        {
            var type = $('#impersonation_filter_user_type').val();
            var $userSelect = $('#impersonation_filter_user');

            $userSelect.html('<option value=""><?= _l('impersonation_loading') ?></option>');

            if (!type) {
                $userSelect.empty().append('<option value="all"><?= _l('impersonation_all') ?></option>');
                return;
            }

            $.post(admin_url + 'impersonation/get_users_by_type', { type: type }, function (data)
            {
                var selectedEalUser = '<?= isset($input_data['user']) ? $input_data['user'] : ''; ?>';
                $userSelect.empty().append('<option value="all"><?= _l('impersonation_all') ?></option>');
                data.forEach(function (user)
                {
                    let label = '';
                    if (type === 'staff')
                    {
                        label = user.name;
                        var selected = (selectedEalUser !== '' && selectedEalUser == user.id) ? ' selected' : '';
                        $userSelect.append('<option value="' + user.id + '"' + selected + '>' + label + '</option>');
                    }
                    else if (type === 'customer')
                    {
                        label = user.firstname + ' ' + user.lastname + ' (' + user.company + ')';
                        var selected = (selectedEalUser !== '' && selectedEalUser == user.userid) ? ' selected' : '';
                        $userSelect.append('<option value="' + user.userid + '"' + selected + '>' + label + '</option>');
                    }

                    $userSelect.selectpicker('refresh');
                });
            }, 'json');
        }
    });
</script>
</body>
</html>
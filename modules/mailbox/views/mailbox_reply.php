<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>

<?php echo form_open_multipart($this->uri->uri_string(), ['id' => 'mailbox-compose-form']); ?>
<input type="hidden" name="sendmail" value="outbox">
<div class="clearfix mtop20"></div>
<div class="row">
    <div class="col-md-12">
        <div class="form-group">
            <?php
            $to      = '';
            $subject = '';
            if ('inbox' == $action_type) {
                if ('reply' == $method) {
                    $subject = 'RE: '.$mail->subject;
                    $from_email = $mail->from_email;
                    // $split = explode(' <', $from_email);
                    // $name = $split[0];
                    // $from_email = rtrim($split[1], '>');
                    $to      = $from_email;
                } else if ('replyall' == $method) {
                    $subject = 'RE: '.$mail->subject;
                    $to      = $mail->from_email.';'.$mail->to.';'.$mail->cc;
                } else {
                    $subject = 'FW: '.$mail->subject;
                    $mailid = $_SERVER['REQUEST_URI'];
                    $mailid = preg_replace('/[^0-9.]+/', '', $mailid);
                    $data['attachments'] = $this->mailbox_model->get_mail_attachment($mailid, 'inbox');
                    if (!empty($data['attachments'])) {
                        $filename = $data['attachments']['0']['file_name'];
                        // Was a public, unauthenticated link straight into the uploads
                        // folder - anyone with the URL could fetch the file. Now points
                        // at the authenticated endpoint.
                        $attachment = admin_url('mailbox/attachment/'.(int) $data['attachments']['0']['id']);
                    }
                }
            } else {
                if ('reply' == $method) {
                    $subject = 'RE: '.$mail->subject;
                    $to      = $mail->to;
                } else if ('replyall' == $method) {
                    $subject = 'RE: '.$mail->subject;
                    $to      = $mail->to;
                } else {
                    $subject = 'FW: '.$mail->subject;
                    $mailid = $_SERVER['REQUEST_URI'];
                    $mailid = preg_replace('/[^0-9.]+/', '', $mailid);
                    $data['attachments'] = $this->mailbox_model->get_mail_attachment($mailid, 'outbox');
                    if (!empty($data['attachments'])) {
                        $filename = $data['attachments']['0']['file_name'];
                        // See note above - authenticated endpoint, not a public file URL.
                        $attachment = admin_url('mailbox/attachment/'.(int) $data['attachments']['0']['id']);
                    }
                }
            }
        ?>
        <?php echo form_hidden('reply_from_id'); ?>
        <div class="form-group email-autocomplete" app-field-wrapper="to">
            <label for="to" class="control-label">
                <?php echo _l('mailbox_to'); ?>
                <i class="fa fa-question-circle" data-toggle="tooltip" title="<?php echo _l('mailbox_multi_email_split'); ?>" style="margin-left: 5px;"></i>
            </label>
            <input type="text" id="to" name="to" class="form-control" value="<?php echo htmlspecialchars($to); ?>">
        </div>
        <?php echo render_input('cc', 'CC'); ?>
        <?php echo render_input('subject', 'mailbox_subject', $subject); ?>

        <div class="form-group select-placeholder">
            <label for="templateid" class="control-label"><?= _l('email_template'); ?></label>
            <select name="templateid" data-live-search="true" id="templateid" class="form-control selectpicker" data-none-selected-text="<?= _l('dropdown_non_selected_tex'); ?>">
                <option></option>
                <?php foreach ($email_templates as $email_template) { ?>
                    <option value="<?= $email_template['emailtemplateid']; ?>" <?= isset($mail) && $mail->templateid == $email_template['emailtemplateid'] ? 'selected' : ''; ?>>
                        <?= e($email_template['name']); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        
        <?php
            $CI = &get_instance();
            $CI->db->select()->from(db_prefix().'staff')->where(db_prefix().'staff.mail_password !=', '');
            $staffs = $CI->db->get()->result_array();
            foreach ($staffs as $staff) {
                $mail_signature = $staff['mail_signature'];
            } 
            $body = $mail->body;
            $attachmentlang = _l('mailbox_single_attachment');
        ?>
        <hr />
        <?php 
        if (!empty($attachment)) {
            if (!empty($mail_signature)) {
                echo render_textarea('body', '', '<br><br>---'.$body.'<br>'.$attachmentlang.': <a href="'.$attachment.'">'.$filename.'</a><br><br>'.$mail_signature, [], [], '', 'tinymce tinymce-reply');
            } else {
                echo render_textarea('body', '', '<br><br>---'.$body.'<br>'.$attachmentlang.': <a href="'.$attachment.'">'.$filename.'</a>', [], [], '', 'tinymce tinymce-reply');
            }
        }
        if (empty($attachment)) {
            if (!empty($mail_signature)) {
                echo render_textarea('body', '', '<br><br>---'.$body.'<br>'.$mail_signature, [], [], '', 'tinymce tinymce-reply');
            } else {
                echo render_textarea('body', '', '<br><br>---'.$body.'<br>', [], [], '', 'tinymce tinymce-reply');
            }
        }
        ?>  
        </div>
        <div class="attachments">
            <div class="attachment">
                <div class="mbot15">
                    <div class="form-group">
                        <label for="attachment" class="control-label"><?php echo _l('ticket_add_attachments'); ?></label>
                        <div class="input-group">
                            <input type="file" extension="<?php echo str_replace('.', '', get_option('ticket_attachments_file_extensions')); ?>" filesize="<?php echo file_upload_max_size(); ?>" class="form-control" name="attachments[0]" accept="<?php echo get_ticket_form_accepted_mimes(); ?>">
                            <span class="input-group-btn">
                                <button class="btn btn-success add_more_attachments p8-half" data-max="<?php echo get_option('maximum_allowed_ticket_attachments'); ?>" type="button"><i class="fa fa-plus"></i></button>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="btn-group mbpull-left">
            <a href="<?php echo admin_url().'mailbox'; ?>" class="btn btn-warning close-send-template-modal"><?php echo _l('cancel'); ?></a>
        </div>

        <div class="pull-right">
            <button type="submit" autocomplete="off" data-loading-text="<?php echo _l('wait_text'); ?>" class="btn btn-info">
                <i class="fa fa-paper-plane menu-icon"></i>
                <?php echo _l('mailbox_send'); ?>
            </button>
        </div>
    </div>
</div>

<?php echo form_close(); ?>
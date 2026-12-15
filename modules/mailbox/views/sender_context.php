<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sender context sidebar.
 *
 * Rendered by controllers/Mailbox.php::sender_context() and pulled in over
 * AJAX by the detail and preview views. Every value is escaped here - the
 * sender name and subject originate from inbound mail.
 */
?>
<div class="mailbox-sender-context panel_s">
    <div class="panel-body">

        <?php if (empty($context['rel_type'])) { ?>
            <p class="text-muted no-mbot">
                <i class="fa fa-user-o"></i>
                <?php echo _l('mailbox_context_unknown_sender'); ?>
            </p>
            <p class="text-muted">
                <small><?php echo html_escape($context['email']); ?></small>
            </p>
        <?php } else { ?>

            <div class="mbot15">
                <h4 class="no-mtop no-mbot">
                    <a href="<?php echo html_escape($context['profile_url']); ?>" target="_blank">
                        <?php echo html_escape($context['display_name'] ?: $context['email']); ?>
                    </a>
                </h4>

                <?php if ('customer' === $context['rel_type'] && $context['company']) { ?>
                    <small class="text-muted"><?php echo html_escape($context['company']); ?></small><br />
                <?php } ?>

                <?php if ('lead' === $context['rel_type']) { ?>
                    <span class="label label-info"><?php echo _l('mailbox_context_lead'); ?></span>
                    <?php if ($context['lead_status']) { ?>
                        <span class="label label-default"><?php echo html_escape($context['lead_status']); ?></span>
                    <?php } ?>
                <?php } else { ?>
                    <span class="label label-success"><?php echo _l('mailbox_context_customer'); ?></span>
                <?php } ?>

                <br /><small class="text-muted"><?php echo html_escape($context['email']); ?></small>
            </div>

            <?php if ('customer' === $context['rel_type']) { ?>
                <div class="row mbot15 text-center">
                    <div class="col-xs-4">
                        <h4 class="no-margin"><?php echo (int) $context['open_invoices']; ?></h4>
                        <small class="text-muted"><?php echo _l('mailbox_context_open_invoices'); ?></small>
                    </div>
                    <div class="col-xs-4">
                        <h4 class="no-margin <?php echo $context['overdue_amount'] > 0 ? 'text-danger' : ''; ?>">
                            <?php echo app_format_money($context['overdue_amount'], get_base_currency()); ?>
                        </h4>
                        <small class="text-muted"><?php echo _l('mailbox_context_overdue'); ?></small>
                    </div>
                    <div class="col-xs-4">
                        <h4 class="no-margin"><?php echo (int) $context['open_tickets']; ?></h4>
                        <small class="text-muted"><?php echo _l('mailbox_context_open_tickets'); ?></small>
                    </div>
                </div>
            <?php } ?>

            <?php
            // Tier 2.5 - create a Perfex document prefilled for this record.
            $has_documents = !empty($document_actions['estimate'])
                || !empty($document_actions['invoice'])
                || !empty($document_actions['proposal']);
            ?>
            <?php if ($has_documents) { ?>
                <div class="btn-group btn-group-justified mbot15">
                    <?php if (!empty($document_actions['estimate'])) { ?>
                        <a href="<?php echo html_escape($document_actions['estimate']); ?>" target="_blank" class="btn btn-default btn-xs">
                            <?php echo _l('mailbox_context_new_estimate'); ?>
                        </a>
                    <?php } ?>
                    <?php if (!empty($document_actions['invoice'])) { ?>
                        <a href="<?php echo html_escape($document_actions['invoice']); ?>" target="_blank" class="btn btn-default btn-xs">
                            <?php echo _l('mailbox_context_new_invoice'); ?>
                        </a>
                    <?php } ?>
                    <?php if (!empty($document_actions['proposal'])) { ?>
                        <a href="<?php echo html_escape($document_actions['proposal']); ?>" target="_blank" class="btn btn-default btn-xs">
                            <?php echo _l('mailbox_context_new_proposal'); ?>
                        </a>
                    <?php } ?>
                </div>
            <?php } ?>

        <?php } ?>

        <?php if (!empty($context['recent_threads'])) { ?>
            <hr class="mtop10 mbot10" />
            <p class="bold no-mbot"><?php echo _l('mailbox_context_recent'); ?></p>
            <ul class="list-unstyled">
                <?php foreach ($context['recent_threads'] as $thread) { ?>
                    <li class="mtop5">
                        <a href="<?php echo html_escape($thread['url']); ?>">
                            <?php echo html_escape($thread['subject'] ?: _l('mailbox_no_subject')); ?>
                        </a>
                        <br />
                        <small class="text-muted"><?php echo _dt($thread['occurred_at']); ?></small>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>

    </div>
</div>

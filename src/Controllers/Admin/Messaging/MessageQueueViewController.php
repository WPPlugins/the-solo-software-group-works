<?php
// src/Controllers/Admin/Messaging/MessageQueueViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\FormatUtils;

/**
 * Read-only view for a single queued message.
 *
 * Reached from the Logs hub Queue tab. Pre-resolves the
 * recipient (display label + client admin URL), the delivery
 * channel, body-rendering mode, a faithful send preview for
 * notifier rows, and the formatted timestamps so the blade
 * stays pure layout -- no @php blocks, no FQN refs. Handles
 * any status, so a row opened by direct URL after it has sent
 * or been cancelled still renders cleanly.
 *
 * Dates are passed pre-formatted with the send time because
 * the info-item date type renders date-only; empty strings
 * for Sent / Attempts let info-item suppress those rows.
 */
class MessageQueueViewController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return MessageQueue::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.queue-log-view';
    }

    protected function pageTitle(): string
    {
        return 'Queue Details';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-message-queue-view';
    }

    protected function backSlug(): string
    {
        return 'tssg-logs';
    }

    protected function modelLabel(): string
    {
        return 'Queued message';
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var MessageQueue $model */

        $recipient      = $model->recipient();
        $recipientUrl   = null;
        $recipientHasId = ($model->recipient_model ?? '') !== ''
            && (int) ($model->recipient_id ?? 0) > 0;

        if ($recipient instanceof AbstractClient && !empty($recipient->id)) {
            $type         = $recipient->type ?? 'residential';
            $recipientUrl = admin_url(
                'admin.php?page=tssg-client-' . $type . '&id=' . (int) $recipient->id
            );
        }

        $context      = $model->context();
        $channel      = (string) ($context['channel'] ?? '');
        $channelLabel = match ($channel) {
            'email' => 'Email',
            'mms'   => 'MMS',
            'sms'   => 'SMS',
            default => '',
        };

        $hasBody    = $model->isLiteral() && trim((string) ($model->rendered_body ?? '')) !== '';
        $isHtmlBody = $hasBody && $channel === 'email';

        $attempts     = (int) ($model->attempts ?? 0);
        $attemptsLabel = $attempts > 0
            ? $attempts . ' of ' . (int) ($model->max_attempts ?? 0)
            : '';

        $scheduledLabel = $model->scheduled_for
            ? FormatUtils::date($model->scheduled_for, 'M j, Y g:i A')
            : '';
        $sentLabel = $model->sent_at
            ? FormatUtils::date($model->sent_at, 'M j, Y g:i A')
            : '';
        $createdLabel = $model->created_at
            ? FormatUtils::date($model->created_at, 'M j, Y g:i A')
            : '';

        $preview = $model->isLiteral()
            ? []
            : NotificationService::previewQueued($model);

        return [
            'recipientLabel'   => $model->recipientLabel(),
            'recipientUrl'     => $recipientUrl,
            'recipientDeleted' => $recipientHasId && $recipient === null,
            'channelLabel'     => $channelLabel,
            'hasBody'          => $hasBody,
            'isHtmlBody'       => $isHtmlBody,
            'preview'          => $preview,
            'scheduledLabel'   => $scheduledLabel,
            'sentLabel'        => $sentLabel,
            'createdLabel'     => $createdLabel,
            'attemptsLabel'    => $attemptsLabel,
        ];
    }
}

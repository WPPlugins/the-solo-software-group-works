<?php
// src/Controllers/Admin/Messaging/MessageLogViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Utils\FormatUtils;

/**
 * Read-only view for a single sent message log entry.
 *
 * Pre-resolves sent_at and created_at into formatted strings
 * so the log-view blade carries no date/strtotime calls.
 */
class MessageLogViewController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return MessageLog::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.log-view';
    }

    protected function pageTitle(): string
    {
        return 'Sent Details';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-sent-log-view';
    }

    protected function backSlug(): string
    {
        return 'tssg-sent-log';
    }

    protected function modelLabel(): string
    {
        return 'Log entry';
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var MessageLog $model */
        return [
            'sentAtFormatted'   => $model->sent_at
                ? FormatUtils::date($model->sent_at, 'M j, Y g:i A')
                : '',
            'loggedAtFormatted' => $model->created_at
                ? FormatUtils::date($model->created_at, 'M j, Y g:i A')
                : '',
        ];
    }
}

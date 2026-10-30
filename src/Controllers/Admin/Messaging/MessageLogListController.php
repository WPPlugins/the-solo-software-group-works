<?php
// src/Controllers/Admin/Messaging/MessageLogListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Model\MessageLog;

/**
 * Sent log list controller.
 *
 * Full list for outbound MessageLog entries. No drafts or
 * trash. Accessed via the Sent tab on the notifiers list.
 */
class MessageLogListController extends AbstractListController
{
    protected bool $hasDrafts = false;
    protected bool $hasTrash  = false;

    protected function modelClass(): string
    {
        return MessageLog::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.sent-list';
    }

    protected function pageTitle(): string
    {
        return 'Sent Log';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-sent-log';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search' => 'search',
            'type'   => 'type',
            'status' => 'status',
        ];
    }

    protected function getColumns(): array
    {
        return [
            ['key' => 'subject_rendered', 'label' => 'Subject'],
            ['key' => 'type',             'label' => 'Type'],
            ['key' => 'recipient_email',  'label' => 'Recipient'],
            ['key' => 'status',           'label' => 'Status'],
            ['key' => 'created_at',       'label' => 'Sent'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-sent-log-view';
    }

    protected function getAddNewOptions(): array
    {
        return [];
    }
}

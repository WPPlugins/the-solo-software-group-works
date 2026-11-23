<?php
// src/Controllers/Admin/Messaging/MessageListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Model\EmailMessage;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Notifiers list controller.
 *
 * Injects system template IDs via afterDataLoaded so the
 * blade can protect stock rows from deletion.
 */
class MessageListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return EmailMessage::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.message-list';
    }

    protected function pageTitle(): string
    {
        return 'Notifiers';
    }

    protected function menuTitle(): string
    {
        return 'All Notifiers';
    }

    protected function menuSlug(): string
    {
        return 'tssg-messaging-list';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search'    => 'search',
            'type'      => 'type',
            'category'  => 'category',
            'is_system' => 'is_system',
        ];
    }

    protected function getColumns(): array
    {
        // On a phone the card reads the title with whether it is on
        // beside it, then the type and the category (LISTS.md, Cards
        // on a phone).
        return [
            ['key' => 'title',          'label' => 'Title'],
            ['key' => 'type',           'label' => 'Type'],
            ['key' => 'category',       'label' => 'Category'],
            [
                'key'      => 'trigger_active',
                'label'    => 'Status',
                'callback' => 'triggerStatusLabel',
                'card'     => 'aside',
            ],
            ['key' => 'updated_at', 'label' => 'Updated'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-message';
    }

    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Email Notifier', 'slug' => 'tssg-message-email'],
            ['label' => 'MMS Notifier',   'slug' => 'tssg-message-mms', 'feature' => Access::FEATURE_SMS],
        ];
    }

    protected function getViewCounts(): array
    {
        $counts = parent::getViewCounts();
        $counts['sent'] = MessageLog::totalCount();
        return $counts;
    }

    /**
     * Notifiers have no activity log of their own; what they have
     * is the sent log, which is where a send ends up.
     */
    protected function getLogPills(array $viewCounts): array
    {
        return [[
            'label' => 'Sent Logs',
            'slug'  => 'tssg-sent-log',
            'count' => $viewCounts['sent'] ?? 0,
        ]];
    }

    /**
     * Pass system template IDs so the blade can protect
     * stock notifier rows from deletion.
     */
    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        // Opening this list is the review the dashboard checklist
        // asks for once (SetupChecklist); the flag is written on the
        // first visit and only read by the row after that.
        if (!Settings::bool(SettingKeys::NOTIFIERS_REVIEWED)) {
            Settings::set(SettingKeys::NOTIFIERS_REVIEWED, '1');
        }

        $repo = EmailMessage::repo();
        $systemIds = [];

        if ($repo) {
            $systemIds = array_map(
                fn($m) => $m->id,
                $repo->findSystemTemplates()
            );
        }

        return ['systemIds' => $systemIds];
    }
}

<?php
// src/Controllers/Admin/LogsController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Mail\HostCaps;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Model\AIUsageLogEntry;
use TSSG\Works\Model\ConsentRecord;
use TSSG\Works\Model\InboundSmsLog;
use TSSG\Works\Model\MailActivityLog;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Controllers\Admin\AI\AIUsageLogViewController;
use TSSG\Works\Controllers\Admin\Messaging\InboundSmsLogViewController;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Logs hub with tabbed navigation.
 *
 * Core's seven tabs: Messages (outbound), Activity (omni-log),
 * Inbound texts (SMS), Consent (the ledger), Queue (upcoming sends),
 * AI (assistant turns) and Mail (Mail's own activity); each installed
 * app's logTabs() follow them. Each tab switches to a different model
 * with its own columns, filters, and row template.
 *
 * The Consent tab is the evidence trail. Unlike every other tab
 * it is never aged out by a retention task, because a consent
 * record has to outlive the client row and the four-year TCPA
 * window. Newest first, since a complaint is always about the
 * most recent state.
 *
 * None of the log models support drafts or trash view
 * modes, so both are suppressed across all tabs.
 *
 * The Queue tab lists pending rows only (the messages still
 * waiting to send), scoped in MessageQueueRepository::
 * scopeForViewMode, and defaults to soonest-send-first via the
 * tab's defaultSort key, which AbstractListController::
 * defaultSort() honors. It is the one tab with a bulk action
 * (Cancel Send) and no filter panel; search covers content and
 * source. No status column -- everything listed is pending.
 * While the hourly limit holds emails back the tab says so in
 * one line over its list (MAIL.md, Pacing).
 *
 * The AI tab is read-only and shows one row per assistant turn,
 * success or provider error; a row click opens the detail view
 * with the raw provider payload.
 *
 * Inbound and AI go with their licenses: a tab for a channel the
 * plan does not include would only ever be empty.
 *
 * The Mail tab is MailActivityLog, the scoped log of what was done to
 * a mailbox, as Books' Ledger tab is its own scoped log (MAIL.md,
 * Part 16). Its entries are in the Activity tab too, since that tab is
 * every entry: the Mail tab is the narrowed view, not a second record.
 * It is the paid edition's, which carries the team's mailboxes, so it
 * goes where the build does not carry Mail's paid feature. Inbound is
 * called Inbound texts, so nobody looks for email there: email that
 * arrives is read in Mail, not in a log.
 */
class LogsController extends AbstractListController
{
    protected bool $hasDrafts = false;
    protected bool $hasTrash  = false;

    /** The logs hub is admin tier regardless of the active tab. */
    protected function capability(): string
    {
        return Access::CAP_ADMIN;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.logs.logs-hub';
    }

    protected function pageTitle(): string
    {
        return 'Logs';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-logs';
    }

    protected function getAddNewOptions(): array
    {
        return [];
    }

    /**
     * The Queue tab's line while the hour holds emails back, and how to
     * send more an hour (MAIL.md, Pacing); '' on every other tab and
     * whenever nothing is held.
     */
    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        return ['queueHold' => $this->activeTabKey() === 'queue' ? self::holdLine(Mailboxes::heldThisHour()) : ''];
    }

    /** @param array{emails: int, why: string} $held */
    private static function holdLine(array $held): string
    {
        $emails = (int) $held['emails'];

        if ($emails < 1) {
            return '';
        }

        $waiting = $emails === 1
            ? '1 email is waiting and goes out'
            : number_format_i18n($emails) . ' emails are waiting and go out';

        $line = match ($held['why']) {
            'waiting' => 'Your host turned email away for sending too many this hour. ' . $waiting . ' once the hour has passed.',
            'lists'   => 'A send to a list leaves a fifth of each hour to every other email. ' . $waiting . ' as the hour allows.',
            default   => 'The hourly limit is reached. ' . $waiting . ' as the hour allows.',
        };

        return trim($line . ' ' . HostCaps::hint(Mailboxes::automatic(), true));
    }

    protected function tabs(): array
    {
        $tabs = $this->allTabs();

        if (!Access::available(Access::FEATURE_SMS) || !class_exists(InboundSmsLogViewController::class)) {
            unset($tabs['inbound']);
        }
        if (!Access::available(Access::FEATURE_AI) || !class_exists(AIUsageLogViewController::class)) {
            unset($tabs['ai']);
        }
        if (!Access::carries(Access::FEATURE_MAIL)) {
            unset($tabs['mail']);
        }

        return $tabs;
    }

    private function allTabs(): array
    {
        return Apps::merged('logTabs', [
            'messages' => [
                'label'             => 'Messages',
                'modelClass'        => MessageLog::class,
                'editSlugPrefix'    => 'tssg-sent-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No sent messages yet.',
                'searchPlaceholder' => 'Search messages...',
                'rowTemplate'       => 'admin.modules.messaging.sent-log-rows',
                'filters' => [
                    'search' => 'search',
                    'type'   => 'type',
                    'status' => 'status',
                ],
                'columns' => [
                    ['key' => 'subject_rendered', 'label' => 'Subject'],
                    ['key' => 'type',             'label' => 'Type'],
                    ['key' => 'recipient_email',  'label' => 'Recipient'],
                    ['key' => 'status',           'label' => 'Status'],
                    ['key' => 'created_at',       'label' => 'Sent'],
                ],
            ],

            'activity' => [
                'label'             => 'Activity Log',
                'modelClass'        => ActivityLog::class,
                'editSlugPrefix'    => 'tssg-activity-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No activity yet.',
                'searchPlaceholder' => 'Search activity...',
                'rowTemplate'       => 'admin.partials.activity-log-rows',
                'filters' => [
                    'search' => 'search',
                    'action' => 'log_action',
                ],
                'columns' => [
                    ['key' => 'description', 'label' => 'Event'],
                    [
                        'key'          => 'action',
                        'label'        => 'Action',
                        'render'       => 'badge',
                        'badge_prefix' => 'action',
                    ],
                    ['key' => 'actor_type',  'label' => 'Actor'],
                    ['key' => 'created_at',  'label' => 'Date', 'format' => 'datetime'],
                ],
            ],

            'inbound' => [
                'label'             => 'Inbound texts',
                'modelClass'        => InboundSmsLog::class,
                'editSlugPrefix'    => 'tssg-inbound-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No texts received yet.',
                'searchPlaceholder' => 'Search texts...',
                'rowTemplate'       => 'admin.modules.messaging.inbound-log-rows',
                'filters' => [
                    'search'       => 'search',
                    'keyword'      => 'keyword',
                    'action_taken' => 'log_action',
                ],
                'columns' => [
                    ['key' => 'received_at',        'label' => 'Received'],
                    ['key' => 'from_phone',         'label' => 'From'],
                    ['key' => 'keyword',            'label' => 'Keyword'],
                    ['key' => 'action_taken',       'label' => 'Action'],
                    ['key' => 'body',               'label' => 'Body'],
                    ['key' => 'matched_client_ids', 'label' => 'Matched'],
                ],
            ],

            'consent' => [
                'label'             => 'Consent',
                'modelClass'        => ConsentRecord::class,
                'editSlugPrefix'    => 'tssg-consent-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No consent events recorded yet.',
                'searchPlaceholder' => 'Search consent...',
                'rowTemplate'       => 'admin.modules.messaging.consent-log-rows',
                'defaultSort'       => ['field' => 'occurred_at', 'dir' => 'DESC'],
                'filters' => [
                    'search'       => 'search',
                    'consent_type' => 'consent_type',
                    'event'        => 'event',
                ],
                'columns' => [
                    ['key' => 'occurred_at',  'label' => 'When'],
                    ['key' => 'subject_name', 'label' => 'Subject'],
                    ['key' => 'consent_type', 'label' => 'Consent'],
                    ['key' => 'event',        'label' => 'Event'],
                    ['key' => 'method',       'label' => 'How'],
                ],
            ],

            'queue' => [
                'label'             => 'Queue',
                'modelClass'        => MessageQueue::class,
                'editSlugPrefix'    => 'tssg-message-queue-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No messages in the queue.',
                'searchPlaceholder' => 'Search queue...',
                'rowTemplate'       => 'admin.modules.messaging.queue-log-rows',
                'defaultSort'       => ['field' => 'scheduled_for', 'dir' => 'ASC'],
                'filters' => [
                    'search' => 'search',
                ],
                'columns' => [
                    ['key' => 'scheduled_for', 'label' => 'Scheduled'],
                    ['key' => 'send_rule',     'label' => 'Send Rule', 'sortable' => false],
                    ['key' => 'recipient_id',  'label' => 'Recipient'],
                    ['key' => 'subject_model', 'label' => 'Source'],
                    ['key' => 'channel',       'label' => 'Channel', 'sortable' => false],
                ],
            ],

            'ai' => [
                'label'             => 'AI',
                'modelClass'        => AIUsageLogEntry::class,
                'editSlugPrefix'    => 'tssg-ai-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'No AI activity yet.',
                'searchPlaceholder' => 'Search AI log...',
                'rowTemplate'       => 'admin.modules.ai.ai-log-rows',
                'filters' => [
                    'search' => 'search',
                    'status' => 'status',
                ],
                'columns' => [
                    ['key' => 'created_at',   'label' => 'Date'],
                    ['key' => 'channel',      'label' => 'Channel'],
                    ['key' => 'tool_name',    'label' => 'Tool', 'sortable' => false],
                    ['key' => 'status',       'label' => 'Status'],
                    ['key' => 'input_tokens', 'label' => 'Tokens'],
                    ['key' => 'error_code',   'label' => 'Error', 'sortable' => false],
                ],
            ],

            'mail' => [
                'label'             => 'Mail',
                'modelClass'        => MailActivityLog::class,
                'editSlugPrefix'    => 'tssg-activity-log-view',
                'showDrafts'        => false,
                'showTrash'         => false,
                'emptyMessage'      => 'Nothing has been done to a mailbox yet.',
                'searchPlaceholder' => 'Search mail activity...',
                'rowTemplate'       => 'admin.partials.activity-log-rows',
                'filters' => [
                    'search' => 'search',
                    'action' => 'log_action',
                ],
                'filterLabels'      => ['action' => 'Action'],
                'columns' => [
                    ['key' => 'description', 'label' => 'Event'],
                    [
                        'key'          => 'action',
                        'label'        => 'Action',
                        'render'       => 'badge',
                        'badge_prefix' => 'action',
                    ],
                    ['key' => 'actor_type',  'label' => 'Actor'],
                    ['key' => 'created_at',  'label' => 'Date', 'format' => 'datetime'],
                ],
            ],
        ]);
    }
}

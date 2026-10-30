<?php
// src/Bootstrap/Enqueue/ListAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

/**
 * List page assets, core's: the shared list framework (list.css
 * and the paginated search every list runs on), then the extras
 * of core's own lists (the sent log, the notifiers, the logs hub,
 * omni results). The owning app adds its modules' badge
 * stylesheets and scripts after this through enqueue().
 */
final class ListAssets
{
    public static function load(string $page): void
    {
        // Shared list framework
        AssetConfig::style(
            'tssg-lists', 'list.css', ['tssg-components']
        );
        AssetConfig::script(
            'tssg-paginated-search', 'paginated-search.js',
            ['jquery', 'tssg-ajax-core', 'tssg-list-ops-core', 'tssg-dom-core', 'tssg-undo-core']
        );

        self::loadSentLogAssets($page);
        self::loadMessagingListAssets($page);
        self::loadLogsHubAssets($page);
        self::loadOmniListAssets($page);
    }

    /**
     * Sent log + logs hub: messaging CSS + bulk resend.
     */
    private static function loadSentLogAssets(
        string $page
    ): void {
        if (!in_array($page, [
            'tssg-sent-log', 'tssg-logs',
        ], true)) {
            return;
        }

        AssetConfig::style(
            'tssg-messaging', 'messaging.css',
            ['tssg-components']
        );

        AssetConfig::script(
            'tssg-sent-log-list', 'sent-log-list.js',
            ['jquery', 'tssg-paginated-search']
        );
    }

    /**
     * Notifiers list: messaging CSS + system row guards.
     */
    private static function loadMessagingListAssets(
        string $page
    ): void {
        if ($page !== 'tssg-messaging-list') {
            return;
        }

        AssetConfig::style(
            'tssg-messaging', 'messaging.css',
            ['tssg-components']
        );

        AssetConfig::script(
            'tssg-messaging-list', 'messaging-list.js',
            ['jquery', 'tssg-paginated-search']
        );

        AssetConfig::localize(
            'tssg-messaging-list', 'tssgMessagingList', [
                'ajaxurl' => admin_url('admin-ajax.php'),
            ]
        );
    }

    /**
     * Logs hub: the queue tab's bulk cancel. The tab bar is the
     * shared pill nav and needs no stylesheet of its own; the
     * badge stylesheets for the rows are each app's to add.
     */
    private static function loadLogsHubAssets(
        string $page
    ): void {
        if ($page !== 'tssg-logs') {
            return;
        }

        AssetConfig::script(
            'tssg-queue-list', 'queue-list.js',
            ['jquery', 'tssg-paginated-search']
        );
    }

    /**
     * Omni results: live search and pagination JS.
     */
    private static function loadOmniListAssets(
        string $page
    ): void {
        if ($page !== 'tssg-omni') {
            return;
        }

        AssetConfig::script(
            'tssg-omni-list', 'omni-list.js',
            ['jquery', 'tssg-ajax-core']
        );
    }
}

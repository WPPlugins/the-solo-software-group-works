<?php
// src/Bootstrap/Enqueue/EditAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\PersonEditController;

/**
 * Edit page assets, core's: the edit stack every edit page runs
 * on (validation, input format, save core, model autosave, the
 * creatable and searchable selects, the meeting modal), the
 * messaging editor on the notifier pages, and the common footer
 * (edit.css, the trash banner, the activity refresh, the mobile
 * Actions jump). The owning app loads its module's stylesheets
 * and scripts between the stack and the footer through
 * enqueue(), so a module sheet still cascades over edit.css.
 */
final class EditAssets
{
    private const MESSAGING_PAGES = [
        'tssg-message-email',
        'tssg-message-mms',
    ];

    public static function load(string $page): void
    {
        // Core stack: validation, input-format, save-core
        SharedAssets::coreEditStack();

        // Model field autosave
        AssetConfig::script(
            'tssg-model-save', 'model-save.js',
            ['tssg-save-core']
        );

        // Creatable select ("Add New" option)
        AssetConfig::script(
            'tssg-creatable-select', 'creatable-select.js',
            ['jquery', 'tssg-model-save']
        );

        // Shared components used by most edit pages
        SharedAssets::searchableSelect();
        SharedAssets::meetingAssets();

        // Messaging editor (only on message pages)
        if (in_array($page, self::MESSAGING_PAGES, true)) {
            SharedAssets::messagingAssets();
        }

        // A mailbox's page (MAIL.md, Part 10), where this edition carries it.
        if ($page === 'tssg-mailbox-edit') {
            SettingsAssets::mailboxes();
        }

        // The address book's person page: the Kind toggle, the draft
        // banner and the stored address shown back, where this
        // edition carries it.
        if ($page === 'tssg-person-edit' && class_exists(PersonEditController::class)) {
            SharedAssets::segmentedToggle();
            AssetConfig::script(
                'tssg-person', 'person.js',
                ['jquery', 'tssg-model-save', 'tssg-segmented-toggle']
            );
        }
    }

    /** Common edit page footer, after the owning app's module assets. */
    public static function footer(): void
    {
        AssetConfig::style(
            'tssg-edit', 'edit.css', ['tssg-components']
        );
        AssetConfig::script(
            'tssg-edit-trash-banner', 'edit-trash-banner.js',
            ['jquery', 'tssg-ajax-core', 'tssg-list-ops-core']
        );
        // The activity timeline's refresh, and the redraw of every app
        // panel marked data-panel-refresh (REFRESH.md, App panel pattern).
        AssetConfig::script(
            'tssg-activity-refresh', 'activity-refresh.js',
            ['jquery', 'tssg-ajax-core', 'tssg-list-ops-core']
        );

        // The Conversation panel (x-tssg.correspondence), which any
        // app's record page and the address book's person page may
        // draw: its rows, Show more, Send Email and its redraw.
        AssetConfig::style(
            'tssg-correspondence', 'correspondence.css', ['tssg-components']
        );
        AssetConfig::script(
            'tssg-correspondence', 'correspondence.js',
            ['jquery', 'tssg-ajax-core']
        );

        // A client's Export mail on that panel (MAIL.md, Part 15),
        // where this edition carries it.
        SettingsAssets::mailExport();

        // Mobile jump to the Actions panel. Self-removing when the
        // page renders no actions panel, so it is safe on every
        // edit page regardless of module.
        AssetConfig::script(
            'tssg-actions-pill', 'actions-pill.js',
            ['jquery']
        );
    }
}

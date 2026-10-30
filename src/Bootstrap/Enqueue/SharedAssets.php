<?php
// src/Bootstrap/Enqueue/SharedAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Handlers\NotifierPromotionalAckHandler;
use TSSG\Works\Data\Countries;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Data\PhoneFormats;
use TSSG\Works\Data\PostalFormats;
use TSSG\Works\Handlers\FileUploadHandler;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ImageProcessor;

/**
 * Reusable asset loaders for shared components.
 *
 * These methods are called by EditAssets, SettingsAssets,
 * and the coordinator to load cross-cutting components
 * without duplication.
 */
final class SharedAssets
{
    /**
     * Stylesheet for the email documents the admin previews inside a
     * sandboxed frame: the stored bodies HtmlPreview shows and the
     * draft body on the editor's Preview tab. It mirrors the inline
     * styles EmailService writes into outgoing mail. A frame document
     * is its own page, so the handle is registered, never enqueued:
     * HtmlPreview prints its <link> through wp_print_styles(), and
     * email-preview.js receives the URL and links it the same way.
     */
    public const EMAIL_DOCUMENT_STYLE = 'tssg-email-document';

    private const EMAIL_DOCUMENT_FILE = 'email-document.css';

    /**
     * Register the frame stylesheet and return its versioned URL.
     */
    public static function registerEmailDocumentStyle(): string
    {
        AssetConfig::registerStyle(self::EMAIL_DOCUMENT_STYLE, self::EMAIL_DOCUMENT_FILE, [], 'shared');

        return AssetConfig::styleUrl(self::EMAIL_DOCUMENT_FILE, 'shared');
    }

    /**
     * Load shared components based on page context.
     * Called for every TSSG admin page before
     * type-specific loaders.
     */
    public static function loadConditional(
        string $page,
        bool $isList
    ): void {
        // Tabs for tabbed pages
        if (str_contains($page, 'settings')
            || str_contains($page, 'setup')
            || str_contains($page, 'template')
            || str_contains($page, 'messaging')) {
            self::tabs();
        }

        // File components for all non-list pages
        if (!$isList) {
            self::fileUpload();
            self::fileModal();
            self::textarea();
        }
    }

    /**
     * Core edit stack shared by edit pages and settings.
     * Validation engine, input formatter, save-core, plus
     * the shared interaction cores used by most edit pages.
     */
    public static function coreEditStack(): void
    {
        AssetConfig::style(
            'tssg-validation', 'validation.css',
            ['tssg-components']
        );
        AssetConfig::script('tssg-validation', 'validation.js');

        self::inputFormat();

        AssetConfig::script(
            'tssg-save-core', 'save-core.js',
            ['jquery', 'tssg-validation', 'tssg-input-format']
        );

        // Shared collapsible-section capability for the
        // Section component. JS no-ops on sections that
        // are not marked collapsible, so this is safe to
        // load globally.
        AssetConfig::style(
            'tssg-section-collapse', 'section-collapse.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-section-collapse', 'section-collapse.js',
            ['jquery']
        );

        // Interaction cores. Loaded across most edit pages
        // because they are referenced by enough consumers to
        // make per-page registration noisy. Each has a $modal
        // / wrap selector guard so they noop if their target
        // markup is absent.
        AssetConfig::script(
            'tssg-form-modal', 'form-modal.js',
            ['jquery', 'tssg-admin-header', 'tssg-modal-swipe']
        );
        AssetConfig::script(
            'tssg-totals-core', 'totals-core.js',
            ['jquery', 'tssg-input-format', 'tssg-save-core']
        );
        AssetConfig::script(
            'tssg-notifier-dropdown', 'notifier-dropdown.js',
            ['jquery', 'tssg-ajax-core', 'tssg-admin-header']
        );
        AssetConfig::script(
            'tssg-date-preset', 'date-preset.js',
            ['jquery']
        );
        AssetConfig::script(
            'tssg-contact-picker', 'contact-picker.js',
            ['jquery', 'tssg-ajax-core', 'tssg-save-core'], root: 'crm'
        );
    }

    // Shared component loaders

    public static function tabs(): void
    {
        AssetConfig::style(
            'tssg-shared-tabs', 'tabs.css',
            ['tssg-components'], 'shared'
        );
        AssetConfig::script(
            'tssg-shared-tabs', 'tabs.js',
            ['jquery'], 'shared'
        );
    }

    public static function fileUpload(): void
    {
        AssetConfig::style(
            'tssg-file-upload', 'file-upload.css',
            ['tssg-components'], 'shared'
        );
        AssetConfig::script(
            'tssg-file-upload', 'file-upload.js',
            ['jquery', 'tssg-ajax-core', 'tssg-file-core', 'tssg-undo-core']
        );
        AssetConfig::localize('tssg-file-upload', 'TSSGFileUpload', [
            'maxBytes' => FileUploadHandler::maxBytes(),
            'maxEdge'  => ImageProcessor::MAX_EDGE,
            'quality'  => ImageProcessor::QUALITY,
        ]);
    }

    public static function fileModal(): void
    {
        AssetConfig::style(
            'tssg-file-modal', 'file-modal.css',
            [], 'shared'
        );
        AssetConfig::script(
            'tssg-file-modal', 'file-modal.js',
            [
                'jquery',
                'tssg-file-upload',
                'tssg-file-core',
                'tssg-modal-swipe',
                'tssg-dom-core',
            ]
        );
    }

    public static function textarea(): void
    {
        AssetConfig::script('tssg-textarea', 'textarea.js');
        AssetConfig::script('tssg-input-clear', 'input-clear.js');
    }

    public static function inputFormat(): void
    {
        AssetConfig::script('tssg-input-format', 'input-format.js');

        AssetConfig::localize('tssg-input-format', 'TSSGLocale', [
            'defaultCountry'        => Settings::string(SettingKeys::DEFAULT_COUNTRY, 'US'),
            'currencyCode'          => Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD'),
            'currencySymbol'        => FormatUtils::currencySymbol(),
            'currencySymbols'       => FormatUtils::currencySymbols(),
            'zeroDecimalCurrencies' => FormatUtils::zeroDecimalCurrencies(),
            'numberSeparators'      => FormatUtils::separators(),
            'currencyPosition'      => FormatUtils::currencyPosition(),
            'phoneFormats'          => PhoneFormats::all(),
            'postalFormats'         => PostalFormats::all(),
            'ajaxurl'               => admin_url('admin-ajax.php'),
            'nonce'                 => wp_create_nonce('tssg_zip_lookup'),
        ]);
    }

    public static function searchableSelect(): void
    {
        AssetConfig::script(
            'tssg-searchable-select', 'searchable-select.js'
        );
    }
    
    public static function segmentedToggle(): void
    {
        AssetConfig::style(
            'tssg-segmented-toggle', 'segmented-toggle.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-segmented-toggle', 'segmented-toggle.js',
            ['jquery']
        );
    }

    public static function amountField(): void
    {
        AssetConfig::script(
            'tssg-amount-field', 'amount-field.js',
            ['jquery']
        );
    }

    /**
     * Address component assets.
     *
     * @param bool $saveModule Include save/add-address
     *                         scripts (false for settings)
     */
    public static function addressAssets(
        bool $saveModule = true
    ): void {
        AssetConfig::style(
            'tssg-address', 'address.css',
            ['tssg-components', 'tssg-validation'], root: 'crm'
        );

        self::searchableSelect();

        AssetConfig::script(
            'tssg-address-validation',
            'address-validation.js',
            ['tssg-validation', 'tssg-searchable-select', 'tssg-dom-core'], root: 'crm'
        );

        if (!$saveModule) {
            return;
        }

        AssetConfig::script(
            'tssg-address-save', 'address-save.js',
            ['tssg-save-core', 'tssg-address-validation'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-add-address', 'add-address.js',
            [
                'tssg-address-validation',
                'tssg-address-save',
                'tssg-ajax-core',
                'tssg-dom-core',
            ], root: 'crm'
        );
        AssetConfig::localize(
            'tssg-add-address', 'tssgCountries',
            Countries::all()
        );
    }

    public static function contactAssets(): void
    {
        AssetConfig::style(
            'tssg-contacts', 'contacts.css',
            ['tssg-components'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-contact-save', 'contact-save.js',
            ['tssg-save-core'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-contact-block', 'contact-block.js',
            ['jquery', 'tssg-ajax-core'], root: 'crm'
        );
    }

    public static function meetingAssets(): void
    {
        AssetConfig::style(
            'tssg-meeting', 'meeting.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-meeting', 'meeting.js',
            ['jquery', 'tssg-ajax-core', 'tssg-form-modal',
             'tssg-admin-header', 'tssg-save-core'], root: 'crm'
        );
    }

    public static function messagingAssets(): void
    {
        AssetConfig::style(
            'tssg-messaging', 'messaging.css',
            ['tssg-components']
        );

        AssetConfig::script(
            'tssg-merge-tag-insert', 'merge-tag-insert.js'
        );
        AssetConfig::localize('tssg-merge-tag-insert', 'tssgTagData', [
            'contextMap' => MergeTags::contextMap(),
            'allTags'    => MergeTags::allTagNames(),
        ]);

        AssetConfig::script('tssg-char-counter', 'char-counter.js');
        AssetConfig::script(
            'tssg-test-send', 'test-send.js',
            ['jquery', 'tssg-ajax-core']
        );
        AssetConfig::script(
            'tssg-reset-to-default', 'reset-to-default.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core']
        );
        AssetConfig::script(
            'tssg-email-preview', 'email-preview.js',
            ['jquery']
        );
        AssetConfig::localize('tssg-email-preview', 'tssgEmailPreview', [
            'cssUrl' => self::registerEmailDocumentStyle(),
        ]);

        // Raised from the MMS body field, so it loads with the rest
        // of the messaging bundle rather than on its own hook. The
        // hook element is absent once the notifier is stamped, and
        // the script stands down when it finds nothing.
        if (class_exists(NotifierPromotionalAckHandler::class)) {
            AssetConfig::script(
                'tssg-notifier-promo-ack', 'notifier-promo-ack.js',
                ['jquery', 'tssg-ajax-core']
            );
        }
    }
}

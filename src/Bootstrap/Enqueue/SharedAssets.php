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
use TSSG\Works\Handlers\MoveLayoutHandler;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ImageProcessor;
use TSSG\Works\Utils\NotifierHtml;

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
     * sandboxed frame: the stored bodies HtmlPreview shows and a
     * stretch of a body the email editor does not draw. It mirrors
     * the inline styles EmailService writes into outgoing mail. A
     * frame document is its own page, so the handle is registered,
     * never enqueued: HtmlPreview prints its <link> through
     * wp_print_styles(), and email-editor.js receives the URL and
     * links it the same way.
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
            ['jquery', 'tssg-validation', 'tssg-input-format', 'tssg-dom-core']
        );

        self::sectionCollapse();

        // Interaction cores. Loaded across most edit pages
        // because they are referenced by enough consumers to
        // make per-page registration noisy. Each has a $modal
        // / wrap selector guard so they noop if their target
        // markup is absent.
        AssetConfig::script(
            'tssg-form-modal', 'form-modal.js',
            ['jquery', 'tssg-admin-header', 'tssg-modal-swipe']
        );
        // The per-line tax pass in integer cents, which the live
        // totals share with the public proposal's live total.
        AssetConfig::script('tssg-line-tax', 'line-tax.js', [], 'shared');
        AssetConfig::script(
            'tssg-totals-core', 'totals-core.js',
            ['jquery', 'tssg-input-format', 'tssg-save-core', 'tssg-line-tax']
        );
        AssetConfig::script(
            'tssg-notifier-dropdown', 'notifier-dropdown.js',
            ['jquery', 'tssg-ajax-core', 'tssg-admin-header']
        );
        AssetConfig::script(
            'tssg-date-preset', 'date-preset.js',
            ['jquery', 'tssg-dom-core']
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
            'tssg-searchable-select', 'searchable-select.js',
            ['jquery', 'tssg-ajax-core']
        );
    }
    
    /**
     * The collapse of a Section drawn with collapsible. The script
     * does nothing on a section that is not marked, so a page may
     * load it whether or not it folds anything.
     */
    public static function sectionCollapse(): void
    {
        AssetConfig::style(
            'tssg-section-collapse', 'section-collapse.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-section-collapse', 'section-collapse.js',
            ['jquery']
        );
    }

    /**
     * A secret's field (x-tssg.secret-input): the saved line with its
     * Replace, Remove and Cancel, and TSSGSecret for a page that posts
     * its own key. The settings pages and the install wizard load it with the
     * settings stack; a page that draws a secret outside them (a bank
     * connection's key) calls it.
     */
    public static function secretInput(): void
    {
        AssetConfig::style(
            'tssg-secret-input', 'secret-input.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-secret-input', 'secret-input.js',
            ['jquery', 'tssg-ajax-core']
        );
    }

    /**
     * A field that holds several people as chips (x-tssg.recipients):
     * its styles and TSSGRecipients, on the combobox it is built on.
     * A page that draws the field calls it.
     */
    public static function recipients(): void
    {
        self::searchableSelect();

        AssetConfig::style(
            'tssg-recipients', 'recipients.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-recipients', 'recipients.js',
            ['jquery', 'tssg-searchable-select']
        );
    }

    /**
     * The email modal (x-tssg.mail-compose; MAIL.md, Part 10) and what
     * its body starts once it is fetched: the recipients field, the
     * email editor, the file upload and the autosave they save
     * through. GlobalAssets calls it on every page for a person who
     * may send, so each part is loaded here without the rest of its
     * page's stack. The editor's palette and stylesheet are the ones
     * the notifier's page has.
     */
    public static function mailCompose(): void
    {
        self::recipients();
        self::inputFormat();
        self::fileUpload();

        AssetConfig::style('tssg-validation', 'validation.css', ['tssg-components']);
        AssetConfig::script('tssg-validation', 'validation.js');
        AssetConfig::script(
            'tssg-save-core', 'save-core.js',
            ['jquery', 'tssg-validation', 'tssg-input-format', 'tssg-dom-core']
        );

        AssetConfig::style('tssg-messaging', 'messaging.css', ['tssg-components']);
        AssetConfig::style('tssg-email-editor', 'email-editor.css', ['tssg-messaging']);
        AssetConfig::script(
            'tssg-email-editor', 'email-editor.js',
            ['jquery', 'tssg-ajax-core', 'tssg-save-core']
        );
        AssetConfig::localize('tssg-email-editor', 'tssgEmailEditor', [
            'palette' => EmailBody::palette(),
            'colors'  => NotifierHtml::variantColors(),
            'cssUrl'  => self::registerEmailDocumentStyle(),
        ]);

        AssetConfig::style(
            'tssg-mail-compose', 'mail-compose.css',
            ['tssg-sheet', 'tssg-recipients', 'tssg-email-editor', 'tssg-file-upload']
        );
        AssetConfig::script(
            'tssg-mail-compose', 'mail-compose.js',
            [
                'jquery', 'tssg-ajax-core', 'tssg-save-core', 'tssg-sheet',
                'tssg-toast-core', 'tssg-recipients', 'tssg-email-editor', 'tssg-file-upload',
            ]
        );
    }

    /**
     * What the page does around a sealed frame (x-tssg.sealed-frame):
     * fitting it to what it holds and drawing it again under another
     * policy. A page that draws markup from outside calls it. A frame
     * of Works' own markup needs none of it: its look is in
     * components.css and the page cannot reach into it.
     */
    public static function sealedFrame(): void
    {
        AssetConfig::script(
            'tssg-sealed-frame', 'sealed-frame.js',
            ['jquery']
        );
    }

    /**
     * The list framework's sheet for a phone alone: the card recipe
     * (tssg-list-table--cards, LISTS.md, Cards on a phone) for a page
     * that is no list and draws a table of its own at a desk, a
     * settings tab's. At a desk the page keeps its own table; on a
     * phone a row is core's card, where a table of four columns ran
     * past the edge of its section. A page that is a list brings the
     * sheet whole, through its own loader.
     */
    public static function listCards(): void
    {
        AssetConfig::style('tssg-lists', 'list.css', ['tssg-components'], 'admin', null, '(max-width: 782px)');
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

    /**
     * A card of a move (x-tssg.move-card), on the move page and on a
     * page that draws one inside its own flow: the card's stylesheet
     * and script, with the segmented toggle its questions are
     * answered on.
     */
    public static function move(): void
    {
        self::segmentedToggle();

        // A card on the move page is folded to its name and where it
        // stands until a file is on it or a person opens it.
        self::sectionCollapse();

        // A file is drawn as the upload component's own tile, on the
        // move page and on a card drawn alone.
        self::fileUpload();

        // A card's own panel may hold a list table, which is cards on
        // a phone (ListAssets::load registers the sheet on a list
        // page; a card is drawn on pages that are not one).
        AssetConfig::style('tssg-lists', 'list.css', ['tssg-components']);

        AssetConfig::style(
            'tssg-move', 'move.css',
            ['tssg-components', 'tssg-lists', 'tssg-segmented-toggle', 'tssg-section-collapse', 'tssg-file-upload']
        );
        AssetConfig::script(
            'tssg-move', 'move.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-segmented-toggle', 'tssg-section-collapse']
        );

        // Read this file with AI, where the build carries it: paid,
        // and stripped from the free build with its handler.
        if (class_exists(MoveLayoutHandler::class)) {
            AssetConfig::script(
                'tssg-move-layout', 'move-layout.js',
                ['jquery', 'tssg-ajax-core', 'tssg-move']
            );
        }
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
            'allTags'    => MergeTags::knownTagNames(),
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
        // The email editor (x-tssg.email-editor), the same on a
        // notifier's page and a campaign's. The palette is what its
        // Write view may add, read from NotifierHtml on the server
        // so the script writes no markup of its own.
        AssetConfig::style(
            'tssg-email-editor', 'email-editor.css',
            ['tssg-messaging']
        );
        AssetConfig::script(
            'tssg-email-editor', 'email-editor.js',
            ['jquery', 'tssg-ajax-core', 'tssg-save-core']
        );
        AssetConfig::localize('tssg-email-editor', 'tssgEmailEditor', [
            'palette' => EmailBody::palette(),
            'colors'  => NotifierHtml::variantColors(),
            'cssUrl'  => self::registerEmailDocumentStyle(),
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

<?php
// src/Bootstrap/Enqueue/EditAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;
use TSSG\Works\Crm\Handlers\CreditNoteHandler;
use TSSG\Works\Crm\Handlers\FieldActionHandler;
use TSSG\Works\Crm\Handlers\PresetActionHandler;
use TSSG\Works\Crm\Handlers\PromoCodeApplyHandler;
use TSSG\Works\Crm\Handlers\RecurringInvoiceHandler;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * The CRM's edit page assets, loaded by CrmApp::enqueue() after
 * core's edit stack (validation, save, autosave, the shared
 * selects and the meeting modal) and before core's edit footer:
 * one loader per module, each keyed by its page slugs. The credit
 * note view, a read-only page, takes the invoice stylesheet and
 * its own script on top of core's view stylesheet. On core's move
 * page the CRM adds what its three cards need.
 */
final class EditAssets
{
    // Module page constants

    private const ADDRESS_PAGES = [
        'tssg-client-residential',
        'tssg-client-commercial',
    ];

    private const CONTACT_PAGES = [
        'tssg-client-commercial',
    ];

    private const PROPOSAL_PAGES = [
        'tssg-proposal-quote',
        'tssg-proposal-estimate',
        'tssg-proposal-custom',
        'tssg-proposal-service-plan',
    ];

    private const JOB_PAGES = [
        'tssg-job-project',
        'tssg-job-service',
    ];

    private const INVOICE_PAGES = [
        'tssg-invoice-edit',
    ];
    
    private const PRESET_PAGES = [
        'tssg-preset-edit',
    ];

    private const ITEM_PAGES = [
        'tssg-item-edit',
    ];

    private const CAMPAIGN_PAGES = [
        'tssg-campaign-edit',
    ];

    private const PROMO_CODE_PAGES = [
        'tssg-promo-code-edit',
    ];

    private const TESTIMONIAL_PAGES = [
        'tssg-testimonial-edit',
    ];

    private const SURVEY_PAGES = [
        'tssg-survey-edit',
    ];

    // Read-only survey pages: module stylesheet, none of the
    // editor JS.
    private const SURVEY_READONLY_PAGES = [
        'tssg-survey-response-view',
    ];

    public static function load(string $page): void
    {
        self::loadClientAssets($page);
        self::loadProposalAssets($page);
        self::loadJobAssets($page);
        self::loadInvoiceAssets($page);
        self::loadServiceLogAssets($page);
        self::loadServiceVisitAssets($page);
        self::loadTaskAssets($page);
        self::loadPresetAssets($page);
        self::loadItemAssets($page);
        self::loadApplyPresetAssets($page);
        self::loadPromoApplyAssets($page);
        self::loadCampaignAssets($page);
        self::loadTestimonialAssets($page);
        self::loadSurveyAssets($page);
        self::loadRecordMailAssets($page);
    }

    /** Credit note detail: the read-only view plus its refund and void actions. */
    public static function creditNoteView(): void
    {
        AssetConfig::style(
            'tssg-invoice', 'invoice.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-credit-note-view',
            'credit-note-view.js',
            ['jquery', 'tssg-ajax-core'], root: 'crm'
        );
    }

    /**
     * The Move from QuickBooks page, core's: the CRM's cards bring
     * their own script, after core's move stack, which the page
     * loads before it asks the apps. What a card's panel is drawn
     * with is in core's move.css, so the CRM has no sheet for it.
     */
    public static function move(): void
    {
        AssetConfig::script(
            'tssg-crm-move', 'crm-move.js',
            ['jquery', 'tssg-ajax-core', 'tssg-move'], root: 'crm'
        );
    }

    /**
     * Core's Mail page, where a conversation with a client shows the
     * client card and the CRM's actions (MAIL.md, Part 11). The card
     * is drawn in the related-records rows the client's page draws,
     * and Schedule a meeting and the card's Respond open the meeting
     * box, whose script answers tssg:meeting:open. The page is core's
     * and draws none of the CRM's markup, and a conversation arrives
     * on it by AJAX after meeting.js has bound its box, once, as the
     * page loads; so the box is drawn once, at the page's foot.
     */
    public static function mail(): void
    {
        SharedAssets::meetingAssets();

        AssetConfig::style(
            'tssg-related-records', 'related-records.css',
            ['tssg-components'], root: 'crm'
        );

        add_action('admin_footer', static function (): void {
            tssg_works_display_view('admin.partials.meeting-modal');
            tssg_works_display_view('admin.partials.meeting-cancel-modal');
        });
    }

    // Module loaders

    /** Send Email on a client, a proposal, an invoice and a job (x-tssg.record-send-email). */
    private static function loadRecordMailAssets(string $page): void
    {
        $pages = array_merge(self::ADDRESS_PAGES, self::PROPOSAL_PAGES, self::JOB_PAGES, self::INVOICE_PAGES);

        if (!in_array($page, $pages, true)) {
            return;
        }

        AssetConfig::script('tssg-crm-mail', 'crm-mail.js', ['jquery'], root: 'crm');
    }

    private static function loadClientAssets(
        string $page
    ): void {
        if (!in_array($page, self::ADDRESS_PAGES, true)) {
            return;
        }

        SharedAssets::addressAssets();

        AssetConfig::script(
            'tssg-client', 'client.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core',
             'tssg-toast-core', 'tssg-notifier-dropdown'], root: 'crm'
        );

        // Related panel (recent proposals / jobs / invoices)
        AssetConfig::style(
            'tssg-related-records', 'related-records.css',
            ['tssg-components'], root: 'crm'
        );

        // Fill from File + vCard download (sidebar actions)
        AssetConfig::style(
            'tssg-import-export', 'import-export.css',
            ['tssg-components']
        );
        AssetConfig::script(
            'tssg-client-import', 'client-import.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal'], root: 'crm'
        );

        // Contact component (commercial only)
        if (in_array($page, self::CONTACT_PAGES, true)) {
            SharedAssets::contactAssets();
        }
    }

    private static function loadProposalAssets(
        string $page
    ): void {
        if (!in_array($page, self::PROPOSAL_PAGES, true)) {
            return;
        }

        SharedAssets::segmentedToggle();
        SharedAssets::amountField();

        AssetConfig::style(
            'tssg-line-items', 'line-items.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-proposal', 'proposal.css',
            ['tssg-line-items'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-deposit-control', 'deposit-control.css',
            ['tssg-segmented-toggle'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-line-items-core',
            'line-items-core.js',
            ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format']
        );
        AssetConfig::script(
            'tssg-proposal-js', 'proposal.js',
            ['jquery', 'tssg-dom-core', 'tssg-line-items-core',
             'tssg-totals-core', 'tssg-date-preset',
             'tssg-contact-picker'], root: 'crm'
        );

        // Deposit control: mode toggle, flat/percent conversion, and
        // the percent preview. Repaints from tssg:totals-recomputed,
        // so it loads after the totals core proposal.js initializes.
        AssetConfig::script(
            'tssg-deposit-control', 'deposit-control.js',
            ['jquery', 'tssg-input-format', 'tssg-save-core',
             'tssg-totals-core', 'tssg-amount-field', 'tssg-proposal-js'], root: 'crm'
        );

        self::loadDocPreviewAssets();
        AssetConfig::script(
            'tssg-doc-send', 'doc-send.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-view-refresh-core'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-proposal-actions', 'proposal-actions.js',
            ['jquery', 'tssg-model-save', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal'], root: 'crm'
        );

        // In-place refresh of the send buttons and the panels their
        // gating feeds, so attaching a client does not need a reload.
        AssetConfig::script(
            'tssg-proposal-refresh', 'proposal-refresh.js',
            ['jquery', 'tssg-model-save', 'tssg-view-refresh-core'], root: 'crm'
        );

        // In-person drawn signing from the preview modal.
        AssetConfig::style(
            'tssg-signature-pad', 'signature-pad.css',
            ['tssg-components'], 'shared'
        );
        AssetConfig::script(
            'tssg-signature-pad', 'signature-pad.js',
            [], 'shared'
        );
        AssetConfig::script(
            'tssg-proposal-sign', 'proposal-sign.js',
            ['jquery', 'tssg-ajax-core', 'tssg-signature-pad', 'tssg-doc-preview'], root: 'crm'
        );

        // Service plan page: the agreement and initial charge
        // controls plus the provisioning flow.
        if ($page === 'tssg-proposal-service-plan') {
            AssetConfig::style(
                'tssg-service-plan', 'service-plan.css',
                ['tssg-segmented-toggle'], root: 'crm'
            );
            AssetConfig::script(
                'tssg-service-plan', 'service-plan.js',
                ['jquery', 'tssg-ajax-core', 'tssg-save-core',
                 'tssg-segmented-toggle', 'tssg-amount-field',
                 'tssg-proposal-js'], root: 'crm'
            );
            AssetConfig::script(
                'tssg-provision', 'provision.js',
                ['jquery', 'tssg-ajax-core', 'tssg-dom-core',
                 'tssg-form-modal', 'tssg-view-refresh-core', 'tssg-doc-send'], root: 'crm'
            );
        }
    }

    private static function loadJobAssets(string $page): void 
    {
        if (!in_array($page, self::JOB_PAGES, true)) {
            return;
        }

        AssetConfig::style(
            'tssg-line-items', 'line-items.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-job', 'job.css',
            ['tssg-line-items'], root: 'crm'
        );

        SharedAssets::addressAssets();

        AssetConfig::script(
            'tssg-line-items-core',
            'line-items-core.js',
            ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format']
        );
        AssetConfig::script(
            'tssg-job-js', 'job.js',
            ['jquery', 'tssg-model-save', 'tssg-searchable-select',
             'tssg-line-items-core', 'tssg-ajax-core', 'tssg-dom-core'], root: 'crm'
        );

        // Service visits panel (service page only)
        if ($page === 'tssg-job-service') {
            AssetConfig::script(
                'tssg-form-modal', 'form-modal.js',
                ['jquery', 'tssg-dom-core', 'tssg-modal-swipe']
            );
            // The calendar's visit binder books Add Visit (TSSGVisitBooking).
            AssetConfig::script(
                'tssg-calendar-visit', 'calendar-visit.js',
                ['jquery', 'tssg-ajax-core', 'tssg-dom-core',
                 'tssg-form-modal', 'tssg-modal-swipe'], root: 'crm'
            );
            AssetConfig::script(
                'tssg-service-visit',
                'service-visit.js',
                ['jquery', 'tssg-save-core', 'tssg-ajax-core',
                 'tssg-dom-core', 'tssg-form-modal', 'tssg-calendar-visit'], root: 'crm'
            );
            AssetConfig::script(
                'tssg-service-schedule',
                'service-schedule.js',
                ['jquery', 'tssg-ajax-core', 'tssg-dom-core',
                 'tssg-view-refresh-core'], root: 'crm'
            );
        }
    }

    /**
     * Visit edit page: visit panel/modal JS plus job badge CSS.
     */
    private static function loadServiceVisitAssets(string $page): void
    {
        if ($page !== 'tssg-service-visit-edit') {
            return;
        }

        AssetConfig::style('tssg-job', 'job.css', ['tssg-components'], root: 'crm');

        AssetConfig::script(
            'tssg-form-modal', 'form-modal.js',
            ['jquery', 'tssg-dom-core', 'tssg-modal-swipe']
        );
        // The calendar's visit binder binds the shared reschedule modal.
        AssetConfig::script(
            'tssg-calendar-visit', 'calendar-visit.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core',
             'tssg-form-modal', 'tssg-modal-swipe'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-service-visit', 'service-visit.js',
            ['jquery', 'tssg-save-core', 'tssg-ajax-core',
             'tssg-dom-core', 'tssg-form-modal', 'tssg-calendar-visit'], root: 'crm'
        );

        // The read-only page's field actions panel, the same one the
        // calendar's visit sheet carries. Paid, stripped with its
        // handler.
        if (class_exists(FieldActionHandler::class)) {
            AssetConfig::style(
                'tssg-signature-pad', 'signature-pad.css',
                ['tssg-components'], 'shared'
            );
            AssetConfig::script(
                'tssg-signature-pad', 'signature-pad.js',
                [], 'shared'
            );
            AssetConfig::script(
                'tssg-field-actions', 'field-actions.js',
                ['jquery', 'tssg-ajax-core', 'tssg-signature-pad', 'tssg-file-core'], root: 'crm'
            );
        }

        // Per-visit jobsite override reuses the shared address form.
        SharedAssets::addressAssets();
    }

    private static function loadInvoiceAssets(
        string $page
    ): void {
        if (!in_array($page, self::INVOICE_PAGES, true)) {
            return;
        }

        AssetConfig::style(
            'tssg-line-items', 'line-items.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-invoice', 'invoice.css',
            ['tssg-line-items'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-line-items-core',
            'line-items-core.js',
            ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format']
        );
        AssetConfig::script(
            'tssg-invoice-js', 'invoice.js',
            ['jquery', 'tssg-model-save',
             'tssg-searchable-select', 'tssg-line-items-core',
             'tssg-totals-core', 'tssg-date-preset',
             'tssg-notifier-dropdown', 'tssg-view-refresh-core'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-doc-send', 'doc-send.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core'], root: 'crm'
        );
        self::loadDocPreviewAssets();
        AssetConfig::script(
            'tssg-payment-modal', 'payment-modal.js',
            ['jquery', 'tssg-form-modal', 'tssg-input-format', 'tssg-view-refresh-core'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-refund-modal', 'refund-modal.js',
            ['jquery', 'tssg-form-modal', 'tssg-input-format', 'tssg-view-refresh-core'], root: 'crm'
        );

        if (class_exists(RecurringInvoiceHandler::class)) {
            AssetConfig::script(
                'tssg-invoice-recurring', 'invoice-recurring.js',
                ['jquery', 'tssg-model-save', 'tssg-invoice-js'], root: 'crm'
            );
        }
        
        if (class_exists(CreditNoteHandler::class)) {
            AssetConfig::script(
                'tssg-credit-note-modal', 'credit-note-modal.js',
                ['jquery', 'tssg-model-save', 'tssg-form-modal', 'tssg-view-refresh-core'], root: 'crm'
            );
        }

        // Apply Deposit ships in every build, so its script is not
        // gated on a class the free build strips.
        AssetConfig::script(
            'tssg-deposit-apply', 'deposit-apply.js',
            ['jquery', 'tssg-ajax-core', 'tssg-form-modal', 'tssg-view-refresh-core'], root: 'crm'
        );
    }

    private static function loadServiceLogAssets(
        string $page
    ): void {
        if ($page !== 'tssg-service-log-edit') {
            return;
        }

        AssetConfig::style(
            'tssg-job', 'job.css', ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-service-log', 'service-log.js',
            ['jquery', 'tssg-save-core'], root: 'crm'
        );
    }

    private static function loadTaskAssets(
        string $page
    ): void {
        if ($page !== 'tssg-task-edit') {
            return;
        }

        AssetConfig::style(
            'tssg-job', 'job.css', ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-task-edit', 'task-edit.js',
            ['jquery', 'tssg-save-core'], root: 'crm'
        );
    }
    
    /**
     * The item page: the Kind and Rate basis toggles, the rate's
     * amount field, and item.js for the unnamed draft's warning. No
     * stylesheet of its own; the page is core's form rows.
     */
    private static function loadItemAssets(string $page): void
    {
        if (!in_array($page, self::ITEM_PAGES, true)) {
            return;
        }

        SharedAssets::segmentedToggle();
        SharedAssets::amountField();

        AssetConfig::script(
            'tssg-item', 'item.js',
            ['jquery', 'tssg-model-save'], root: 'crm'
        );
    }

    private static function loadPresetAssets(
        string $page
    ): void {
        if (!in_array($page, self::PRESET_PAGES, true)) {
            return;
        }

        SharedAssets::segmentedToggle();

        AssetConfig::style(
            'tssg-line-items', 'line-items.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-preset', 'preset.css',
            ['tssg-line-items'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-line-items-core',
            'line-items-core.js',
            ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format']
        );
        AssetConfig::script(
            'tssg-preset-js', 'preset.js',
            ['jquery', 'tssg-model-save', 'tssg-line-items-core'], root: 'crm'
        );
    }
    
    /**
     * Document preview modal, shared by the proposal and invoice
     * edit pages. The AJAX preview returns the document fragment,
     * so the script also gets the URLs of the two stylesheets it
     * links inside its iframe and print tab: the bundled fonts and
     * the document sheet.
     */
    private static function loadDocPreviewAssets(): void
    {
        AssetConfig::script(
            'tssg-doc-preview', 'doc-preview.js',
            ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-modal-swipe']
        );
        AssetConfig::localize('tssg-doc-preview', 'tssgDocPreview', [
            'documentCssUrl' => AssetConfig::URL . 'assets/css/public/document.css?ver='
                . AssetConfig::version('assets/css/public/document.css'),
            'fontsCssUrl'    => AssetConfig::URL . 'assets/css/shared/fonts.css?ver='
                . AssetConfig::version('assets/css/shared/fonts.css'),
        ]);
    }

    /**
     * Load the apply-preset bar assets on any edit page that
     * supports presets (proposals, jobs, invoices).
     */
    private static function loadApplyPresetAssets(string $page): void
    {
        $supported = array_merge(
            self::PROPOSAL_PAGES,
            self::JOB_PAGES,
            self::INVOICE_PAGES
        );
    
        if (!in_array($page, $supported, true)) {
            return;
        }

        // Presets are a paid module; the free build ships none.
        if (!class_exists(PresetActionHandler::class)) {
            return;
        }

        AssetConfig::style(
            'tssg-apply-preset-bar', 'apply-preset-bar.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-preset-apply', 'preset-apply.js',
            ['jquery'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-save-as-preset', 'save-as-preset.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-save-as-preset', 'save-as-preset.js',
            ['jquery', 'tssg-searchable-select'], root: 'crm'
        );
    }

    /**
     * Promo code apply / remove widget.
     *
     * Loaded on every page that renders BalanceSummary, which
     * hands the promo widget to DiscountControl: invoice edit
     * and all proposal edit pages. On admin pages the JS posts
     * through TSSGAjax, which resolves the handler's nonce from
     * window.tssgNonces by action name.
     */
    private static function loadPromoApplyAssets(string $page): void
    {
        $supported = array_merge(
            self::PROPOSAL_PAGES,
            self::INVOICE_PAGES
        );

        if (!in_array($page, $supported, true)) {
            return;
        }

        // Promo codes are a paid module. The discount control below
        // still loads without them (its manual percent/flat input
        // is a free feature); it only listens for the promo
        // widget's events, so the dependency goes too. WordPress
        // silently drops a script whose dependency was never
        // registered, which is why the handle cannot stay listed.
        $promo = class_exists(PromoCodeApplyHandler::class);

        if ($promo) {
            AssetConfig::style(
                'tssg-promo-code-apply', 'promo-code-apply.css',
                ['tssg-components'], 'shared', root: 'crm'
            );
            AssetConfig::script(
                'tssg-promo-code-apply', 'promo-code-apply.js',
                [], 'shared', root: 'crm'
            );
        }

        // The unified discount control wraps the promo widget plus
        // the manual percent/flat input. The toggle styles and the
        // in-field symbol swap ship with proposals already; ensure
        // both load on invoices too.
        SharedAssets::segmentedToggle();
        SharedAssets::amountField();

        $discountDeps = ['jquery', 'tssg-input-format', 'tssg-save-core',
             'tssg-totals-core', 'tssg-amount-field'];

        if ($promo) {
            $discountDeps[] = 'tssg-promo-code-apply';
        }

        AssetConfig::style(
            'tssg-discount-control', 'discount-control.css',
            ['tssg-segmented-toggle', 'tssg-line-items'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-discount-control', 'discount-control.js',
            $discountDeps, root: 'crm'
        );
    }

    /**
     * Campaign and promo code edit page assets.
     */
    private static function loadCampaignAssets(
        string $page
    ): void {
        $allPages = array_merge(
            self::CAMPAIGN_PAGES,
            self::PROMO_CODE_PAGES
        );

        if (!in_array($page, $allPages, true)) {
            return;
        }

        AssetConfig::style(
            'tssg-campaign', 'campaign.css',
            ['tssg-components'], root: 'crm'
        );

        // Promo code edit
        if (in_array($page, self::PROMO_CODE_PAGES, true)) {
            SharedAssets::segmentedToggle();
            SharedAssets::amountField();

            AssetConfig::script(
                'tssg-promo-code-edit',
                'promo-code-edit.js',
                ['jquery', 'tssg-model-save', 'tssg-ajax-core', 'tssg-dom-core'], root: 'crm'
            );
            return;
        }

        // Campaign edit -- full editor stack.
        SharedAssets::segmentedToggle();
        SharedAssets::messagingAssets();

        AssetConfig::style(
            'tssg-promo-code-picker', 'promo-code-picker.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-promo-code-picker', 'promo-code-picker.js',
            ['jquery', 'tssg-model-save'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-campaign-js', 'campaign.js',
            ['jquery', 'tssg-model-save', 'tssg-searchable-select',
             'tssg-ajax-core', 'tssg-dom-core'], root: 'crm'
        );

        // Send opens the one way to send on this page.
        AssetConfig::script('tssg-send-buttons', 'send-buttons.js', ['jquery'], root: 'crm');
    }
    
    private static function loadTestimonialAssets(
        string $page
    ): void {
        if (!in_array($page, self::TESTIMONIAL_PAGES, true)) {
            return;
        }

        // Shared infra: rating + promo picker
        AssetConfig::style(
            'tssg-rating', 'rating.css', [], 'shared', root: 'crm'
        );
        AssetConfig::script(
            'tssg-rating', 'rating.js', [], 'shared', root: 'crm'
        );
        AssetConfig::style(
            'tssg-promo-code-picker', 'promo-code-picker.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-promo-code-picker', 'promo-code-picker.js',
            ['jquery', 'tssg-model-save'], root: 'crm'
        );

        // Module CSS + edit JS
        AssetConfig::style(
            'tssg-testimonial', 'testimonial.css',
            ['tssg-components', 'tssg-rating'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-testimonial-js', 'testimonial.js',
            ['jquery', 'tssg-model-save', 'tssg-rating'], root: 'crm'
        );
    }

    /**
     * Survey edit page assets. Question builder, sidebar
     * action buttons, promo picker, feedback toggle guard.
     */
    private static function loadSurveyAssets(
        string $page
    ): void {
        if (in_array($page, self::SURVEY_READONLY_PAGES, true)) {
            AssetConfig::style(
                'tssg-survey', 'survey.css',
                ['tssg-components'], root: 'crm'
            );
            return;
        }

        if (!in_array($page, self::SURVEY_PAGES, true)) {
            return;
        }

        SharedAssets::segmentedToggle();

        // The incentive amount input is <x-tssg.amount-field>, whose
        // in-field $ / % swap ships with this script.
        SharedAssets::amountField();

        // Promo picker (per-survey policy)
        AssetConfig::style(
            'tssg-promo-code-picker', 'promo-code-picker.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::script(
            'tssg-promo-code-picker', 'promo-code-picker.js',
            ['jquery', 'tssg-model-save'], root: 'crm'
        );

        // Module CSS
        AssetConfig::style(
            'tssg-line-items', 'line-items.css',
            ['tssg-components'], root: 'crm'
        );
        AssetConfig::style(
            'tssg-survey', 'survey.css',
            ['tssg-components', 'tssg-line-items'], root: 'crm'
        );

        // Edit-page sidebar action buttons
        AssetConfig::script(
            'tssg-survey-js', 'survey.js',
            ['jquery', 'tssg-model-save', 'tssg-ajax-core'], root: 'crm'
        );
        AssetConfig::script('tssg-send-buttons', 'send-buttons.js', ['jquery'], root: 'crm');

        // Shared line-items-core for drag/toast utilities
        AssetConfig::script(
            'tssg-line-items-core',
            'line-items-core.js',
            ['jquery', 'tssg-save-core', 'tssg-toast-core', 'tssg-input-format']
        );

        // Question builder behavior
        AssetConfig::script(
            'tssg-survey-questions', 'survey-questions.js',
            ['jquery', 'tssg-model-save', 'tssg-line-items-core',
             'tssg-ajax-core', 'tssg-toast-core', 'tssg-undo-core'], root: 'crm'
        );
        
        // Cross-module toggle guard: intercepts the per-survey
        // testimonial-invite checkbox before save-core fires.
        AssetConfig::script(
            'tssg-feedback-toggle-guard',
            'feedback-toggle-guard.js',
            [], root: 'crm'
        );

        AssetConfig::localize(
            'tssg-feedback-toggle-guard',
            'tssgFeedbackGuard',
            [
                'context'                  => 'survey-edit',
                'ajaxUrl'                  => admin_url('admin-ajax.php'),
                'cascadeDisableAction'     => 'tssg_disable_testimonials_with_cascade',
                'enableForSurveyAction'    => 'tssg_enable_testimonials_for_survey',
                'surveysWithOptionCount'   => 0,
                'testimonialsEnabledGlobal' => Settings::bool(
                    SettingKeys::ENABLE_TESTIMONIALS,
                    true
                ),
            ]
        );
    }
}

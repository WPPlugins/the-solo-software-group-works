<?php
// src/Bootstrap/Enqueue/ListAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;
use TSSG\Works\Crm\Handlers\BulkSendHandler;

/**
 * The CRM's list page assets, loaded by CrmApp::enqueue() after
 * core's list framework (list.css and the paginated search): the
 * module badge stylesheets, the per-list scripts (bulk
 * consolidate, receipt resend, the campaign tabs, the bulk send
 * bar) and the import and export surfaces. The logs hub is core's
 * page; the CRM adds its badge stylesheet to its rows.
 */
final class ListAssets
{
    public static function load(string $page): void
    {
        self::loadModuleBadgeCSS($page);
        self::loadReceiptListAssets($page);
        self::loadLogsHubAssets($page);
        self::loadInvoiceListAssets($page);
        self::loadCampaignListAssets($page);
        self::loadClientListSelectionAssets($page);
        self::loadImportExportAssets($page);
    }

    /**
     * Module badge CSS for list and activity pages.
     */
    private static function loadModuleBadgeCSS(
        string $page
    ): void {
        // Service log + visit lists
        if (in_array($page, [
            'tssg-service-log-list',
            'tssg-service-visit-list',
        ], true)) {
            AssetConfig::style(
                'tssg-job', 'job.css', ['tssg-components'], root: 'crm'
            );
        }

        // Proposals list + activity log
        if (in_array($page, [
            'tssg-proposals-list',
            'tssg-proposal-activity',
        ], true)) {
            AssetConfig::style(
                'tssg-proposal', 'proposal.css',
                ['tssg-components'], root: 'crm'
            );
        }

        // Jobs list + activity log
        if (in_array($page, [
            'tssg-jobs-list',
            'tssg-job-activity',
        ], true)) {
            AssetConfig::style(
                'tssg-job', 'job.css', ['tssg-components'], root: 'crm'
            );
        }

        // Invoices list + activity + receipts
        if (in_array($page, [
            'tssg-invoices-list',
            'tssg-invoice-activity',
            'tssg-invoice-receipts',
        ], true)) {
            AssetConfig::style(
                'tssg-invoice', 'invoice.css',
                ['tssg-components'], root: 'crm'
            );
        }
        
        // Testimonials list + activity log
        if (in_array($page, [
            'tssg-testimonials-list',
            'tssg-testimonial-activity',
        ], true)) {
            AssetConfig::style(
                'tssg-rating', 'rating.css', [], 'shared', root: 'crm'
            );
            AssetConfig::style(
                'tssg-stat-strip', 'stat-strip.css',
                ['tssg-components']
            );
            AssetConfig::style(
                'tssg-testimonial', 'testimonial.css',
                ['tssg-components', 'tssg-rating'], root: 'crm'
            );

            // testimonial.js powers the reject modal
            // rendered inside the list page for bulk
            // reject. Edit-page action wiring lives in
            // EditAssets.
            if ($page === 'tssg-testimonials-list') {
                AssetConfig::script(
                    'tssg-testimonials-list-js',
                    'testimonials-list.js',
                    ['jquery', 'tssg-paginated-search'], root: 'crm'
                );

                AssetConfig::script(
                    'tssg-testimonial-js', 'testimonial.js',
                    ['jquery'], root: 'crm'
                );
            }
        }

        // Surveys list + activity log
        if (in_array($page, [
            'tssg-surveys-list',
            'tssg-survey-activity',
        ], true)) {
            AssetConfig::style(
                'tssg-stat-strip', 'stat-strip.css',
                ['tssg-components']
            );
            AssetConfig::style(
                'tssg-survey', 'survey.css',
                ['tssg-components'], root: 'crm'
            );
        }

        // The Library: the preset list's stylesheet, the tab badges
        // kept live as rows are trashed and restored, and the Items
        // tab's Suggested from your invoices panel.
        if ($page === 'tssg-library-list') {
            AssetConfig::style(
                'tssg-preset', 'preset.css',
                ['tssg-components'], root: 'crm'
            );
            AssetConfig::script(
                'tssg-list-tabs', 'list-tabs.js',
                ['jquery', 'tssg-paginated-search']
            );
            AssetConfig::script(
                'tssg-item-suggestions', 'item-suggestions.js',
                ['jquery', 'tssg-ajax-core', 'tssg-paginated-search'], root: 'crm'
            );
        }
    }

    /**
     * Receipt list: bulk resend JS.
     */
    private static function loadReceiptListAssets(
        string $page
    ): void {
        if ($page !== 'tssg-invoice-receipts') {
            return;
        }

        AssetConfig::script(
            'tssg-receipt-list', 'receipt-list.js',
            ['jquery', 'tssg-paginated-search'], root: 'crm'
        );

        AssetConfig::localize('tssg-receipt-list', 'tssgReceiptList', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('tssg_bulk_resend_receipt'),
        ]);
    }

    /**
     * Logs hub: module badge CSS for the rows. The hub and its
     * queue tab are core's; this is what the CRM adds to them.
     */
    private static function loadLogsHubAssets(
        string $page
    ): void {
        if ($page !== 'tssg-logs') {
            return;
        }

        AssetConfig::style(
            'tssg-proposal', 'proposal.css',
            ['tssg-components'], root: 'crm'
        );
    }

    /**
     * Invoice list: bulk consolidate JS.
     */
    private static function loadInvoiceListAssets(
        string $page
    ): void {
        if ($page !== 'tssg-invoices-list') {
            return;
        }

        AssetConfig::script(
            'tssg-invoice-list', 'invoice-list.js',
            ['jquery', 'tssg-paginated-search'], root: 'crm'
        );

        AssetConfig::localize('tssg-invoice-list', 'tssgInvoiceList', [
            'ajaxurl' => admin_url('admin-ajax.php'),
        ]);
    }

    /**
     * Campaigns list: badges + tab nav styling + live tab
     * badge refresh.
     *
     * list-tabs.js is a shared utility for any tabbed list
     * page. It serves the campaigns list and the Library.
     */
    private static function loadCampaignListAssets(
        string $page
    ): void {
        if ($page !== 'tssg-campaigns-list') {
            return;
        }

        AssetConfig::style(
            'tssg-campaign', 'campaign.css',
            ['tssg-components'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-list-tabs', 'list-tabs.js',
            ['jquery', 'tssg-paginated-search']
        );
    }

    /**
     * Client list in bulk-send selection mode.
     *
     * Loads the shared bulk-send-bar CSS + JS when ANY
     * select_for=<context> is present on the URL. Single
     * enqueue for campaign / testimonial_request /
     * survey_request -- the bar component drives all three
     * via data-* attrs and the BulkSendHandler dispatches
     * by context.
     *
     * The standard client list is not affected; all the
     * selection-mode behavior is gated on the URL param.
     */
    private static function loadClientListSelectionAssets(
        string $page
    ): void {
        if ($page !== 'tssg-clients-list') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $selectFor = sanitize_key($_GET['select_for'] ?? '');
        if ($selectFor === '' || !class_exists(BulkSendHandler::class)) {
            return;
        }

        // The bar's channel picker is the shared segmented
        // toggle, so its stylesheet must load first for the
        // bar's layout overrides to sit on top of it.
        SharedAssets::segmentedToggle();

        AssetConfig::style(
            'tssg-bulk-send-bar', 'bulk-send-bar.css',
            ['tssg-components', 'tssg-segmented-toggle'], root: 'crm'
        );

        AssetConfig::script(
            'tssg-bulk-send-bar', 'bulk-send-bar.js',
            ['jquery', 'tssg-paginated-search'], root: 'crm'
        );
    }

    /**
     * Import/export surfaces. Clients list carries the import
     * wizard and the client export modal; invoices list carries
     * the accounting export modal. Both modals render only for
     * admins, but the enqueue is page-keyed: the JS binds by DOM
     * presence, so a missing modal costs nothing.
     */
    private static function loadImportExportAssets(
        string $page
    ): void {
        if (!in_array($page, ['tssg-clients-list', 'tssg-invoices-list'], true)) {
            return;
        }

        AssetConfig::style(
            'tssg-import-export', 'import-export.css',
            ['tssg-components']
        );

        AssetConfig::script(
            'tssg-record-export', 'record-export.js',
            ['jquery', 'tssg-ajax-core', 'tssg-form-modal'], root: 'crm'
        );

        if ($page === 'tssg-clients-list') {
            AssetConfig::script(
                'tssg-client-import', 'client-import.js',
                ['jquery', 'tssg-ajax-core', 'tssg-dom-core', 'tssg-form-modal'], root: 'crm'
            );
        }
    }
}

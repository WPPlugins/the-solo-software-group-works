<?php
// src/Controllers/Public/ReceiptViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Controllers\Public\AbstractPublicController;

/**
 * Public receipt view page.
 *
 * URL: https://site.com/tssg/receipt/TOKEN
 *
 * Renders the receipt document for the client.
 * Read-only, no status transitions. Matches
 * InvoiceViewController patterns.
 *
 * The first-view stamp skips staff, so an operator checking the
 * link does not consume the client's first view.
 */
final class ReceiptViewController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_receipt';
    }

    protected static function rewriteSlug(): string
    {
        return 'receipt';
    }

    protected static function handle(string $token): void
    {
        $receipt = Receipt::repo()->findByToken($token);

        if (!$receipt) {
            self::renderPage('public.invoice.invoice-error', [
                'title'   => 'Receipt Not Found',
                'heading' => 'Receipt Not Found',
                'message' => 'This link is invalid or has expired. '
                           . 'Please contact us if you need a copy of your receipt.',
            ], 404);
            return;
        }

        // Track first view
        if (!$receipt->viewed_at && !Access::isStaff()) {
            $receipt->viewed_at = current_time('mysql');
            $receipt->save();
        }

        $invoice     = Invoice::find($receipt->invoice_id);
        $companyName = Settings::companyName();

        $documentHtml = InvoiceService::renderReceiptDocument($receipt);

        PublicAssets::style('tssg-invoice-view', 'public/invoice-view.css', root: 'crm');
        PublicAssets::style('tssg-public-document', 'public/document.css');
        PublicAssets::script('tssg-print-btn', 'public/print-btn.js', [], root: 'crm');

        self::renderPage('public.invoice.invoice-receipt-view', [
            'title'        => ($receipt->reference_number ?? 'Receipt')
                            . ' from ' . $companyName,
            'receipt'      => $receipt,
            'invoice'      => $invoice,
            'companyName'  => $companyName,
            'documentHtml' => new HtmlString($documentHtml),
        ]);
    }
}

<?php
// src/Controllers/Public/InvoiceViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ReceiptRepository;
use TSSG\Works\Crm\Service\CreditNoteService;
use TSSG\Works\Crm\Service\InvoiceRefundService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\StripeService;
use TSSG\Works\Crm\Service\StripeSettlement;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Crm\Service\PromoCodeService;
use TSSG\Works\Service\SmsOptinService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Controllers\Public\AbstractPublicController;

/**
 * Public invoice view page.
 *
 * URL: https://site.com/tssg/invoice/TOKEN
 *
 * Pre-builds payment-history rows and enqueues the page's
 * assets through PublicAssets; the scripts read their config
 * from window.tssgPageConfig. Blade carries no asset tags and
 * no inline JS config blocks.
 *
 * The first-view stamp is gated on the visitor not being staff:
 * an operator opening their own share link is not the client
 * reading it, and recording it as such makes the status, the
 * activity log, and the notification all say something untrue.
 */
final class InvoiceViewController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_invoice';
    }

    protected static function rewriteSlug(): string
    {
        return 'invoice';
    }

    protected static function handle(string $token): void
    {
        $invoice = self::findByToken($token);

        if (!$invoice) {
            self::renderPage('public.invoice.invoice-error', [
                'title'   => 'Invoice Not Found',
                'heading' => 'Invoice Not Found',
                'message' => 'This link is invalid or the invoice has been updated. '
                           . 'Please contact us for an updated link.',
            ], 404);
            return;
        }

        // Back from Stripe Checkout with the session id: settle it now
        // so this page shows the payment without waiting on the
        // webhook. Stripe's answer decides, never the URL.
        if (StripeSettlement::returnRequested()
            && StripeSettlement::reconcileReturn($invoice, StripeSettlement::returnSessionId())) {
            $invoice = Invoice::find($invoice->id) ?? $invoice;
        }

        if ($invoice->status === Invoice::STATUS_SENT
            && !Access::isStaff()) {
            $invoice->status    = Invoice::STATUS_VIEWED;
            $invoice->viewed_at = current_time('mysql');
            $invoice->save();

            $client = InvoiceService::resolveClient($invoice->client_id);

            $ref        = $invoice->reference_number ?? $invoice->id;
            $clientName = $client->title ?? 'unknown client';

            ActivityLog::recordClient(
                $invoice,
                InvoiceActivityLog::ACTION_VIEWED,
                'Client viewed ' . $ref . ' for ' . $clientName,
                $client->id ?? null,
                ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
            );

            $admin = NotificationService::adminRecipient();

            if ($client && $admin) {
                NotificationService::dispatch(
                    slug:      'invoice-viewed',
                    recipient: $admin,
                    objects:   [
                        'invoice' => $invoice,
                        'client'  => $client,
                    ]
                );
            }
        }

        self::renderInvoicePage($invoice);
    }

    private static function renderInvoicePage(Invoice $invoice): void
    {
        $client  = InvoiceService::resolveClient($invoice->client_id);
        $contact = $invoice->contact_id
            ? Contact::find($invoice->contact_id)
            : null;

        $documentHtml = InvoiceService::renderDocument($invoice);

        $dueDateFormatted = $invoice->due_date
            ? FormatUtils::date($invoice->due_date)
            : '';

        $paymentRows = self::buildPaymentRows($invoice);

        $stripeConfigured = StripeService::isConfigured();
        $canPay = $invoice->canRecordPayment()
            && (float) ($invoice->balance_due ?? 0) > 0;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: picks the notice shown on the return leg from Stripe Checkout; the settlement itself is decided by StripeSettlement from Stripe's answer
        $paymentStatus = sanitize_key($_GET['tssg_payment'] ?? '');

        $canRequestRefund = $invoice->canRequestRefund();
        $allowPartial     = (bool) Settings::get(SettingKeys::ALLOW_PARTIAL_REFUNDS, true);

        // The two refund paths ask for different money, so each is
        // gated only by a request already open against itself.
        $creditPending  = !empty(InvoiceRefundService::pendingRefunds($invoice, true));
        $generalPending = !empty(InvoiceRefundService::pendingRefunds($invoice, false));

        $showRefundRequest = $canRequestRefund && !$generalPending;

        // Overpayment credit sourced from this invoice and still available is
        // the client's money. It is refundable through its own affordance that
        // bypasses the refund window, so the general refund cap excludes it and
        // the two never contend for the same dollars.
        $availableSourcedSum  = CreditNote::sumSourcedFrom(
            (int) $invoice->id,
            CreditNote::STATUS_AVAILABLE
        );
        $overpaymentCount     = count(CreditNote::findBySourceInvoice(
            (int) $invoice->id,
            CreditNote::STATUS_AVAILABLE
        ));
        $hasOverpaymentCredit = $availableSourcedSum > 0.01 && !$creditPending;

        $refundableAmount = $canRequestRefund
            ? max(
                InvoiceRefundService::refundableCeiling($invoice) - $availableSourcedSum,
                0
            )
            : 0;

        $ajaxUrl = admin_url('admin-ajax.php');

        // Pre-resolved value attribute strings for number inputs
        // (no commas, exactly 2 decimals).
        $balanceDueInput       = number_format((float) ($invoice->balance_due ?? 0), 2, '.', '');
        $refundableAmountInput = number_format((float) $refundableAmount, 2, '.', '');
        $refundableAmountLabel = FormatUtils::currency(
            (float) $refundableAmount,
            $invoice->effectiveCurrency()
        );
        $currencySymbol = FormatUtils::currencySymbol($invoice->effectiveCurrency());

        PublicAssets::style('tssg-invoice-view', 'public/invoice-view.css', root: 'crm');
        PublicAssets::style('tssg-public-document', 'public/document.css');
        PublicAssets::config(['ajaxUrl' => $ajaxUrl]);

        if ($canPay && $stripeConfigured) {
            PublicAssets::script('tssg-invoice-pay', 'public/invoice-pay.js', root: 'crm');
        }

        if ($showRefundRequest) {
            PublicAssets::script('tssg-invoice-refund-request', 'public/invoice-refund-request.js', root: 'crm');
        }

        // The paid assets ride behind class presence: the free build
        // strips the class and the file together, so a page never
        // asks for a script it does not carry.
        if ($canPay && class_exists(PromoCodeService::class)) {
            PublicAssets::style('tssg-promo-code-apply', 'shared/promo-code-apply.css', root: 'crm');
            PublicAssets::script('tssg-promo-code-apply', 'shared/promo-code-apply.js', root: 'crm');
        }

        if (class_exists(SmsOptinService::class)) {
            PublicAssets::style('tssg-sms-consent-panel', 'public/sms-consent.css');
            PublicAssets::script('tssg-sms-consent-panel', 'public/sms-consent-panel.js');
        }

        if ($hasOverpaymentCredit && class_exists(CreditNoteService::class)) {
            PublicAssets::script('tssg-invoice-credit-refund', 'public/invoice-credit-refund.js', root: 'crm');
        }

        self::renderPage('public.invoice.invoice-view', [
            'title'                 => ($invoice->reference_number ?? 'Invoice')
                                       . ' from ' . Settings::companyName(),
            'invoice'               => $invoice,
            'client'                => $client,
            'contact'               => $contact,
            'consentRecord'         => $client && method_exists($client, 'smsRecipient')
                                       ? $client->smsRecipient()
                                       : null,
            'documentHtml'          => new HtmlString($documentHtml),
            'dueDateFormatted'      => $dueDateFormatted,
            'paymentRows'           => $paymentRows,
            'stripeConfigured'      => $stripeConfigured,
            'canPay'                => $canPay,
            'paymentInstructions'   => trim(Settings::string(SettingKeys::PAYMENT_INSTRUCTIONS)),
            'paymentStatus'         => $paymentStatus,
            // On the return trip the payment is usually already on
            // file (settled above, or by the webhook); the banner
            // says so instead of promising a receipt later.
            'paymentSettled'        => in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_PARTIAL], true),
            'ajaxUrl'               => $ajaxUrl,
            'showRefundRequest'     => $showRefundRequest,
            'showRefundPending'     => $generalPending,
            'allowPartial'          => $allowPartial,
            'refundableAmount'      => $refundableAmount,
            'balanceDueInput'       => $balanceDueInput,
            'refundableAmountInput' => $refundableAmountInput,
            'refundableAmountLabel' => $refundableAmountLabel,
            'currencySymbol'        => $currencySymbol,
            'hasOverpaymentCredit'  => $hasOverpaymentCredit,
            'overpaymentCount'      => $overpaymentCount,
            'overpaymentTotalFormatted' => FormatUtils::currency(
                $availableSourcedSum,
                $invoice->effectiveCurrency()
            ),
        ]);
    }

    /**
     * Build pre-formatted payment history rows for the blade.
     * Already filtered to completed payments by the repository.
     * Refunds suppress the receipt link.
     *
     * @return array<int, array{
     *     id: int,
     *     isRefund: bool,
     *     amountDisplay: string,
     *     methodLabel: string,
     *     paidAtFormatted: string,
     *     receiptUrl: string|null,
     * }>
     */
    private static function buildPaymentRows(Invoice $invoice): array
    {
        if (!$invoice->id) {
            return [];
        }

        $paymentRepo = new PaymentRepository();
        $receiptRepo = new ReceiptRepository();

        $payments    = $paymentRepo->findCompletedByInvoice($invoice->id);
        $allReceipts = $receiptRepo->findByInvoice($invoice->id);

        $receiptsByPaymentId = [];
        foreach ($allReceipts as $r) {
            $receiptsByPaymentId[$r->payment_id] = $r;
        }

        $rows = [];
        foreach ($payments as $p) {
            $receipt = $receiptsByPaymentId[$p->id] ?? null;

            $rows[] = [
                'id'              => (int) $p->id,
                'isRefund'        => $p->isRefund(),
                'amountDisplay'   => ($p->isRefund() ? '-' : '') . $p->formattedAmount(),
                'methodLabel'     => $p->isRefund() ? 'Refund' : $p->methodLabel(),
                'paidAtFormatted' => FormatUtils::date(
                    $p->paid_at ?? $p->created_at
                ),
                'receiptUrl'      => (!$p->isRefund() && $receipt)
                    ? $receipt->publicUrl()
                    : null,
            ];
        }

        return $rows;
    }

    private static function findByToken(string $token): ?Invoice
    {
        return Invoice::repo()->findByToken($token);
    }
}

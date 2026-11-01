<?php
// src/Service/InvoiceService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Events\CrmEvents;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ReceiptRepository;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Log;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\RecipientResolver;

/**
 * Core invoice business logic.
 *
 * Handles document rendering, send/resend, payment recording,
 * receipt generation, totals recomputation, and shared
 * resolution helpers. Keeps controllers thin.
 *
 * Refund/adjustment logic lives in InvoiceRefundService.
 * Proposal-to-invoice creation in InvoiceCreationService.
 * Recurring generation in InvoiceRecurringService.
 */
class InvoiceService
{
    // -- Document Rendering

    /**
     * Render the invoice document as HTML for preview or send.
     *
     * Returns the document fragment, the .invoice-doc block, with
     * no document shell and no styles of its own. Its stylesheet is
     * assets/css/public/document.css: the public page inlines the
     * fragment and enqueues the sheet as tssg-public-document; the
     * admin preview wraps the fragment in an iframe document that
     * links it.
     */
    public static function renderDocument(Invoice $invoice): string
    {
        $client   = self::resolveClient($invoice->client_id);
        $contact  = $invoice->contact_id ? Contact::find($invoice->contact_id) : null;
        $currency = $invoice->effectiveCurrency();
        $items    = $invoice->id ? $invoice->lineItems() : [];

        $amountRefunded = $invoice->id ? Payment::sumRefunds((int) $invoice->id) : 0.0;
        $balanceDue     = (float) ($invoice->balance_due ?? 0);

        $creditRows = self::creditRowData($invoice, $currency);

        $discountEffective = DiscountUtils::effective(
            (float) ($invoice->subtotal ?? 0),
            (float) ($invoice->discount_amount ?? 0),
            (bool) ($invoice->discount_is_percent ?? false)
        );

        $viewData = array_merge(self::companyViewData(), [
            'invoice'                   => $invoice,
            'client'                    => $client,
            'contact'                   => $contact,
            'lineItemRows'              => self::buildLineItemRows($items, $currency),
            'terms'                     => $invoice->resolvedTerms(),
            'preparedByName'            => self::preparedByName($invoice->prepared_by),
            'issueDateLong'             => self::formatDate($invoice->issue_date, 'F j, Y'),
            'dueDateLong'               => self::formatDate($invoice->due_date, 'F j, Y'),
            'subtotalFormatted'         => FormatUtils::currency((float) ($invoice->subtotal ?? 0), $currency),
            'discountAmountFormatted'   => FormatUtils::currency($discountEffective, $currency),
            'discountPercentDisplay'    => self::discountPercentDisplay($invoice),
            'taxRatePercent'            => (string) round((float) ($invoice->tax_rate ?? 0), 2),
            'taxAmountFormatted'        => FormatUtils::currency((float) ($invoice->tax_amount ?? 0), $currency),
            'totalFormatted'            => FormatUtils::currency((float) ($invoice->total ?? 0), $currency),
            'depositAppliedFormatted'   => FormatUtils::currency((float) ($invoice->deposit_applied ?? 0), $currency),
            'depositRowLabel'           => self::depositRowLabel($invoice),
            'creditsAppliedFormatted'   => FormatUtils::currency((float) ($invoice->credits_applied ?? 0), $currency),
            'amountPaidFormatted'       => FormatUtils::currency((float) ($invoice->amount_paid ?? 0), $currency),
            'amountRefunded'            => $amountRefunded,
            'amountRefundedFormatted'   => FormatUtils::currency($amountRefunded, $currency),
            'balanceDueFormatted'       => FormatUtils::currency($balanceDue, $currency),
            'hasBalanceLine'            => $balanceDue > 0 && !in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_REFUNDED], true),
        ], $creditRows);

        return tssg_works_render_view('public.invoice.invoice-document', $viewData);
    }

    /**
     * The two credit-aware rows a totals block needs to close.
     *
     * A scope reduction leaves its invoice frozen at the billed total
     * and puts the reduction on a credit memo, so the document has to
     * say what the bill actually came to. Only reduction credits count
     * toward that: an overpayment credit sits on an invoice already
     * rebuilt to the lower total, and subtracting it again would double
     * count.
     *
     * The closing row then states what the client is holding. Without
     * it a paid-then-reduced invoice trails off into an unexplained
     * negative, since the balance line is suppressed once the invoice
     * is settled. It keys on funding rather than on any credit's
     * status, so it survives a refund on its own: the refund raises
     * gross refunds, funding drops, and the row clears itself while
     * the existing Refunded row takes over the reconciliation.
     *
     * @return array<string, mixed>
     */
    private static function creditRowData(Invoice $invoice, string $currency): array
    {
        $credited     = 0.0;
        $dispositions = [];

        foreach ($invoice->id ? CreditNote::findReductions((int) $invoice->id) : [] as $credit) {
            $credited       = round($credited + (float) $credit->amount, 2);
            $dispositions[] = $credit->reference_number . ': ' . $credit->dispositionLine();
        }

        $obligation = round((float) ($invoice->total ?? 0) - $credited, 2);

        // Everything the client has put toward this invoice, on the
        // same basis the balance is computed from, so the two agree.
        $funded = (float) ($invoice->amount_paid ?? 0)
                + (float) ($invoice->deposit_applied ?? 0)
                + (float) ($invoice->credits_applied ?? 0)
                - ($invoice->id ? Payment::sumRefunds((int) $invoice->id) : 0.0);

        $onAccount = round($funded - $obligation, 2);

        return [
            'showRevisedTotal'         => $credited > 0.01,
            'revisedTotalFormatted'    => FormatUtils::currency($obligation, $currency),
            'creditedFormatted'        => FormatUtils::currency($credited, $currency),
            'creditDisposition'        => implode(' ', $dispositions),
            'showCreditOnAccount'      => $onAccount > 0.01,
            'creditOnAccountFormatted' => FormatUtils::currency($onAccount, $currency),
        ];
    }

    /**
     * Render the receipt document as HTML for the public
     * receipt page. Matches the invoice document layout.
     */
    public static function renderReceiptDocument(Receipt $receipt): string
    {
        $invoice  = $receipt->invoice_id ? Invoice::find($receipt->invoice_id) : null;
        $client   = $invoice ? self::resolveClient($invoice->client_id) : null;
        $currency = $invoice
            ? $invoice->effectiveCurrency()
            : Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');

        $isRefund       = $receipt->isRefund();
        $amountRefunded = $invoice ? Payment::sumRefunds((int) $invoice->id) : 0.0;

        // A receipt against a reduced invoice has to read the same as
        // the invoice document, or the two ledgers disagree.
        $creditRows = $invoice ? self::creditRowData($invoice, $currency) : [];

        $viewData = array_merge(self::companyViewData(), [
            'receipt'                 => $receipt,
            'invoice'                 => $invoice,
            'client'                  => $client,
            'isRefundReceipt'         => $isRefund,
            'docTitle'                => $isRefund ? 'Refund Receipt' : 'Payment Receipt',
            'amountLabel'             => $isRefund ? 'Amount Refunded' : 'Amount Paid',
            'amountFormatted'         => FormatUtils::currency(abs((float) $receipt->amount), $currency),
            'invoiceTotalFormatted'   => FormatUtils::currency((float) ($invoice?->total ?? 0), $currency),
            'showRevisedTotal'        => (bool) ($creditRows['showRevisedTotal'] ?? false),
            'revisedTotalFormatted'   => (string) ($creditRows['revisedTotalFormatted'] ?? ''),
            'showCreditOnAccount'     => (bool) ($creditRows['showCreditOnAccount'] ?? false),
            'creditOnAccountFormatted' => (string) ($creditRows['creditOnAccountFormatted'] ?? ''),
            'depositApplied'          => (float) ($invoice?->deposit_applied ?? 0),
            'depositAppliedFormatted' => FormatUtils::currency((float) ($invoice?->deposit_applied ?? 0), $currency),
            'creditsApplied'          => (float) ($invoice?->credits_applied ?? 0),
            'creditsAppliedFormatted' => FormatUtils::currency((float) ($invoice?->credits_applied ?? 0), $currency),
            'totalPaidFormatted'      => FormatUtils::currency((float) ($invoice?->amount_paid ?? 0), $currency),
            'amountRefunded'          => $amountRefunded,
            'amountRefundedFormatted' => FormatUtils::currency($amountRefunded, $currency),
            'balanceFormatted'        => FormatUtils::currency((float) ($invoice?->balance_due ?? 0), $currency),
            'balanceIsZero'           => $invoice ? ((float) ($invoice->balance_due ?? 0) <= 0.0) : true,
            'receiptCreatedFormatted' => self::formatDate($receipt->created_at, 'M j, Y g:i A'),
        ]);

        return tssg_works_render_view('public.invoice.invoice-receipt', $viewData);
    }

    // -- Send / Resend

    /**
     * Mark an unsent invoice sent without emailing it, for a
     * caller that delivers the pay link in its own message (the
     * acceptance confirmation carries a deposit's or a setup fee's).
     * The public page resolves either way; sent is what puts the
     * invoice under the overdue reminders and view tracking. Dates
     * are left as set at creation. Anything already past unsent is
     * left alone, so a repeat call changes nothing.
     */
    public static function markSentQuietly(Invoice $invoice): void
    {
        if ($invoice->status !== Invoice::STATUS_UNSENT) {
            return;
        }

        $invoice->status  = Invoice::STATUS_SENT;
        $invoice->sent_at = current_time('mysql');
        $invoice->save();
    }

    /**
     * Send or resend the invoice to the client.
     *
     * Validates readiness, generates or regenerates the
     * public token, advances status, cleans empty rows,
     * logs activity, and dispatches the invoice-sent
     * notification. Resend regenerates the token to
     * invalidate the prior link.
     *
     * An unattended send (cron) has no operator to answer the stale
     * custom due date block, so that gate re-anchors instead.
     *
     * @return array{success: bool, message: string, url?: string}
     */
    public static function send(Invoice $invoice, bool $unattended = false): array
    {
        if (!$invoice->canSend() && !$invoice->canResend()) {
            return ['success' => false, 'message' => 'This invoice cannot be sent in its current status.'];
        }

        // A metered plan's recurring source is a pure template whose
        // quantities are estimates; sending it would bill work that
        // may not have happened. Every bill, the first included, goes
        // out as a counted child. Guarding here covers the page send,
        // bulk send, and the cron alike.
        if (
            $invoice->isRecurring()
            && !$invoice->isRecurringChild()
            && class_exists(ServicePlanService::class)
            && ServicePlanService::meteredPlanForSource($invoice) !== null
        ) {
            return [
                'success' => false,
                'message' => 'This recurring template is never sent. Each bill is generated from completed visits.',
            ];
        }

        if ($invoice->isDraft()) {
            return ['success' => false, 'message' => 'Please link a client before sending.'];
        }

        if (Settings::companyName() === '') {
            return ['success' => false, 'message' => 'Cannot send: your Company Name is empty. Set it in Settings > Company; it appears on this document and its notifications.'];
        }

        $client    = self::resolveClient($invoice->client_id);
        $recipient = self::resolveRecipient($invoice, $client);

        if (!$recipient || empty($recipient->email)) {
            return ['success' => false, 'message' => 'No email address found. Add an email to the contact or client.'];
        }

        self::cleanEmptyLineItems($invoice->id);

        $isResend = $invoice->canResend();

        // First send re-anchors relative due dates to today; a stale
        // custom date blocks instead of silently moving.
        $dueDateNote = '';
        if (!$isResend) {
            $gate = self::refreshDatesForFirstSend($invoice, $unattended);
            if (!$gate['ok']) {
                return ['success' => false, 'message' => $gate['message']];
            }
            $dueDateNote = $gate['note'];
        }

        // Resend invalidates the old link by minting a new token.
        if ($isResend || empty($invoice->public_token)) {
            $invoice->public_token = $invoice->generatePublicToken();
        }

        if (!$isResend) {
            $invoice->status = Invoice::STATUS_SENT;
        } else {
            $invoice->viewed_at = null;
        }

        $invoice->sent_at = current_time('mysql');

        if (!$invoice->save()) {
            return ['success' => false, 'message' => 'Failed to update invoice.'];
        }

        self::startRecurringCycleIfNeeded($invoice, $isResend);

        $action = $isResend
            ? InvoiceActivityLog::ACTION_RESENT
            : InvoiceActivityLog::ACTION_SENT;

        ActivityLog::recordAdmin(
            $invoice,
            $action,
            self::sendDescription($action, $invoice, $recipient, $client) . $dueDateNote,
            ['links' => self::invoiceAndClientLinks($invoice, $client)]
        );

        NotificationService::dispatch(
            slug:      'invoice-sent',
            recipient: $recipient,
            objects:   ['invoice' => $invoice, 'client' => $client],
            extraCtx:  ['payment_link' => $invoice->publicUrl()]
        );

        return [
            'success' => true,
            'message' => ($isResend ? 'Invoice resent.' : 'Invoice sent.') . $dueDateNote,
            'url'     => $invoice->publicUrl(),
        ];
    }

    /**
     * Seed next_generation_date on the first send of a
     * recurring source. Cron picks it up from there.
     */
    private static function startRecurringCycleIfNeeded(Invoice $invoice, bool $isResend): void
    {
        if (
            $isResend
            || !$invoice->isRecurring()
            || !empty($invoice->next_generation_date)
            || empty($invoice->recurring_frequency)
        ) {
            return;
        }

        $nextDate = $invoice->computeNextGenerationDate(current_time('Y-m-d'));
        if ($nextDate) {
            $invoice->next_generation_date = $nextDate;
            $invoice->save();
        }
    }

    private static function sendDescription(
        string $action,
        Invoice $invoice,
        object $recipient,
        ?object $client
    ): string {
        $ref        = $invoice->reference_number ?? $invoice->id;
        $email      = $recipient->email ?? 'client';
        $clientName = $client->title ?? 'unknown client';
        return ucfirst($action) . ' ' . $ref . ' to ' . $email . ' for ' . $clientName;
    }

    // -- Payment Recording

    /**
     * Record a payment against an invoice.
     *
     * Creates a Payment record, updates invoice totals and
     * status, announces payment_recorded (CrmEvents), generates a
     * receipt, logs activity, dispatches notifications, and
     * triggers deposit chain / carry forward resolution where
     * applicable.
     *
     * @param Invoice $invoice The invoice being paid.
     * @param array   $data    Payment data:
     *   - amount:                float   (required)
     *   - method:                string  'stripe' or 'other'
     *   - reference_note:        ?string (check #, etc.)
     *   - paid_at:               ?string datetime
     *   - recorded_by:           ?int    WP user ID (null for a client's own payment)
     *   - stripe_session_id:     ?string
     *   - stripe_payment_intent: ?string
     *   - method_detail:         ?string ("Card ending in 4242")
     * @return array{success: bool, message: string, payment_id?: int, receipt_ref?: string}
     */
    public static function recordPayment(Invoice $invoice, array $data): array
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Invalid payment amount.'];
        }
        if ($amount > (float) ($invoice->balance_due ?? 0) + 0.01) {
            return ['success' => false, 'message' => 'Amount exceeds the balance due.'];
        }

        $payment = self::buildPaymentRecord($invoice, $data, $amount);

        if (!$payment->save()) {
            return ['success' => false, 'message' => 'Failed to save payment record.'];
        }

        self::applyPaymentToInvoice($invoice);

        CrmEvents::paymentRecorded($payment);

        $methodDetail = $data['method_detail'] ?? $data['reference_note'] ?? null;
        $receipt      = self::generateReceipt($payment, $invoice, $methodDetail);

        $client = self::resolveClient($invoice->client_id);
        self::logPaymentActivity($invoice, $payment, $client);
        self::dispatchPaymentNotifications($invoice, $payment, $receipt, $client);
        self::handlePostPaymentChains($invoice);

        $msg = ($invoice->status === Invoice::STATUS_PAID)
            ? 'Payment recorded. Invoice paid in full.'
            : 'Payment recorded. Remaining balance: ' . $invoice->formattedBalance();

        return [
            'success'     => true,
            'message'     => $msg,
            'payment_id'  => $payment->id,
            'receipt_ref' => $receipt->reference_number ?? null,
        ];
    }

    private static function buildPaymentRecord(Invoice $invoice, array $data, float $amount): Payment
    {
        $payment = new Payment();
        $payment->invoice_id            = $invoice->id;
        $payment->type                  = Payment::TYPE_PAYMENT;
        $payment->amount                = $amount;
        $payment->method                = $data['method'] ?? Payment::METHOD_OTHER;
        $payment->status                = Payment::STATUS_COMPLETED;
        $payment->reference_note        = $data['reference_note'] ?? null;
        $payment->paid_at               = $data['paid_at'] ?? current_time('mysql');
        $payment->recorded_by           = $data['recorded_by'] ?? null;
        $payment->stripe_session_id     = $data['stripe_session_id'] ?? null;
        $payment->stripe_payment_intent = $data['stripe_payment_intent'] ?? null;

        return $payment;
    }

    /**
     * Refresh amount_paid + balance_due from the payments
     * ledger, transition status (PAID vs PARTIAL), then save.
     */
    private static function applyPaymentToInvoice(Invoice $invoice): void
    {
        $paymentRepo = new PaymentRepository();

        $invoice->amount_paid = $paymentRepo->sumPayments($invoice->id);
        $invoice->balance_due = CalculationUtils::computeBalance(
            (float) ($invoice->total ?? 0),
            $invoice->amount_paid,
            (float) ($invoice->deposit_applied ?? 0),
            (float) ($invoice->credits_applied ?? 0),
            $paymentRepo->sumReopeningRefunds($invoice->id)
        );

        if ($invoice->balance_due <= 0) {
            $invoice->status  = Invoice::STATUS_PAID;
            $invoice->paid_at = current_time('mysql');
        } else {
            $invoice->status = Invoice::STATUS_PARTIAL;
        }

        $invoice->save();
    }

    private static function logPaymentActivity(
        Invoice $invoice,
        Payment $payment,
        ?object $client
    ): void {
        $ref        = $invoice->reference_number ?? $invoice->id;
        $clientName = $client->title ?? 'unknown client';
        $fmtAmount  = FormatUtils::currency($payment->amount, $invoice->effectiveCurrency());
        $isManual   = ($payment->method === Payment::METHOD_OTHER);
        $meta       = ['links' => self::invoiceAndClientLinks($invoice, $client)];

        if ($invoice->status === Invoice::STATUS_PAID) {
            $logAction = InvoiceActivityLog::ACTION_PAID_IN_FULL;
            $desc      = $ref . ' paid in full. Total: '
                       . $invoice->formattedTotal() . ' for ' . $clientName;
        } else {
            $logAction = $isManual
                ? InvoiceActivityLog::ACTION_PAYMENT_MANUAL
                : InvoiceActivityLog::ACTION_PAYMENT_RECEIVED;
            $methodLabel = $isManual
                ? ($payment->reference_note ?: 'other means')
                : 'Stripe';
            $desc = 'Payment of ' . $fmtAmount . ' received via ' . $methodLabel
                  . '. Balance: ' . $invoice->formattedBalance() . ' for ' . $clientName;
        }

        // An in-person card payment (taken in the field or through
        // Accept Card Payment) carries the staff member who took it,
        // and is logged as theirs rather than as the client's own.
        $recordedBy = (int) ($payment->recorded_by ?? 0);

        if ($recordedBy > 0) {
            ActivityLog::record($invoice, $logAction, $desc, $meta, 'admin', $recordedBy);
        } elseif ($isManual) {
            ActivityLog::recordAdmin($invoice, $logAction, $desc, $meta);
        } else {
            ActivityLog::recordClient($invoice, $logAction, $desc, $client->id ?? null, $meta);
        }
    }

    private static function dispatchPaymentNotifications(
        Invoice $invoice,
        Payment $payment,
        ?Receipt $receipt,
        ?object $client
    ): void {
        if (!$client) {
            return;
        }

        $fmtAmount = FormatUtils::currency($payment->amount, $invoice->effectiveCurrency());
        $isPaid    = $invoice->status === Invoice::STATUS_PAID;
        $admin     = NotificationService::adminRecipient();

        // Admin money notice. A deposit paid in full is announced by
        // the deposit chain (deposit-paid), so the generic notice
        // stands down there to avoid a double.
        if ($admin && !($isPaid && $invoice->isDeposit())) {
            NotificationService::dispatch(
                slug:      $isPaid ? 'invoice-paid' : 'invoice-partial-payment',
                recipient: $admin,
                objects:   ['invoice' => $invoice, 'client' => $client],
                extraCtx:  [
                    'payment_amount' => $fmtAmount,
                    'payment_method' => $payment->methodLabel(),
                ]
            );
        }

        if (!$receipt) {
            return;
        }

        $recipient = self::resolveRecipient($invoice, $client);
        if (!$recipient) {
            return;
        }

        NotificationService::dispatch(
            slug:      'invoice-payment-receipt',
            recipient: $recipient,
            objects:   ['invoice' => $invoice, 'client' => $client],
            extraCtx:  [
                'payment_amount' => $fmtAmount,
                'payment_method' => $payment->methodLabel(),
                'receipt_link'   => $receipt->publicUrl(),
                'receipt_number' => $receipt->reference_number,
            ]
        );
    }

    /**
     * Cascade effects of a fully-paid invoice: apply to
     * deposit parent if applicable, and resolve carry
     * forward source when this was a recurring generation.
     */
    private static function handlePostPaymentChains(Invoice $invoice): void
    {
        if ($invoice->status !== Invoice::STATUS_PAID) {
            return;
        }

        if ($invoice->isDeposit() && $invoice->parent_invoice_id) {
            InvoiceCreationService::applyDepositToParent($invoice);
        }

        if ($invoice->recurring_source_id && class_exists(InvoiceRecurringService::class)) {
            InvoiceRecurringService::resolveCarryForwardPayment($invoice);
        }
    }

    // -- Receipt Generation

    /**
     * Generate a receipt for a completed payment or refund.
     */
    public static function generateReceipt(
        Payment $payment,
        Invoice $invoice,
        ?string $methodDetail = null
    ): ?Receipt {
        $receipt = new Receipt();
        $receipt->payment_id        = $payment->id;
        $receipt->invoice_id        = $invoice->id;
        $receipt->amount            = abs((float) $payment->amount);
        $receipt->method            = $payment->method;
        $receipt->method_detail     = $methodDetail;
        $receipt->remaining_balance = max((float) ($invoice->balance_due ?? 0), 0);

        if (!$receipt->save()) {
            Log::debug('[InvoiceService] Failed to generate receipt for payment ' . $payment->id);
            return null;
        }

        self::logReceiptGeneration($receipt, $payment, $invoice);

        return $receipt;
    }

    private static function logReceiptGeneration(
        Receipt $receipt,
        Payment $payment,
        Invoice $invoice
    ): void {
        $client = self::resolveClient($invoice->client_id);
        $amount = FormatUtils::currency(
            abs((float) $receipt->amount),
            $invoice->effectiveCurrency()
        );

        $links   = self::invoiceAndClientLinks($invoice, $client);
        $links[] = ActivityLog::link(
            'receipt',
            $receipt->id,
            $receipt->reference_number,
            ['url' => $receipt->publicUrl()]
        );

        $label = $payment->type === Payment::TYPE_REFUND ? 'Refund receipt' : 'Receipt';

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_RECEIPT_GENERATED,
            $label . ' ' . $receipt->reference_number . ' generated (' . $amount . ')',
            ['links' => $links]
        );
    }

    // -- Totals

    /**
     * Recompute invoice totals from line items via the
     * shared CalculationUtils. Called after line item
     * changes and before send.
     */
    public static function recomputeTotals(Invoice $invoice): void
    {
        $repo  = new InvoiceLineItemRepository();
        $items = $invoice->id ? $repo->findByInvoice($invoice->id) : [];

        $totals = CalculationUtils::computeDocumentTotals(
            lineItems:         $items,
            discountAmount:    (float) ($invoice->discount_amount ?? 0),
            discountIsPercent: (bool) ($invoice->discount_is_percent ?? false),
            taxRate:           Settings::bool(SettingKeys::TAX_ENABLED, true) ? (float) ($invoice->tax_rate ?? 0) : 0,
            amountPaid:        (float) ($invoice->amount_paid ?? 0),
            depositApplied:    (float) ($invoice->deposit_applied ?? 0),
            creditsApplied:    (float) ($invoice->credits_applied ?? 0),
            amountRefunded:    $invoice->id ? Payment::sumReopeningRefunds((int) $invoice->id) : 0.0
        );

        $invoice->subtotal    = $totals['subtotal'];
        $invoice->tax_amount  = $totals['tax_amount'];
        $invoice->total       = $totals['total'];
        $invoice->balance_due = $totals['balance_due'];

        $invoice->save();

        // A deposit's total feeds the parent's allocation, so any
        // recompute on a deposit resyncs the parent.
        if ($invoice->isDeposit() && $invoice->parent_invoice_id) {
            $parent = Invoice::find((int) $invoice->parent_invoice_id);
            if ($parent) {
                InvoiceCreationService::syncParentDepositAllocation($parent);
            }
        }
    }

    // -- Duplication

    /**
     * Duplicate an invoice for re-billing.
     *
     * Clones line items (skipping carry-forward), tax /
     * discount / terms, currency, and recurring config. Does
     * NOT clone: client, status, dates, payments, public
     * token, reference number, deposit, service link, or
     * activity. New record starts as UNSENT draft.
     *
     * @return array{
     *     invoice: Invoice,
     *     cloned: int,
     *     edit_url: string,
     *     message: string,
     * }
     *
     * @throws \RuntimeException when persistence fails.
     */
    public static function duplicate(Invoice $source): array
    {
        $clone = new Invoice();

        $clone->tax_rate = $source->tax_rate;

        // A manual discount is the owner's own decision and carries
        // over. One that came from a promo code does not: the code is
        // deliberately left behind, so copying its value would hand out
        // the discount again without spending a use, and every max_uses
        // and expiry could be bypassed by pressing Duplicate. Re-apply
        // the code on the copy to take it properly.
        if (empty(trim((string) ($source->discount_code ?? '')))) {
            $clone->discount_amount     = $source->discount_amount;
            $clone->discount_is_percent = $source->discount_is_percent;
        }

        $clone->currency            = $source->currency;
        $clone->terms_override      = $source->terms_override;
        $clone->stipulations        = $source->stipulations;

        if ($source->isRecurring()) {
            $clone->is_recurring        = 1;
            $clone->recurring_frequency = $source->recurring_frequency;
        }

        $clone->title       = ($source->title ?? 'Untitled') . ' (Copy)';
        $clone->status      = Invoice::STATUS_UNSENT;
        $clone->draft       = 1;
        $clone->issue_date  = current_time('Y-m-d');
        $clone->prepared_by = get_current_user_id();

        if (!$clone->save()) {
            throw new \RuntimeException('Failed to create duplicate.');
        }

        $cloned = self::cloneLineItems($source, $clone);

        self::recomputeTotals($clone);
        $clone = Invoice::find($clone->id);

        self::logDuplication($source, $clone);

        return [
            'invoice'  => $clone,
            'cloned'   => $cloned,
            'edit_url' => admin_url('admin.php?page=tssg-invoice-edit&id=' . $clone->id),
            'message'  => 'Invoice duplicated (' . $cloned . ' line items cloned).',
        ];
    }

    /**
     * Copy non-carry-forward line items from source onto
     * clone. Returns the number of items cloned.
     */
    private static function cloneLineItems(Invoice $source, Invoice $clone): int
    {
        $repo  = new InvoiceLineItemRepository();
        $items = $repo->findByInvoice($source->id);
        $count = 0;

        foreach ($items as $item) {
            if ($item->is_carry_forward) {
                continue;
            }

            $new = new InvoiceLineItem($item->toArray());
            $new->id                 = null;
            $new->invoice_id         = $clone->id;
            $new->source_proposal_id = null;
            $new->created_at         = null;
            $new->updated_at         = null;
            $new->deleted_at         = null;

            if ($new->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Write 'duplicated' activity log entries on both source
     * and clone, linking each direction.
     */
    private static function logDuplication(Invoice $source, Invoice $clone): void
    {
        $client    = $source->client_id ? AbstractClient::resolveById($source->client_id) : null;
        $sourceRef = $source->reference_number ?? $source->id;
        $cloneRef  = $clone->reference_number ?? $clone->id;

        if ($source->client_id) {
            ActivityLog::recordAdmin(
                $source,
                InvoiceActivityLog::ACTION_DUPLICATED,
                'Duplicated ' . $sourceRef . ' to ' . $cloneRef
                    . ' for ' . ($client->title ?? 'unknown client'),
                ['links' => self::invoiceAndClientLinks($source, $client)]
            );
        }

        ActivityLog::recordAdmin(
            $clone,
            InvoiceActivityLog::ACTION_DUPLICATED,
            'Duplicated from ' . $sourceRef,
            ['links' => self::invoiceAndClientLinks($clone, $client)]
        );
    }

    // -- Link helpers

    /**
     * Build invoice + client link pair for activity log meta.
     */
    public static function invoiceAndClientLinks(Invoice $invoice, ?object $client): array
    {
        $links = [
            ActivityLog::link(
                'invoice',
                $invoice->id,
                $invoice->reference_number ?? (string) $invoice->id
            ),
        ];

        if ($client && $client->id) {
            $links[] = ActivityLog::link(
                'client',
                $client->id,
                $client->title ?? 'Unknown',
                ['client_type' => $client->type ?? 'residential']
            );
        }

        return $links;
    }

    // -- Notification gates

    /**
     * Gate for invoice-pastdue. Returns true when the
     * invoice is still in a status that warrants chasing
     * payment. Defensive backstop -- the reconciler already
     * drops pending escalations when status flips, but a
     * payment that lands between read and write is caught
     * here.
     */
    public static function stillUnpaid(object $recipient, array $context): bool
    {
        $id = (int) ($context['invoice_id'] ?? 0);
        if ($id === 0) {
            return false;
        }

        $invoice = Invoice::find($id);
        if (!$invoice) {
            return false;
        }

        return in_array((string) $invoice->status, [
            Invoice::STATUS_SENT,
            Invoice::STATUS_VIEWED,
            Invoice::STATUS_PARTIAL,
        ], true);
    }

    // -- Resolution helpers

    /**
     * Find a client by ID via the safe type-aware lookup.
     */
    public static function resolveClient(?int $clientId)
    {
        return AbstractClient::resolveById($clientId);
    }

    /**
     * Resolve the notification recipient for an invoice.
     * Cascade: selected contact > primary contact > client.
     */
    public static function resolveRecipient(Invoice $invoice, ?object $client): ?object
    {
        return RecipientResolver::forContact($client, $invoice->contact_id);
    }

    /**
     * Look up card detail string ("Visa ending in 4242") from
     * the most recent Stripe receipt on this invoice.
     */
    public static function resolveStripeCardDetail(int $invoiceId): ?string
    {
        $receiptRepo = new ReceiptRepository();
        foreach ($receiptRepo->findByInvoice($invoiceId) as $receipt) {
            if ($receipt->isStripe() && !empty($receipt->method_detail)) {
                return $receipt->method_detail;
            }
        }
        return null;
    }

    // -- Helpers

    /**
     * Remove blank rows created by the add button so they
     * don't appear on the sent document.
     */
    public static function cleanEmptyLineItems(int $invoiceId): void
    {
        foreach (InvoiceLineItem::findByInvoice($invoiceId) as $item) {
            if ($item->isBlank()) {
                $item->forceDelete();
            }
        }
    }

    /**
     * Re-anchor relative due dates to the send date on the first
     * send.
     *
     * An invoice can sit unsent past the due date computed at
     * creation. Relative presets (receipt, net 7/14/30/60) restate
     * intent from the send date: issue_date rolls to today and
     * due_date recomputes from the preset. A custom or preset-less
     * due date is the operator's explicit choice, so a past value
     * blocks the send instead of silently moving. Unattended sends
     * have nobody to answer that block, so the custom date re-anchors
     * instead: the original issue-to-due span restates itself from
     * today.
     *
     * @return array{ok: bool, message?: string, note: string}
     */
    private static function refreshDatesForFirstSend(Invoice $invoice, bool $unattended = false): array
    {
        $today  = current_time('Y-m-d');
        $preset = (string) ($invoice->due_date_preset ?? '');

        if (in_array($preset, ['receipt', '7', '14', '30', '60'], true)) {
            $newDue  = InvoiceCreationService::computeDueDate($today, $preset);
            $changed = $newDue !== null && $newDue !== $invoice->due_date;

            $invoice->issue_date = $today;
            if ($newDue !== null) {
                $invoice->due_date = $newDue;
            }

            return [
                'ok'   => true,
                'note' => $changed
                    ? ' Due date updated to ' . FormatUtils::date($invoice->due_date) . '.'
                    : '',
            ];
        }

        if (!empty($invoice->due_date) && $invoice->due_date < $today) {
            if ($unattended) {
                $spanDays = 0;
                if (!empty($invoice->issue_date) && $invoice->issue_date < $invoice->due_date) {
                    $spanDays = (int) round(
                        (strtotime($invoice->due_date) - strtotime($invoice->issue_date)) / DAY_IN_SECONDS
                    );
                }

                $invoice->issue_date = $today;
                $invoice->due_date   = gmdate('Y-m-d', strtotime($today . ' +' . $spanDays . ' days'));

                return [
                    'ok'   => true,
                    'note' => ' Due date updated to ' . FormatUtils::date($invoice->due_date) . '.',
                ];
            }

            return [
                'ok'      => false,
                'message' => 'The due date (' . FormatUtils::date($invoice->due_date)
                    . ') is in the past. Update it before sending.',
                'note'    => '',
            ];
        }

        return ['ok' => true, 'note' => ''];
    }

    // -- View helpers

    /**
     * Company branding block shared by both render methods.
     */
    private static function companyViewData(): array
    {
        return [
            'companyName'    => Settings::companyName(),
            'companyLogo'    => Settings::string(SettingKeys::COMPANY_LOGO_URL),
            'companyPhone'   => Settings::string(SettingKeys::COMPANY_PHONE),
            'companyAddress' => Settings::companyAddress(),
            'thankYou'       => Settings::string(SettingKeys::THANK_YOU_NOTE, ''),
        ];
    }

    /**
     * Pre-format line item rows so the blade can iterate
     * without invoking format helpers.
     */
    private static function buildLineItemRows(array $items, string $currency): array
    {
        $rows = [];
        foreach ($items as $item) {
            $useQtyRate = (bool) ($item->use_quantity_rate ?? false);

            $rows[] = [
                'title'           => (string) ($item->title ?? ''),
                'description'     => (string) ($item->description ?? ''),
                'qtyDisplay'      => $useQtyRate
                    ? number_format((float) $item->quantity, 2)
                    : '',
                'rateFormatted'   => $useQtyRate
                    ? FormatUtils::currency((float) ($item->rate ?? 0), $currency)
                    : '',
                'amountFormatted' => FormatUtils::currency((float) ($item->amount ?? 0), $currency),
            ];
        }
        return $rows;
    }

    /**
     * Name on the authorization line of a client-facing document.
     *
     * Override only. An account that never filled in My Profile has
     * no name a client was ever shown, and the caller already falls
     * back to the company legal name on an empty string.
     */
    private static function preparedByName(?int $userId): string
    {
        return $userId ? UserSettings::displayNameOverride((int) $userId) : '';
    }

    private static function formatDate(?string $value, string $format): string
    {
        return $value ? FormatUtils::date($value, $format) : '';
    }

    private static function discountPercentDisplay(Invoice $invoice): string
    {
        if (!(bool) ($invoice->discount_is_percent ?? false)) {
            return '';
        }
        return ' (' . number_format((float) ($invoice->discount_amount ?? 0), 0) . '%)';
    }

    /**
     * Deposit row label for the document. Names the deposit when
     * there is exactly one live one; multiples collapse to the
     * plain label (the related panel lists them individually).
     */
    private static function depositRowLabel(Invoice $invoice): string
    {
        $live = array_values(array_filter(
            Invoice::findDepositsForParent((int) $invoice->id),
            fn($d) => !in_array($d->status, [
                Invoice::STATUS_CANCELLED,
                Invoice::STATUS_SUPERSEDED,
                Invoice::STATUS_REFUNDED,
            ], true)
        ));

        if (count($live) === 1) {
            $ref = $live[0]->reference_number ?? ('#' . $live[0]->id);
            return 'Deposit (' . $ref . ')';
        }

        return 'Deposit';
    }
}

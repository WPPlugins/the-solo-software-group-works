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
use TSSG\Works\Crm\Repository\InvoiceRepository;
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
use TSSG\Works\Utils\Lock;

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
        $contact  = Contact::ofClient($invoice->contact_id, $invoice->client_id);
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
            'lineItemRows'              => self::buildLineItemRows($items, $currency, DocumentTax::lineNotes($invoice, $items)),
            'terms'                     => $invoice->resolvedTerms(),
            'preparedByName'            => self::preparedByName($invoice->prepared_by),
            'issueDateLong'             => self::formatDate($invoice->issue_date, 'F j, Y'),
            'dueDateLong'               => self::formatDate($invoice->due_date, 'F j, Y'),
            'subtotalFormatted'         => FormatUtils::currency((float) ($invoice->subtotal ?? 0), $currency),
            'discountAmountFormatted'   => FormatUtils::currency($discountEffective, $currency),
            'discountPercentDisplay'    => self::discountPercentDisplay($invoice),
            'taxRatePercent'            => DocumentTax::plain($invoice->tax_rate ?? 0),
            'taxAmountFormatted'        => FormatUtils::currency((float) ($invoice->tax_amount ?? 0), $currency),
            'totalFormatted'            => FormatUtils::currency((float) ($invoice->total ?? 0), $currency),
            'depositAppliedFormatted'   => FormatUtils::currency((float) ($invoice->deposit_applied ?? 0), $currency),
            'depositRowLabel'           => self::depositRowLabel($invoice),
            'carriedForwardFormatted'   => FormatUtils::currency((float) ($invoice->carried_forward ?? 0), $currency),
            'carriedIntoRef'            => $invoice->carriedIntoReference(),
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
     * The closing row then states what the client is holding from
     * this invoice: its credit on account (CreditOnAccountService), plus
     * the credit notes it became that are still the client's to use or
     * have refunded. A credit applied elsewhere or refunded has left,
     * so the row drops it and the annotation says where it went, rather
     * than going on showing money the client no longer holds.
     *
     * @return array<string, mixed>
     */
    public static function creditRowData(Invoice $invoice, string $currency): array
    {
        $credited     = 0.0;
        $holding      = 0.0;
        $dispositions = [];
        $drawn        = [];

        foreach ($invoice->id ? CreditNote::findReductions((int) $invoice->id) : [] as $credit) {
            $credited       = round($credited + (float) $credit->amount, 2);
            $dispositions[] = $credit->reference_number . ': ' . $credit->dispositionLine();
            $holding       += $credit->isAvailable() ? (float) $credit->amount : 0.0;
        }

        foreach (CreditOnAccountService::drawnCredits($invoice) as $credit) {
            $drawn[]  = $credit->reference_number . ' (' . FormatUtils::currency((float) $credit->amount, $currency) . '): ' . $credit->dispositionLine();
            $holding += $credit->isAvailable() ? (float) $credit->amount : 0.0;
        }

        $obligation = round((float) ($invoice->total ?? 0) - $credited, 2);
        $onAccount  = round($holding + CreditOnAccountService::onAccount($invoice), 2);

        return [
            'showRevisedTotal'         => $credited > 0.01,
            'revisedTotalFormatted'    => FormatUtils::currency($obligation, $currency),
            'creditedFormatted'        => FormatUtils::currency($credited, $currency),
            'creditDisposition'        => implode(' ', $dispositions),
            'showCreditOnAccount'      => $onAccount > 0.01,
            'creditOnAccountFormatted' => FormatUtils::currency($onAccount, $currency),
            'drawnDisposition'         => implode(' ', $drawn),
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
     * Issue an unsent invoice as it is dated, with no email: for an
     * invoice the client already has (handed over, posted, brought in
     * from the books of an earlier system). send() restates a relative
     * due date from today and refuses a custom one that has passed,
     * since a message is about to carry it; nothing goes out here, so
     * the issue and due dates stand as entered and the invoice is owed
     * from its own date. Everything else a first send does is done:
     * empty lines cleared, a Previous Balance line trued up, the link
     * minted, a recurring source's cycle begun, deposits and credits
     * settled. The link works for a business that shares it itself.
     *
     * markSentQuietly() is the other quiet path and is not this one:
     * it serves a caller that delivers the link in its own message and
     * does none of a first send's work.
     *
     * @return array{success: bool, message: string, url?: string}
     */
    public static function markSent(Invoice $invoice): array
    {
        if ($invoice->isDraft()) {
            return ['success' => false, 'message' => 'Please link a client first.'];
        }

        if (!$invoice->canSend()) {
            return ['success' => false, 'message' => 'Only an invoice that has not been sent can be marked as sent.'];
        }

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

        if (Settings::companyName() === '') {
            return ['success' => false, 'message' => 'Your Company Name is empty. Set it in Settings > Company; it appears on this document.'];
        }

        self::cleanEmptyLineItems($invoice->id);
        InvoiceCarryForward::trueUp($invoice);

        if (empty($invoice->issue_date)) {
            $invoice->issue_date = current_time('Y-m-d');
        }

        // A due date its preset never worked out follows the issue
        // date; one that was entered stands.
        if (empty($invoice->due_date)) {
            $due = InvoiceCreationService::computeDueDate((string) $invoice->issue_date, (string) ($invoice->due_date_preset ?? ''));
            if ($due !== null) {
                $invoice->due_date = $due;
            }
        }

        if (empty($invoice->public_token)) {
            $invoice->public_token = $invoice->generatePublicToken();
        }

        $invoice->status  = Invoice::STATUS_SENT;
        $invoice->sent_at = current_time('mysql');

        if (!$invoice->save()) {
            return ['success' => false, 'message' => 'Failed to update invoice.'];
        }

        self::startRecurringCycleIfNeeded($invoice, false);

        $client = self::resolveClient($invoice->client_id);

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_MARKED_SENT,
            'Marked ' . ($invoice->reference_number ?? $invoice->id) . ' as sent for ' . ($client->title ?? 'unknown client')
                . ', dated ' . FormatUtils::date((string) $invoice->issue_date) . '; no email went out',
            ['links' => self::invoiceAndClientLinks($invoice, $client)]
        );

        // As a first send does, after its own line so the timeline
        // reads in order.
        if (Invoice::findDepositsForParent((int) $invoice->id) !== []) {
            InvoiceCreationService::syncParentDepositAllocation($invoice);
        }
        self::settleCoveredByCredits($invoice, $client);

        return [
            'success' => true,
            'message' => 'Marked as sent. No email went out.',
            'url'     => $invoice->publicUrl(),
        ];
    }

    /**
     * What the Mark as Sent confirm asks, with the invoice's own date
     * in it, and the one consequence that does reach the client: an
     * overdue reminder, where reminders are on and the due date has
     * passed while a balance stands.
     */
    public static function markSentQuestion(Invoice $invoice): string
    {
        $issued = empty($invoice->issue_date) ? current_time('Y-m-d') : (string) $invoice->issue_date;
        $ask    = 'Mark ' . ($invoice->reference_number ?: 'this invoice') . ' as sent without emailing it? It is issued as dated, '
            . FormatUtils::date($issued) . ', and is owed from then. The client gets no message; the link still works if you share it yourself.';

        // A held invoice reminds nobody, so the sentence is left out.
        $reminds = !$invoice->isChaseHeld()
            && Settings::bool(SettingKeys::OVERDUE_REMINDER_ENABLED, false)
            && !empty($invoice->due_date)
            && (string) $invoice->due_date < current_time('Y-m-d')
            && (float) ($invoice->balance_due ?? 0) > 0.004;

        return $reminds
            ? $ask . ' Overdue reminders are on and its due date has passed, so the client is reminded unless its payment is recorded next.'
            : $ask;
    }

    // -- Cancel

    /**
     * Cancel an invoice that was sent and has nothing on it: one
     * raised in error, or for work that never went ahead. The status
     * the model already had for it (cancelled) with the day, through
     * the invoice's own save, so what follows a status follows this
     * one: InvoiceVoided goes out and the ledger reverses its entry,
     * the reminders stop, a balance it carried goes back, and every
     * list of what is owed and every report leaves it out. A promo
     * code's use is returned, and a deposit request takes its amount
     * off the invoice it was for.
     *
     * Nothing brings a cancelled invoice back, so cancelRefusal()
     * keeps it to an invoice that leaves nothing behind.
     *
     * @return array{success: bool, message: string}
     */
    public static function cancel(Invoice $invoice): array
    {
        $refusal = self::cancelRefusal($invoice);
        if ($refusal !== null) {
            return ['success' => false, 'message' => $refusal];
        }

        $invoice->status       = Invoice::STATUS_CANCELLED;
        $invoice->cancelled_at = current_time('mysql');

        if (!$invoice->save()) {
            return ['success' => false, 'message' => 'Failed to update invoice.'];
        }

        // Promo codes are a paid module; the free build ships this
        // service without PromoCodeService.
        if (class_exists(PromoCodeService::class)) {
            PromoCodeService::returnUsage($invoice);
        }

        // deposit_applied counts live deposits only.
        if ($invoice->isDeposit() && !empty($invoice->parent_invoice_id)) {
            $parent = Invoice::find((int) $invoice->parent_invoice_id);
            if ($parent instanceof Invoice && !$parent->isDeleted()) {
                InvoiceCreationService::syncParentDepositAllocation($parent);
            }
        }

        $client = self::resolveClient($invoice->client_id);

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_CANCELLED,
            'Cancelled ' . self::referenceOf($invoice) . ' for ' . ($client->title ?? 'unknown client')
                . ': it had been sent and nothing was paid on it',
            ['links' => self::invoiceAndClientLinks($invoice, $client)]
        );

        return ['success' => true, 'message' => 'Invoice cancelled.'];
    }

    /**
     * Why an invoice cannot be cancelled, in a sentence that says
     * what to do in its place; null when it can. Anything that would
     * be left pointing at a cancelled invoice refuses it: money, a
     * deposit, a credit, a balance carried either way, the invoices
     * it replaced, a schedule it still bills on.
     */
    public static function cancelRefusal(Invoice $invoice): ?string
    {
        $ref = self::referenceOf($invoice);

        if ($invoice->isDraft() || $invoice->status === Invoice::STATUS_UNSENT) {
            return $ref . ' has not been sent. Move it to the trash instead.';
        }

        if ($invoice->status === Invoice::STATUS_CANCELLED) {
            return $ref . ' is already cancelled.';
        }

        if (in_array($invoice->status, [Invoice::STATUS_SUPERSEDED, Invoice::STATUS_REFUNDED], true)) {
            return $ref . ' is ' . strtolower($invoice->statusLabel()) . ' and cannot be cancelled.';
        }

        if ((float) ($invoice->amount_paid ?? 0) > 0.004) {
            return $invoice->isDeposit()
                ? $ref . ' is a deposit that has been paid. Refund it instead: the refund returns the money and takes the deposit off the invoice it was for.'
                : $ref . ' has a payment on it. Refund the payment, or issue a credit note for what is left.';
        }

        foreach (Invoice::findDepositsForParent((int) $invoice->id) as $deposit) {
            if (!in_array($deposit->status, Invoice::DEAD_STATUSES, true)) {
                return self::referenceOf($deposit) . ' is a deposit for ' . $ref
                    . '. Cancel the deposit first if nothing was paid on it, or refund it if it was.';
            }
        }

        if ((float) ($invoice->credits_applied ?? 0) > 0.004) {
            return 'A credit of ' . FormatUtils::currency((float) $invoice->credits_applied, $invoice->effectiveCurrency())
                . ' is applied to ' . $ref . '. Issue a credit note for what is left instead, so the credit already used stays accounted for.';
        }

        $carried = InvoiceCarryForward::deleteRefusal($invoice);
        if ($carried !== null) {
            return $carried;
        }

        $repo = new InvoiceRepository();

        foreach ($repo->idsCarriedInto((int) $invoice->id) as $earlierId) {
            $earlier = Invoice::find($earlierId);
            if ($earlier instanceof Invoice && !$earlier->isDeleted()) {
                return $ref . ' carries the balance of ' . self::referenceOf($earlier)
                    . '. Remove its Previous Balance line first, so that balance goes back to the invoice it came from.';
            }
        }

        if (($repo->originalsByConsolidated([(int) $invoice->id])[(int) $invoice->id] ?? []) !== []) {
            return $ref . ' replaced the invoices consolidated into it. Cancelling it would leave what they billed owed nowhere; issue a credit note instead.';
        }

        if ($invoice->canGenerate() && !$invoice->isRecurringChild()) {
            return $ref . ' bills on a schedule. Turn recurring off first, then cancel it.';
        }

        // Settled with no payment of its own and nothing above standing on it.
        if ($invoice->status === Invoice::STATUS_PAID) {
            return $ref . ' is paid and cannot be cancelled.';
        }

        return null;
    }

    /**
     * What the Cancel Invoice confirm asks: what the invoice is, what
     * cancelling does to it, and that nothing brings it back.
     */
    public static function cancelQuestion(Invoice $invoice): string
    {
        $client = self::resolveClient($invoice->client_id);
        $ask    = 'Cancel ' . self::referenceOf($invoice) . ', '
            . FormatUtils::currency((float) ($invoice->total ?? 0), $invoice->effectiveCurrency())
            . ' to ' . ($client->title ?? 'its client') . '? It was sent and nothing has been paid on it. '
            . 'It closes as Cancelled: it leaves what the client owes and every report, and its reminders stop. '
            . 'The client gets no message and can no longer pay it from its link.';

        if (trim((string) ($invoice->discount_code ?? '')) !== '' && class_exists(PromoCodeService::class)) {
            $ask .= ' The promo code on it gets its use back.';
        }

        return $ask . ' This cannot be undone. To bill it again, duplicate it.';
    }

    /** INV-000012, or a plain name for an invoice that has no reference yet. */
    private static function referenceOf(Invoice $invoice): string
    {
        $reference = trim((string) ($invoice->reference_number ?? ''));

        return $reference !== '' ? $reference : 'This invoice';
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

        // A Previous Balance line states what the invoice it carries
        // owes as this one goes out (InvoiceCarryForward).
        if (!$isResend) {
            InvoiceCarryForward::trueUp($invoice);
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

        // A deposit paid in full before its invoice went out leaves the
        // invoice owing nothing the moment it is sent, so the deposit
        // sync settles it now, after the Sent line, so the timeline
        // reads in order (INVOICES.md, Deposit Chain).
        if (!$isResend && Invoice::findDepositsForParent((int) $invoice->id) !== []) {
            InvoiceCreationService::syncParentDepositAllocation($invoice);
        }

        // So do credits taken while it was unsent: a generated invoice
        // whose auto-applied credits come to its total
        // (BILLING_WORKFLOW.md, Credits).
        if (!$isResend) {
            self::settleCoveredByCredits($invoice, $client);
        }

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
     * Settle an invoice that owes nothing as it first goes out because
     * the credits on it cover it. CreditNoteService::apply() settles
     * one a credit is applied to by hand; the generator's credits go
     * on while the invoice is unsent and leave the status alone, so it
     * is settled here, after the Sent line.
     */
    private static function settleCoveredByCredits(Invoice $invoice, ?object $client): void
    {
        if ($invoice->status !== Invoice::STATUS_SENT
            || (float) ($invoice->credits_applied ?? 0) <= 0
            || (float) ($invoice->balance_due ?? 0) > 0
            || !$invoice->allLiveDepositsPaid()
        ) {
            return;
        }

        $invoice->status  = Invoice::STATUS_PAID;
        $invoice->paid_at = current_time('mysql');

        if (!$invoice->save()) {
            return;
        }

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_PAID_IN_FULL,
            'Paid in full: credits cover the balance',
            ['links' => self::invoiceAndClientLinks($invoice, $client)]
        );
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
     *   - allow_beyond_balance:  ?bool   a Stripe settlement only: the
     *                            client has already sent the money, so
     *                            the excess is credit on account
     *                            (INVOICES.md, Stripe Integration)
     * @return array{success: bool, message: string, payment_id?: int, receipt_ref?: string}
     */
    public static function recordPayment(Invoice $invoice, array $data): array
    {
        // One payment on an invoice at a time, checked against the
        // balance as it stands: two of one payment at once, a double
        // press or two people, each read the same balance and both were
        // recorded (pass 5 of the security review).
        $lock = 'invoice_payment_' . (int) $invoice->id;
        if (!Lock::acquire($lock, 60, 15)) {
            return ['success' => false, 'message' => 'Another payment on this invoice is being recorded. Try again in a moment.'];
        }

        try {
            return self::recordPaymentHeld(Invoice::find((int) $invoice->id) ?? $invoice, $data);
        } finally {
            Lock::release($lock);
        }
    }

    /** recordPayment(), under its lock. */
    private static function recordPaymentHeld(Invoice $invoice, array $data): array
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Invalid payment amount.'];
        }
        if (empty($data['allow_beyond_balance']) && $amount > (float) ($invoice->balance_due ?? 0) + 0.01) {
            return ['success' => false, 'message' => 'Amount exceeds the balance due.'];
        }

        $payment = self::buildPaymentRecord($invoice, $data, $amount);

        if (!$payment->save()) {
            return ['success' => false, 'message' => 'Failed to save payment record.'];
        }

        self::applyPaymentToInvoice($invoice);

        // Money beyond the balance is counted toward the total before a
        // goodwill credit is: the goodwill it displaces goes back on
        // the account, as goodwill, and only what is then left over is
        // credit on account (CREDIT_NOTES.md, Two kinds of credit).
        if (!empty($data['allow_beyond_balance']) && class_exists(CreditNoteService::class)) {
            $invoice = CreditNoteService::releaseGoodwill($invoice);
        }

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
     * ledger, transition status (PAID vs PARTIAL), then save. A dead
     * invoice (superseded, cancelled) keeps its status: a payment never
     * brings one back (INVOICES.md, Stripe Integration).
     */
    private static function applyPaymentToInvoice(Invoice $invoice): void
    {
        $paymentRepo = new PaymentRepository();

        $invoice->amount_paid = $paymentRepo->sumPayments($invoice->id);
        $invoice->balance_due = round(CalculationUtils::computeBalance(
            (float) ($invoice->total ?? 0),
            $invoice->amount_paid,
            (float) ($invoice->deposit_applied ?? 0),
            (float) ($invoice->credits_applied ?? 0),
            $paymentRepo->sumReopeningRefunds($invoice->id),
            (float) ($invoice->carried_forward ?? 0)
        ) + CreditOnAccountService::unbacked($invoice), 2);

        if (!in_array($invoice->status, [Invoice::STATUS_SUPERSEDED, Invoice::STATUS_CANCELLED], true)) {
            if ($invoice->balance_due <= 0) {
                $invoice->status  = Invoice::STATUS_PAID;
                $invoice->paid_at = current_time('mysql');
            } else {
                $invoice->status = Invoice::STATUS_PARTIAL;
            }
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
     * deposit parent if applicable. The invoices whose balance it
     * carried hear of it from Invoice::save(), which says so however
     * the invoice was settled.
     */
    private static function handlePostPaymentChains(Invoice $invoice): void
    {
        if ($invoice->status !== Invoice::STATUS_PAID) {
            return;
        }

        if ($invoice->isDeposit() && $invoice->parent_invoice_id) {
            InvoiceCreationService::applyDepositToParent($invoice);
        }
    }

    // -- Receipt Generation

    /**
     * Generate a receipt for a completed payment or refund. $amount
     * stands in for the row's own when one receipt covers a refund
     * written as two rows.
     */
    public static function generateReceipt(
        Payment $payment,
        Invoice $invoice,
        ?string $methodDetail = null,
        ?float $amount = null
    ): ?Receipt {
        $receipt = new Receipt();
        $receipt->payment_id        = $payment->id;
        $receipt->invoice_id        = $invoice->id;
        $receipt->amount            = $amount ?? abs((float) $payment->amount);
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

        // A draft takes up its named rate's percentage of today
        // before the totals are computed at it.
        DocumentTax::follow($invoice);

        // The discount of an invoice that carries a balance is on its
        // own lines (InvoiceCarryForward::keepDiscountOnOwnLines()).
        $lines = DocumentTax::lines($items);
        InvoiceCarryForward::keepDiscountOnOwnLines($invoice, $lines);

        $totals = CalculationUtils::computeDocumentTotals(
            lineItems:         $lines,
            discountAmount:    (float) ($invoice->discount_amount ?? 0),
            discountIsPercent: (bool) ($invoice->discount_is_percent ?? false),
            taxRate:           DocumentTax::rateOf($invoice),
            amountPaid:        (float) ($invoice->amount_paid ?? 0),
            depositApplied:    (float) ($invoice->deposit_applied ?? 0),
            creditsApplied:    (float) ($invoice->credits_applied ?? 0),
            amountRefunded:    $invoice->id ? Payment::sumReopeningRefunds((int) $invoice->id) : 0.0,
            carriedForward:    (float) ($invoice->carried_forward ?? 0)
        );

        // Each line takes its rate, the amount it was taxed on and
        // its share of the tax before the invoice is written, so the
        // event that save raises reads lines that sum to it.
        DocumentTax::settle($invoice, $items, $totals['lines']);

        $invoice->subtotal    = $totals['subtotal'];
        $invoice->tax_amount  = $totals['tax_amount'];
        $invoice->total       = $totals['total'];
        $invoice->balance_due = round($totals['balance_due'] + CreditOnAccountService::unbacked($invoice), 2);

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

        $clone->tax_rate     = $source->tax_rate;
        $clone->tax_rate_ref = $source->tax_rate_ref;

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
            $new->copyTaxFrom($item);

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

        // A reminder queued before a hold never leaves.
        if ($invoice->isChaseHeld()) {
            return false;
        }

        // A balance deposits cover is not chased, even while the deposit
        // itself is unpaid: the deposit invoice is what the client owes.
        return in_array((string) $invoice->status, [
            Invoice::STATUS_SENT,
            Invoice::STATUS_VIEWED,
            Invoice::STATUS_PARTIAL,
        ], true) && (float) ($invoice->balance_due ?? 0) > 0.004;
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
     * The sentence that refuses a person's Send while the address
     * this invoice goes to is marked bounced, or null where it may
     * go (core's MAIL.md, Part 8, Bounces). The page's Send and the
     * assistant's ask before send() changes anything. An invoice
     * that goes out by itself, a recurring bill or a deposit, is not
     * asked: it is issued as it would be, and its email is logged as
     * skipped.
     */
    public static function bounceRefusal(Invoice $invoice): ?string
    {
        return NotificationService::bounceRefusal(
            self::resolveRecipient($invoice, self::resolveClient($invoice->client_id))
        );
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
     * without invoking format helpers. taxNote is the line's word
     * on tax when the lines differ, '' otherwise
     * (DocumentTax::lineNotes()).
     *
     * @param array<int|string, string> $taxNotes keyed as $items
     */
    private static function buildLineItemRows(array $items, string $currency, array $taxNotes): array
    {
        $rows = [];
        foreach ($items as $key => $item) {
            $useQtyRate = (bool) ($item->use_quantity_rate ?? false);

            $rows[] = [
                'title'           => (string) ($item->title ?? ''),
                'description'     => (string) ($item->description ?? ''),
                'taxNote'         => $taxNotes[$key] ?? '',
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

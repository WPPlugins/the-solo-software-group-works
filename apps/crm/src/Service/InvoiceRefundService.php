<?php
// src/Service/InvoiceRefundService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Events\CrmEvents;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Log;
use TSSG\Works\Service\NotificationService;

/**
 * Invoice refund, adjustment, and dispute resolution.
 *
 * Handles admin-initiated refunds, client refund requests,
 * approval/denial workflow, Stripe refund processing,
 * invoice adjustments with overpayment detection, and
 * post-refund balance recalculation.
 */
class InvoiceRefundService
{
    /**
     * Issue a refund on an invoice.
     *
     * Creates a negative Payment record (type=refund), optionally
     * processes via Stripe, recalculates invoice balance, generates
     * a refund receipt, logs activity, and dispatches notifications.
     *
     * @param Invoice $invoice The invoice being refunded
     * @param array   $data    Refund data:
     *   - amount:           float   (required, positive value)
     *   - reason:           ?string
     *   - use_stripe:       bool    (true = process via Stripe API)
     *   - recorded_by:      ?int    WP user ID
     *   - requested_by:     ?string 'admin' or 'client'
     *   - stripe_refund_id: ?string (when called from webhook)
     *   - source:           ?string ('admin', 'client', 'adjustment', 'webhook')
     * @return array{success: bool, message: string, payment_id?: int}
     */
    public static function issueRefund(Invoice $invoice, array $data): array
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Invalid refund amount.'];
        }

        // A credit refund is bounded by the credit, not by whatever cash
        // the source invoice has left. The credit is a standing liability:
        // an invoice that was never paid, or was already refunded in full,
        // has a zero cash ceiling and would otherwise make its own credits
        // permanently unrefundable. The invoice is the ledger the movement
        // records against, not the limit on it.
        $creditNoteId = (int) ($data['credit_note_id'] ?? 0);

        if ($creditNoteId > 0) {
            $credit = CreditNote::find($creditNoteId);

            if (!$credit) {
                return ['success' => false, 'message' => 'Credit note not found.'];
            }

            if ($amount > round((float) $credit->amount, 2) + 0.01) {
                return [
                    'success' => false,
                    'message' => 'Refund amount exceeds credit note '
                        . $credit->reference_number . ' ('
                        . $credit->formattedAmount() . ').',
                ];
            }
        } else {
            $maxRefundable = self::refundableCeiling($invoice);

            if ($amount > $maxRefundable + 0.01) {
                return [
                    'success' => false,
                    'message' => 'Refund amount exceeds the refundable balance ('
                        . FormatUtils::currency($maxRefundable, $invoice->effectiveCurrency()) . ').',
                ];
            }
        }

        $useStripe      = (bool) ($data['use_stripe'] ?? false);
        $stripeRefundId = $data['stripe_refund_id'] ?? null;

        if ($useStripe && !$stripeRefundId) {
            $stripe = self::processStripeRefund($invoice, $amount);
            if (!$stripe['success']) {
                return $stripe;
            }
            $stripeRefundId = $stripe['refund_id'];
        }

        $refund = new Payment();
        $refund->invoice_id          = $invoice->id;
        $refund->type                = Payment::TYPE_REFUND;
        $refund->amount              = -$amount;
        $refund->refund_kind         = self::resolveRefundKind($invoice);
        $refund->method              = $useStripe ? Payment::METHOD_STRIPE : Payment::METHOD_OTHER;
        $refund->status              = Payment::STATUS_COMPLETED;
        $refund->refund_reason       = $data['reason'] ?? null;
        $refund->refund_requested_by = $data['requested_by'] ?? 'admin';
        $refund->refund_approved_by  = $data['recorded_by'] ?? get_current_user_id();
        $refund->refund_approved_at  = current_time('mysql');
        $refund->recorded_by         = $data['recorded_by'] ?? null;
        $refund->paid_at             = current_time('mysql');
        $refund->stripe_refund_id    = $stripeRefundId;

        if (!$refund->save()) {
            return ['success' => false, 'message' => 'Failed to save refund record.'];
        }

        self::recalculateBalanceAfterRefund($invoice);

        // Implicit consumption is reserved for the adjustment path,
        // where a rebuilt total creates the overpayment and the same
        // action has to settle it. Every other refund asks: the modal
        // offers a disposition and RefundHandler carries it out, so no
        // credit is ever cashed out by a refund nobody pointed at it.
        // A tagged credit refund is the credit's own action and still
        // consumes exactly that note.
        $creditNoteId = isset($data['credit_note_id'])
            ? (int) $data['credit_note_id']
            : null;

        $consumed = 0;

        if ($creditNoteId !== null
            || ($data['source'] ?? '') === 'adjustment'
        ) {
            $consumed = self::consumeCreditsForRefund(
                $invoice,
                $creditNoteId,
                $useStripe ? Payment::METHOD_STRIPE : Payment::METHOD_OTHER,
                (int) $refund->id
            );
        }

        // Books posts the cash-out once: a refund that cashed out a
        // credit went out as credit_note_refunded from the credit.
        if ($consumed === 0) {
            CrmEvents::paymentRefunded($refund);
        }

        $receipt = InvoiceService::generateReceipt(
            $refund,
            $invoice,
            $useStripe ? 'Refund via Stripe' : 'Refund'
        );

        $client    = InvoiceService::resolveClient($invoice->client_id);
        $fmtAmount = FormatUtils::currency($amount, $invoice->effectiveCurrency());

        self::logRefundIssued($invoice, $client, $data, $fmtAmount, $useStripe);
        self::notifyRefundApproved($invoice, $client, $data, $fmtAmount, $receipt);

        $msg = 'Refund of ' . $fmtAmount . ' processed.'
             . ($invoice->status === Invoice::STATUS_REFUNDED ? ' Invoice fully refunded.' : '');

        return [
            'success'    => true,
            'message'    => $msg,
            'payment_id' => $refund->id,
        ];
    }

    /** Stripe refund against the most recent payment's intent; failures pass through to the caller. */
    private static function processStripeRefund(Invoice $invoice, float $amount): array
    {
        $stripePayments = (new PaymentRepository())->findStripePayments($invoice->id);

        if (empty($stripePayments)) {
            return [
                'success' => false,
                'message' => 'No Stripe payments found to refund.',
            ];
        }

        $paymentIntent = $stripePayments[0]->stripe_payment_intent;

        if (empty($paymentIntent)) {
            return [
                'success' => false,
                'message' => 'Stripe payment intent not found.',
            ];
        }

        $stripeResult = StripeService::createRefund($paymentIntent, (int) round($amount * 100));

        if (!$stripeResult['success']) {
            return [
                'success' => false,
                'message' => 'Stripe refund failed: ' . ($stripeResult['error'] ?? 'Unknown error'),
            ];
        }

        return ['success' => true, 'refund_id' => $stripeResult['refund_id'] ?? null];
    }

    /** Activity entry for an issued refund, worded by source. */
    private static function logRefundIssued(
        Invoice $invoice,
        ?object $client,
        array $data,
        string $fmtAmount,
        bool $useStripe
    ): void {
        $source = $data['source'] ?? 'admin';

        if ($source === 'adjustment') {
            $logAction = InvoiceActivityLog::ACTION_OVERPAYMENT_REFUND;
            $desc      = 'Overpayment refund of ' . $fmtAmount . ' after invoice adjustment';
        } elseif ($source === 'webhook') {
            $logAction = InvoiceActivityLog::ACTION_REFUND_PROCESSED;
            $desc      = 'Refund of ' . $fmtAmount . ' processed via Stripe';
        } elseif ($source === 'client') {
            $logAction    = InvoiceActivityLog::ACTION_REFUND_APPROVED;
            $approverName = '';
            if ($data['recorded_by'] ?? null) {
                $approverName = UserSettings::displayName((int) $data['recorded_by']);
            }
            $desc = 'Refund of ' . $fmtAmount . ' approved'
                  . ($approverName ? ' by ' . $approverName : '');
        } else {
            $logAction = $useStripe
                ? InvoiceActivityLog::ACTION_REFUND_PROCESSED
                : InvoiceActivityLog::ACTION_REFUND_MANUAL;
            $desc = 'Refund of ' . $fmtAmount . ' processed via '
                  . ($useStripe ? 'Stripe' : 'other means');
        }

        ActivityLog::recordAdmin(
            $invoice,
            $logAction,
            $desc,
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );
    }

    /** Client notification for an issued refund, with the receipt link when one exists. */
    private static function notifyRefundApproved(
        Invoice $invoice,
        ?object $client,
        array $data,
        string $fmtAmount,
        ?Receipt $receipt
    ): void {
        if (!$client) {
            return;
        }

        $recipient = InvoiceService::resolveRecipient($invoice, $client);
        if (!$recipient) {
            return;
        }

        $extraCtx = [
            'refund_amount' => $fmtAmount,
            'refund_reason' => $data['reason'] ?? '',
        ];

        // A completed refund always writes a receipt. The fallback keeps
        // the button pointed somewhere real if that write ever fails.
        $extraCtx['receipt_link'] = $receipt
            ? $receipt->publicUrl()
            : $invoice->publicUrl();

        if ($receipt) {
            $extraCtx['receipt_number'] = $receipt->reference_number;
        }

        NotificationService::dispatch(
            slug:      'invoice-refund-approved',
            recipient: $recipient,
            objects:   [
                'invoice' => $invoice,
                'client'  => $client,
            ],
            extraCtx:  $extraCtx
        );
    }

    /**
     * Client-initiated refund request from the public page.
     *
     * Creates a pending refund Payment record. If auto_approve
     * is enabled, processes immediately. Otherwise, admin is
     * notified with approve/deny links.
     *
     * @return array{success: bool, message: string}
     */
    public static function requestRefund(Invoice $invoice, array $data): array
    {
        if (!$invoice->canRequestRefund()) {
            return [
                'success' => false,
                'message' => 'Refund requests are not available for this invoice.',
            ];
        }

        // A pending credit refund is a separate conversation about the
        // client's own overpaid money, so it must not block a request
        // against the value of delivered work.
        if (!empty(self::pendingRefunds($invoice, false))) {
            return [
                'success' => false,
                'message' => 'A refund request is already pending for this invoice.',
            ];
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        $reason = trim($data['reason'] ?? '');

        if ($amount <= 0) {
            return ['success' => false, 'message' => 'Please enter a valid refund amount.'];
        }

        $allowPartial  = (bool) Settings::get(SettingKeys::ALLOW_PARTIAL_REFUNDS, true);
        $fullRefundDue = self::refundableCeiling($invoice);

        if (!$allowPartial && $amount < $fullRefundDue) {
            return [
                'success' => false,
                'message' => 'Partial refunds are not available. The full amount will be refunded.',
            ];
        }

        // Validate against the delivered-work ceiling. Available credits
        // sourced from this invoice are the client's overpayment and are
        // refunded through their own flow, so they are excluded here.
        $availableCredit = CreditNote::sumSourcedFrom(
            (int) $invoice->id,
            CreditNote::STATUS_AVAILABLE
        );
        $maxRefundable = round(self::refundableCeiling($invoice) - $availableCredit, 2);

        if ($amount > $maxRefundable + 0.01) {
            return [
                'success' => false,
                'message' => 'Refund amount exceeds the refundable amount.',
            ];
        }

        if ((bool) Settings::get(SettingKeys::REFUND_AUTO_APPROVE, false)) {
            // Auto-detect Stripe from prior payments.
            $stripePayments = (new PaymentRepository())->findStripePayments($invoice->id);

            return self::issueRefund($invoice, [
                'amount'       => $amount,
                'reason'       => $reason,
                'use_stripe'   => !empty($stripePayments),
                'requested_by' => 'client',
                'source'       => 'client',
            ]);
        }

        $refund = new Payment();
        $refund->invoice_id          = $invoice->id;
        $refund->type                = Payment::TYPE_REFUND;
        $refund->amount              = -$amount;
        $refund->method              = Payment::METHOD_OTHER;
        $refund->status              = Payment::STATUS_PENDING;
        $refund->refund_reason       = $reason;
        $refund->refund_requested_by = 'client';

        $shortReason = self::shortReason($reason);

        return self::submitRefundRequest(
            $invoice,
            $refund,
            $shortReason !== ''
                ? 'Client requested refund: "' . $shortReason . '"'
                : 'Client requested refund (no reason provided)',
            $reason !== '' ? $reason : 'Not provided',
            'Post-save side effect failed'
        );
    }

    /**
     * Client-initiated request to refund an overpayment credit sourced
     * from this invoice.
     *
     * Credits are the client's money owed, so this bypasses the
     * refund-enabled gate and the refund window. It never auto-approves;
     * the owner confirms disposition at approval. The oldest available
     * sourced credit is requested, so repeated requests clear them one
     * at a time.
     *
     * @return array{success: bool, message: string}
     */
    public static function requestCreditRefund(Invoice $invoice): array
    {
        $spokenFor = [];
        foreach (self::pendingRefunds($invoice, true) as $pending) {
            $spokenFor[(int) $pending->refund_credit_note_id] = true;
        }

        $credit = null;
        foreach (CreditNote::findBySourceInvoice((int) $invoice->id, CreditNote::STATUS_AVAILABLE) as $candidate) {
            if (!isset($spokenFor[(int) $candidate->id])) {
                $credit = $candidate;
                break;
            }
        }

        if (!$credit) {
            return [
                'success' => false,
                'message' => 'No credit is available to refund on this invoice.',
            ];
        }

        $refund = new Payment();
        $refund->invoice_id            = $invoice->id;
        $refund->type                  = Payment::TYPE_REFUND;
        $refund->amount                = -round((float) $credit->amount, 2);
        $refund->method                = Payment::METHOD_OTHER;
        $refund->status                = Payment::STATUS_PENDING;
        $refund->refund_reason         = 'Requested refund of account credit '
                                       . $credit->reference_number;
        $refund->refund_requested_by   = 'client';
        $refund->refund_credit_note_id = $credit->id;

        return self::submitRefundRequest(
            $invoice,
            $refund,
            'Client requested refund of account credit ' . $credit->reference_number,
            'Account credit ' . $credit->reference_number,
            'Credit refund request side effect failed'
        );
    }

    /**
     * Pending refund requests on an invoice, split by whether they are
     * tagged to a credit note. The two are independent conversations:
     * a tagged request is the client asking for their own overpayment
     * back, an untagged one is a request against delivered work. Each
     * blocks only its own kind, on the client page and in the service.
     *
     * @return Payment[]
     */
    public static function pendingRefunds(Invoice $invoice, bool $tagged): array
    {
        if (!$invoice->id) {
            return [];
        }

        return array_values(array_filter(
            Payment::findPendingRefunds((int) $invoice->id),
            fn(Payment $p): bool => !empty($p->refund_credit_note_id) === $tagged
        ));
    }

    /** Save a pending refund and fire its side effects; a side-effect failure never blocks the success response. */
    private static function submitRefundRequest(
        Invoice $invoice,
        Payment $refund,
        string $logDescription,
        string $notifReason,
        string $errContext
    ): array {
        if (!$refund->save()) {
            return ['success' => false, 'message' => 'Failed to submit refund request.'];
        }

        try {
            $client    = InvoiceService::resolveClient($invoice->client_id);
            $fmtAmount = FormatUtils::currency(abs((float) $refund->amount), $invoice->effectiveCurrency());

            // The request arrives from the public invoice page, so
            // the client is the actor -- unless the operator is the
            // one on that page. A staff visit never reads as the
            // client, the same rule the view controllers apply.
            $links = ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)];

            if (Access::isStaff()) {
                ActivityLog::recordAdmin(
                    $invoice,
                    InvoiceActivityLog::ACTION_REFUND_REQUESTED,
                    $logDescription,
                    $links
                );
            } else {
                ActivityLog::recordClient(
                    $invoice,
                    InvoiceActivityLog::ACTION_REFUND_REQUESTED,
                    $logDescription,
                    $client->id ?? null,
                    $links
                );
            }

            if ($client) {
                $objects  = ['invoice' => $invoice, 'client' => $client];
                $extraCtx = [
                    'refund_amount' => $fmtAmount,
                    'refund_reason' => $notifReason,
                ];

                // The owner decides, so the request lands with them.
                $admin = NotificationService::adminRecipient();
                if ($admin) {
                    NotificationService::dispatch(
                        slug:      'invoice-refund-requested',
                        recipient: $admin,
                        objects:   $objects,
                        extraCtx:  $extraCtx
                    );
                }

                // The client gets an acknowledgment so the request does
                // not sit silent until it is approved or denied.
                $recipient = InvoiceService::resolveRecipient($invoice, $client);
                if ($recipient) {
                    NotificationService::dispatch(
                        slug:      'invoice-refund-request-received',
                        recipient: $recipient,
                        objects:   $objects,
                        extraCtx:  $extraCtx
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::debug('[InvoiceRefundService] ' . $errContext . ': ' . $e->getMessage());
        }

        return [
            'success' => true,
            'message' => 'Refund request submitted. You will be notified of the outcome.',
        ];
    }

    /** Truncate a free-text reason for activity log display. */
    private static function shortReason(string $reason): string
    {
        return mb_strlen($reason) > 60
            ? mb_substr($reason, 0, 60) . '...'
            : $reason;
    }

    /**
     * Admin approves a pending refund request.
     *
     * Looks up the pending Payment, auto-detects Stripe,
     * and processes via issueRefund().
     *
     * @return array{success: bool, message: string}
     */
    public static function approveRefund(int $paymentId, bool $useStripe = true): array
    {
        [$payment, $invoice, $error] = self::locatePendingRefund($paymentId);
        if ($error) {
            return $error;
        }

        // Mark the pending record as failed (superseded by the
        // completed refund that issueRefund creates).
        $payment->status             = Payment::STATUS_FAILED;
        $payment->refund_approved_by = get_current_user_id();
        $payment->refund_approved_at = current_time('mysql');
        $payment->reference_note     = 'Approved, processed as new refund record';
        $payment->save();

        $issueData = [
            'amount'       => abs((float) $payment->amount),
            'reason'       => $payment->refund_reason,
            'use_stripe'   => $useStripe,
            'recorded_by'  => get_current_user_id(),
            'requested_by' => 'client',
            'source'       => 'client',
        ];

        if ($payment->refund_credit_note_id) {
            $issueData['credit_note_id'] = (int) $payment->refund_credit_note_id;
        }

        return self::issueRefund($invoice, $issueData);
    }

    /**
     * Admin denies a pending refund request.
     *
     * Updates the Payment to failed, stores the denial
     * reason, and notifies the client.
     *
     * @return array{success: bool, message: string}
     */
    public static function denyRefund(int $paymentId, string $denialReason): array
    {
        [$payment, $invoice, $error] = self::locatePendingRefund($paymentId);
        if ($error) {
            return $error;
        }

        $payment->status             = Payment::STATUS_FAILED;
        $payment->refund_approved_by = get_current_user_id();
        $payment->refund_approved_at = current_time('mysql');
        $payment->reference_note     = $denialReason ?: 'Refund denied';
        $payment->save();

        $client      = InvoiceService::resolveClient($invoice->client_id);
        $shortReason = self::shortReason($denialReason);

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_REFUND_DENIED,
            'Refund denied: "' . ($shortReason ?: 'No reason provided') . '"',
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );

        if ($client) {
            $recipient = InvoiceService::resolveRecipient($invoice, $client);
            if ($recipient) {
                NotificationService::dispatch(
                    slug:      'invoice-refund-denied',
                    recipient: $recipient,
                    objects:   [
                        'invoice' => $invoice,
                        'client'  => $client,
                    ],
                    extraCtx:  [
                        'refund_reason' => $denialReason !== '' ? $denialReason : 'Not provided',
                    ]
                );
            }
        }

        return [
            'success' => true,
            'message' => 'Refund request denied.',
        ];
    }

    /** Pending refund + invoice pair, or an error payload when either is missing. */
    private static function locatePendingRefund(int $paymentId): array
    {
        $payment = Payment::find($paymentId);

        if (!$payment || !$payment->isPending() || !$payment->isRefund()) {
            return [null, null, ['success' => false, 'message' => 'Pending refund request not found.']];
        }

        $invoice = Invoice::find($payment->invoice_id);

        if (!$invoice) {
            return [null, null, ['success' => false, 'message' => 'Invoice not found.']];
        }

        return [$payment, $invoice, null];
    }

    /**
     * Apply an invoice adjustment after line item edits on a PAID invoice.
     *
     * Recomputes totals via CalculationUtils, detects overpayment,
     * and optionally processes an auto-refund for the difference.
     *
     * Two-step flow from the UI:
     *   1. Call with processRefund=false to get overpayment info
     *   2. Call with processRefund=true to execute the refund
     *
     * @param Invoice $invoice       The PAID invoice being adjusted
     * @param bool    $processRefund Whether to auto-refund overpayment
     * @param bool    $useStripe     Override: refund via Stripe or record only
     * @return array{success: bool, message: string, overpayment?: float, old_total?: string, new_total?: string}
     */
    public static function adjustInvoice(
        Invoice $invoice,
        bool $processRefund = false,
        bool $useStripe = true,
        ?float $originalTotal = null
    ): array {
        // Use the original total captured by JS before line item edits,
        // since line item handlers already recomputed totals during
        // editing.
        $oldTotal = $originalTotal ?? (float) ($invoice->total ?? 0);

        $invoice  = Invoice::find($invoice->id);
        $newTotal = (float) ($invoice->total ?? 0);

        if ($newTotal === $oldTotal) {
            return [
                'success' => true,
                'message' => 'No changes detected.',
            ];
        }

        $currency = $invoice->effectiveCurrency();
        $fmtOld   = FormatUtils::currency($oldTotal, $currency);
        $fmtNew   = FormatUtils::currency($newTotal, $currency);

        // Net of refunds already issued: overpayment is measured against
        // money actually in hand, not the gross ledger.
        $paymentRepo = new PaymentRepository();
        $amountPaid  = round(
            $paymentRepo->sumPayments($invoice->id) - $paymentRepo->sumRefunds($invoice->id),
            2
        );

        $client = InvoiceService::resolveClient($invoice->client_id);

        // Log on the first pass only, not the refund confirmation.
        if (!$processRefund) {
            $adminName = UserSettings::displayName() ?: 'Admin';

            ActivityLog::recordAdmin(
                $invoice,
                InvoiceActivityLog::ACTION_ADJUSTED,
                'Invoice adjusted. Total changed from ' . $fmtOld . ' to ' . $fmtNew . ' by ' . $adminName,
                ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
            );
        }

        $overpayment = round($amountPaid - $newTotal, 2);

        if ($overpayment > 0) {
            return self::resolveOverpayment(
                $invoice,
                $overpayment,
                $processRefund,
                $useStripe,
                $fmtOld,
                $fmtNew,
                $currency
            );
        }

        // New total above money in hand: reopen the balance.
        if ($newTotal > $amountPaid && $amountPaid > 0) {
            $invoice->status = Invoice::STATUS_PARTIAL;
            $invoice->save();
        }

        return [
            'success'   => true,
            'message'   => 'Invoice adjusted. Total changed from ' . $fmtOld . ' to ' . $fmtNew . '.',
            'old_total' => $fmtOld,
            'new_total' => $fmtNew,
        ];
    }

    /** Overpaid adjustment outcome: report on the first pass, execute the capped refund on confirmation. */
    private static function resolveOverpayment(
        Invoice $invoice,
        float $overpayment,
        bool $processRefund,
        bool $useStripe,
        string $fmtOld,
        string $fmtNew,
        string $currency
    ): array {
        $refundable = self::refundableCeiling($invoice);

        if ($refundable < 0.01) {
            return [
                'success'   => true,
                'message'   => 'Invoice adjusted. Total changed from ' . $fmtOld . ' to ' . $fmtNew
                             . '. Overpayment of ' . FormatUtils::currency($overpayment, $currency)
                             . ' detected but no refundable payments found.',
                'old_total' => $fmtOld,
                'new_total' => $fmtNew,
            ];
        }

        // Cap the refund at what is actually refundable.
        $refundAmount = min($overpayment, $refundable);

        if (!$processRefund) {
            return [
                'success'     => true,
                'message'     => 'Invoice adjusted. Client has overpaid.',
                'overpayment' => $refundAmount,
                'old_total'   => $fmtOld,
                'new_total'   => $fmtNew,
            ];
        }

        $refundResult = self::issueRefund($invoice, [
            'amount'      => $refundAmount,
            'reason'      => 'Overpayment after invoice adjustment (total changed from ' . $fmtOld . ' to ' . $fmtNew . ')',
            'use_stripe'  => $useStripe,
            'recorded_by' => get_current_user_id(),
            'source'      => 'adjustment',
        ]);

        if (!$refundResult['success']) {
            return [
                'success' => false,
                'message' => 'Invoice adjusted but refund failed: ' . $refundResult['message'],
            ];
        }

        return [
            'success'   => true,
            'message'   => 'Invoice adjusted and refund of '
                         . FormatUtils::currency($refundAmount, $currency) . ' processed.',
            'old_total' => $fmtOld,
            'new_total' => $fmtNew,
        ];
    }

    /**
     * Refundable cash ceiling for an invoice: gross payments minus
     * refunds already issued, minus credit notes sourced from this
     * invoice that have already left as credits applied to a different
     * invoice (those dollars reached the client as value there and
     * cannot also be refunded here).
     *
     * A credit applied back to its own source invoice is not
     * subtracted. It never left; it only reduced this invoice's own
     * balance, and every dollar of cash paid against that reduced
     * balance is refundable. Subtracting it shrank the ceiling below
     * the money actually held and refused refunds that were owed.
     *
     * Available credits sourced from the invoice are NOT subtracted -
     * they can still be refunded, which consumes them. Used everywhere
     * a refundable figure is computed or validated.
     */
    public static function refundableCeiling(Invoice $invoice): float
    {
        $cash      = Payment::refundableAmount($invoice->id);
        $spentAway = CreditNote::sumSourcedAppliedElsewhere((int) $invoice->id);

        return round(max($cash - $spentAway, 0), 2);
    }

    /**
     * Cash out credit notes sourced from this invoice as a refund
     * leaves, so the same overpaid dollars never return twice.
     *
     * Runs for the adjustment path and for a tagged credit refund only.
     * An adjustment rebuilds the total, creates the overpayment, and
     * has to settle it in the same action; a tagged refund is the
     * credit's own action. An admin refund reaches this through the
     * modal's disposition instead, so no credit is cashed out by a
     * refund nobody aimed at it.
     *
     * A tagged credit id cashes out exactly that note (a deliberate
     * credit refund). Otherwise the invariant applies: after the refund,
     * the remaining refundable ceiling must still cover every available
     * sourced credit, and whatever the refund pushed past that line is
     * consumed from those credits -- whole notes, oldest first. Refunds
     * capped at delivered-work value leave a zero shortfall and consume
     * nothing, so a client is never shorted their credit.
     *
     * Runs after the refund Payment is saved, so refundableCeiling()
     * already reflects the money that just left.
     */
    private static function consumeCreditsForRefund(
        Invoice $invoice,
        ?int $creditNoteId,
        string $method,
        int $refundPaymentId
    ): int {
        $note = 'Cashed out via refund on ' . ($invoice->reference_number ?? $invoice->id);

        if ($creditNoteId) {
            $credit = CreditNote::find($creditNoteId);

            if ($credit
                && $credit->isAvailable()
                && (int) $credit->source_invoice_id === (int) $invoice->id
                && class_exists(CreditNoteService::class)
                && CreditNoteService::refund($credit, $note, $method, $refundPaymentId)
            ) {
                return 1;
            }

            return 0;
        }

        $credits = CreditNote::findBySourceInvoice(
            (int) $invoice->id,
            CreditNote::STATUS_AVAILABLE
        );

        $available = 0.0;
        foreach ($credits as $credit) {
            $available = round($available + (float) $credit->amount, 2);
        }

        $shortfall = round($available - self::refundableCeiling($invoice), 2);
        if ($shortfall <= 0.01) {
            return 0;
        }

        $consumed = 0.0;
        $count    = 0;
        foreach ($credits as $credit) {
            if ($consumed >= $shortfall - 0.01) {
                break;
            }

            $amount = round((float) $credit->amount, 2);
            if ($amount <= 0) {
                continue;
            }

            if (class_exists(CreditNoteService::class)
                && CreditNoteService::refund($credit, $note, $method, $refundPaymentId)
            ) {
                $consumed = round($consumed + $amount, 2);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Classify a refund by what the invoice looked like before it.
     *
     * An invoice still carrying a balance was partly paid, so
     * returning that money restores what the client owes: a
     * reversal. An invoice already settled has nothing to restore,
     * so the refund is money the business gave back, and re-billing
     * for it would send the client a past-due notice for a refund
     * they were just issued: a write-off.
     *
     * Overpayment refunds land in the settled branch and are
     * write-offs, which is also the arithmetic that already held:
     * their balance was zero before and stays zero after.
     *
     * Read before the refund is saved, so the invoice still holds
     * its pre-refund balance and status.
     */
    private static function resolveRefundKind(Invoice $invoice): string
    {
        $settled = in_array(
            $invoice->status,
            [Invoice::STATUS_PAID, Invoice::STATUS_REFUNDED],
            true
        ) || (float) ($invoice->balance_due ?? 0) <= 0.0;

        return $settled
            ? Payment::REFUND_KIND_WRITEOFF
            : Payment::REFUND_KIND_REVERSAL;
    }

    /**
     * Recalculate invoice balance after a refund.
     *
     * Updates amount_paid, balance_due, and status from the current
     * payment/refund sums. On transition into STATUS_REFUNDED (full
     * refund), returns the promo code's usage count via
     * PromoCodeService::returnUsage() while preserving the discount
     * fields on the invoice for historical accuracy on receipts.
     */
    private static function recalculateBalanceAfterRefund(Invoice $invoice): void
    {
        $previousStatus = $invoice->status;

        $paymentRepo   = new PaymentRepository();
        $totalPaid     = $paymentRepo->sumPayments($invoice->id);
        $totalRefund   = $paymentRepo->sumRefunds($invoice->id);
        $reopenRefunds = $paymentRepo->sumReopeningRefunds($invoice->id);

        // amount_paid = gross payments (refunds don't reduce what was
        // received). Only reversals net back into the balance, so
        // refunding a partly paid invoice reopens what the client owes
        // while refunding a settled one leaves it settled.
        $invoice->amount_paid = round($totalPaid, 2);
        $invoice->balance_due = CalculationUtils::computeBalance(
            (float) ($invoice->total ?? 0),
            $invoice->amount_paid,
            (float) ($invoice->deposit_applied ?? 0),
            (float) ($invoice->credits_applied ?? 0),
            $reopenRefunds
        );

        // Status: REFUNDED is terminal (all cash returned, nothing left
        // collectible, balance zeroed). A partial refund reopens the
        // balance and lands on PARTIAL so the invoice stays editable
        // and payable.
        if ($totalRefund >= $totalPaid && $totalPaid > 0) {
            $invoice->status      = Invoice::STATUS_REFUNDED;
            $invoice->balance_due = 0;
        } elseif ($invoice->balance_due <= 0) {
            $invoice->status = Invoice::STATUS_PAID;
        } elseif ($invoice->amount_paid > 0) {
            $invoice->status = Invoice::STATUS_PARTIAL;
        }

        $invoice->save();

        // Return promo usage on transition into REFUNDED. The snapshot
        // guards against re-firing on a second recalculate.
        if ($previousStatus !== Invoice::STATUS_REFUNDED
            && $invoice->status === Invoice::STATUS_REFUNDED
            && class_exists(PromoCodeService::class)
        ) {
            PromoCodeService::returnUsage($invoice);
        }

        // Deposit money events reshape the parent's allocation; a
        // fully refunded deposit falls out of it entirely.
        if ($invoice->isDeposit() && $invoice->parent_invoice_id) {
            $parent = Invoice::find((int) $invoice->parent_invoice_id);
            if ($parent) {
                InvoiceCreationService::syncParentDepositAllocation($parent);
            }
        }
    }
}

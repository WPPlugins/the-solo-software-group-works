<?php
// src/Handlers/BulkResendReceiptHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\InvoiceActivityLog;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Resend receipt notifications in bulk. Re-dispatches the
 * invoice-payment-receipt notification for each selected
 * receipt using the receipt's public URL and original amount.
 *
 * A receipt whose client's address is marked bounced is not resent
 * (core's MESSAGING.md, A bounced address): it counts as failed and
 * nothing is written on the invoice or the receipt. reasons says
 * why each one that was not sent was not, each reason once, which
 * for a bounced address is how the mark is cleared; message is the
 * sentence the list shows, the counts and then the reasons.
 */
final class BulkResendReceiptHandler extends AbstractAjaxHandler
{
    /** How many different reasons one answer says. */
    private const MOST_REASONS = 3;

    protected static function nonceAction(): string
    {
        return 'tssg_bulk_resend_receipt';
    }
    
    protected static function actions(): array
    {
        return ['tssg_bulk_resend_receipt' => 'handle'];
    }

    public static function handle(): array
    {
        $ids = self::optionalIds();
    
        if (empty($ids)) {
            throw new AjaxException('No receipts selected.');
        }
    
        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $reasons = [];

        foreach ($ids as $id) {
            $outcome = self::resendReceipt($id);

            match ($outcome) {
                'sent'    => $sent++,
                'skipped' => $skipped++,
                default   => $failed++,
            };

            if ($outcome !== 'sent' && $outcome !== 'skipped') {
                $reasons[] = $outcome;
            }
        }

        // Each reason once, and no more of them than a person reads.
        $reasons = array_slice(array_values(array_unique($reasons)), 0, self::MOST_REASONS);

        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
            'reasons' => $reasons,
            'message' => trim(
                $sent . ' sent'
                . ($failed > 0 ? ', ' . $failed . ' failed' : '')
                . ($skipped > 0 ? ', ' . $skipped . ' skipped' : '')
                . '. ' . implode(' ', $reasons)
            ),
        ];
    }

    /**
     * 'sent', 'skipped' where the receipt, its invoice or its client
     * is gone, or the sentence that says why it was not sent: there
     * is no address to send to, the address is marked bounced, or
     * the send itself failed.
     */
    private static function resendReceipt(int $id): string
    {
        $receipt = Receipt::find($id);
        if (!$receipt) return 'skipped';
    
        $invoice = Invoice::find($receipt->invoice_id);
        if (!$invoice) return 'skipped';
    
        $client = InvoiceService::resolveClient($invoice->client_id);
        if (!$client) return 'skipped';
    
        $recipient = InvoiceService::resolveRecipient($invoice, $client);
        if (!$recipient || empty($recipient->email)) {
            return 'Invoice ' . $invoice->reference_number . ' has no email address to send to.';
        }

        // Asked before anything is written: a held email must not
        // leave "resent" on the invoice's activity or on the receipt.
        $held = NotificationService::bounceRefusal($recipient);
        if ($held !== null) return $held;

        $currency  = $invoice->effectiveCurrency();
        $fmtAmount = FormatUtils::currency(abs((float) $receipt->amount), $currency);
    
        $results = NotificationService::dispatchEach(
            slug:      'invoice-payment-receipt',
            recipient: $recipient,
            objects:   ['invoice' => $invoice, 'client' => $client],
            extraCtx:  [
                'payment_amount' => $fmtAmount,
                'receipt_link'   => $receipt->publicUrl(),
                'receipt_number' => $receipt->reference_number,
            ]
        );

        // Resent is said only of a receipt that left by some channel.
        if (!in_array(true, array_column($results, 'success'), true)) {
            return self::whyUnsent($results);
        }

        ActivityLog::recordAdmin(
            $invoice,
            InvoiceActivityLog::ACTION_RECEIPT_RESENT,
            'Receipt ' . $receipt->reference_number . ' resent to '
                . ($recipient->email ?? 'client'),
            ['links' => InvoiceService::invoiceAndClientLinks($invoice, $client)]
        );
    
        $receipt->sent_at = current_time('mysql');
        $receipt->save();
    
        return 'sent';
    }

    /**
     * Why a receipt left by no channel: the first reason a channel
     * gave, or that its notifier is turned off where none was tried.
     *
     * @param array<string, array{success: bool, final: bool, error: ?string}> $results by channel
     */
    private static function whyUnsent(array $results): string
    {
        foreach ($results as $result) {
            $error = trim((string) ($result['error'] ?? ''));

            if ($error !== '') {
                return rtrim($error, '.') . '.';
            }
        }

        return 'The Payment Receipt notifier is turned off, so nothing was sent.';
    }
}

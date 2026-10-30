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
 */
final class BulkResendReceiptHandler extends AbstractAjaxHandler
{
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
    
        foreach ($ids as $id) {
            match (self::resendReceipt($id)) {
                'sent'    => $sent++,
                'failed'  => $failed++,
                'skipped' => $skipped++,
            };
        }
    
        return [
            'sent'    => $sent,
            'failed'  => $failed,
            'skipped' => $skipped,
            'message' => $sent . ' receipt(s) resent.',
        ];
    }
    
    private static function resendReceipt(int $id): string
    {
        $receipt = Receipt::find($id);
        if (!$receipt) return 'skipped';
    
        $invoice = Invoice::find($receipt->invoice_id);
        if (!$invoice) return 'skipped';
    
        $client = InvoiceService::resolveClient($invoice->client_id);
        if (!$client) return 'skipped';
    
        $recipient = InvoiceService::resolveRecipient($invoice, $client);
        if (!$recipient || empty($recipient->email)) return 'failed';
    
        $currency  = $invoice->effectiveCurrency();
        $fmtAmount = FormatUtils::currency(abs((float) $receipt->amount), $currency);
    
        NotificationService::dispatch(
            slug:      'invoice-payment-receipt',
            recipient: $recipient,
            objects:   ['invoice' => $invoice, 'client' => $client],
            extraCtx:  [
                'payment_amount' => $fmtAmount,
                'receipt_link'   => $receipt->publicUrl(),
                'receipt_number' => $receipt->reference_number,
            ]
        );
    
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
}

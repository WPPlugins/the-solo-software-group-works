<?php
// src/Handlers/PaymentHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Manual payment recording. Admin records a payment received
 * outside of Stripe (cash, check, etc.). Creates Payment
 * record, recomputes balance, generates receipt, and logs.
 */
final class PaymentHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_record_payment';
    }
    
    protected static function actions(): array
    {
        return ['tssg_invoice_record_payment' => 'handle'];
    }

    public static function handle(): array
    {
        $invoice = self::requireModel(Invoice::class, 'invoice_id');

        if (!$invoice->canRecordPayment()) {
            throw new AjaxException('Payments cannot be recorded on this invoice.');
        }

        $amount = FormatUtils::parseAmount(self::optionalString('amount'));
        if ($amount === null || $amount <= 0) {
            throw new AjaxException('Please enter a valid payment amount.');
        }

        $balanceDue = (float) ($invoice->balance_due ?? 0);
        if ($amount > $balanceDue) {
            throw new AjaxException(
                'Amount cannot exceed the balance due (' . $invoice->formattedBalance() . ').'
            );
        }

        $referenceNote = self::optionalString('reference_note');
        $paidAt        = self::parseDate(self::optionalString('paid_at'));

        $result = InvoiceService::recordPayment($invoice, [
            'amount'         => $amount,
            'method'         => Payment::METHOD_OTHER,
            'reference_note' => $referenceNote ?: null,
            'paid_at'        => $paidAt ?: current_time('mysql'),
            'recorded_by'    => get_current_user_id(),
        ]);

        if (!$result['success']) {
            throw new AjaxException($result['message'] ?? 'Failed to record payment.');
        }

        return [
            'message'     => $result['message'],
            'payment_id'  => $result['payment_id'] ?? null,
            'receipt_ref' => $result['receipt_ref'] ?? null,
            'new_status'  => $invoice->status,
            'balance_due' => $invoice->formattedBalance(),
            'amount_paid' => $invoice->formattedTotal(),
        ];
    }


    /**
     * Parse date input. Appends current time to date-only values
     * so paid_at records the actual moment instead of midnight.
     */
    private static function parseDate(string $value): ?string
    {
        $v = trim($value);
        if ($v === '' || strtotime($v) === false) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return $v . ' ' . current_time('H:i:s');
        }
        return gmdate('Y-m-d H:i:s', strtotime($v));
    }
}

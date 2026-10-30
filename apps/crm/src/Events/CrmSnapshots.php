<?php
// src/Events/CrmSnapshots.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Events\Billing\CreditSnapshot;
use TSSG\Works\Events\Billing\PaymentSnapshot;

/**
 * The CRM's billing records as the plain snapshots core defines
 * (EVENTS.md), built the same way for a dispatch point (CrmEvents)
 * and for the catch-up walk (CrmBillingSource), so the revision a
 * listener hears is the one the walk computes. A batch resolves
 * its references in one read per table; a single record pays one
 * read each. Nothing here names a Books class.
 */
final class CrmSnapshots
{
    /** The one source type the CRM issues. */
    public const SOURCE_INVOICE = 'invoice';

    // -- Invoices

    public static function invoice(Invoice $invoice): BillingDocumentSnapshot
    {
        return self::invoices([$invoice])[0];
    }

    /**
     * @param Invoice[] $invoices
     * @return list<BillingDocumentSnapshot>
     */
    public static function invoices(array $invoices): array
    {
        if ($invoices === []) {
            return [];
        }

        $lines = (new InvoiceLineItemRepository())->findByInvoiceIds(
            array_map(static fn(Invoice $invoice): int => (int) $invoice->id, $invoices)
        );
        $refs  = self::references(array_map(
            static fn(Invoice $invoice): int => (int) ($invoice->consolidated_into_id ?? 0),
            $invoices
        ));

        $out = [];
        foreach ($invoices as $invoice) {
            $out[] = self::document($invoice, $lines[(int) $invoice->id] ?? [], $refs);
        }

        return $out;
    }

    /**
     * One invoice as the ledger sees it. The CRM taxes an invoice
     * at one rate, so every line carries that rate and its own
     * amount at it; the invoice's tax is the total after the
     * discount, so the lines' sum can exceed it by the discount's
     * share. item_id waits for the Library (CRM_V2.md, section 12).
     *
     * @param array<int, object> $items
     * @param array<int, string> $refs invoice id => reference
     */
    private static function document(Invoice $invoice, array $items, array $refs): BillingDocumentSnapshot
    {
        $rate  = self::money($invoice->tax_rate ?? 0);
        $taxed = (float) $rate > 0;
        $lines = [];

        foreach ($items as $item) {
            $amount  = self::money($item->amount ?? 0);
            $byRate  = !empty($item->use_quantity_rate);
            $lines[] = [
                'kind'        => (string) ($item->rate_basis ?: 'flat'),
                'description' => trim((string) ($item->title ?? '')),
                'quantity'    => $byRate ? self::money($item->quantity ?? 0) : '',
                'rate'        => $byRate ? self::money($item->rate ?? 0) : '',
                'amount'      => $amount,
                'taxable'     => $taxed,
                'tax_rate'    => $taxed ? $rate : '0.00',
                'tax_amount'  => $taxed ? self::money((float) $amount * (float) $rate / 100) : '0.00',
                'item_id'     => null,
            ];
        }

        $consolidated = (int) ($invoice->consolidated_into_id ?? 0);

        return new BillingDocumentSnapshot(
            sourceType:       self::SOURCE_INVOICE,
            id:               (int) $invoice->id,
            reference:        (string) ($invoice->reference_number ?? ''),
            clientId:         (int) ($invoice->client_id ?? 0),
            contactId:        $invoice->contact_id ? (int) $invoice->contact_id : null,
            status:           (string) ($invoice->status ?? ''),
            issueDate:        self::day($invoice->issue_date ?? null),
            dueDate:          self::day($invoice->due_date ?? null),
            currency:         $invoice->effectiveCurrency(),
            lines:            $lines,
            subtotal:         self::money($invoice->subtotal ?? 0),
            discount:         self::money($invoice->effectiveDiscount()),
            tax:              self::money($invoice->tax_amount ?? 0),
            total:            self::money($invoice->total ?? 0),
            depositApplied:   self::money($invoice->deposit_applied ?? 0),
            creditsApplied:   self::money($invoice->credits_applied ?? 0),
            balanceDue:       self::money($invoice->balance_due ?? 0),
            isRecurring:      !empty($invoice->is_recurring),
            isDeposit:        !empty($invoice->is_deposit),
            consolidatedInto: $consolidated > 0 ? ($refs[$consolidated] ?? null) : null,
            updatedAt:        (string) ($invoice->updated_at ?? ''),
        );
    }

    // -- Payments

    public static function payment(Payment $payment): PaymentSnapshot
    {
        return self::payments([$payment])[0];
    }

    /**
     * A refund's amount comes out negative whatever sign the row
     * stores, so the ledger reads the two kinds as one signed list.
     *
     * @param Payment[] $payments
     * @return list<PaymentSnapshot>
     */
    public static function payments(array $payments): array
    {
        if ($payments === []) {
            return [];
        }

        $refs  = self::references(array_map(static fn(Payment $payment): int => (int) $payment->invoice_id, $payments));
        $notes = self::creditReferences(array_map(
            static fn(Payment $payment): int => (int) ($payment->refund_credit_note_id ?? 0),
            $payments
        ));

        $out = [];
        foreach ($payments as $payment) {
            $amount = self::money($payment->amount ?? 0);
            $out[]  = new PaymentSnapshot(
                id:                  (int) $payment->id,
                invoiceId:           (int) $payment->invoice_id,
                invoiceReference:    $refs[(int) $payment->invoice_id] ?? '',
                amount:              $payment->type === Payment::TYPE_REFUND ? '-' . ltrim($amount, '-') : $amount,
                method:              (string) ($payment->method ?? ''),
                status:              (string) ($payment->status ?? ''),
                paidAt:              self::text($payment->paid_at ?? null),
                stripeSessionId:     self::text($payment->stripe_session_id ?? null),
                stripePaymentIntent: self::text($payment->stripe_payment_intent ?? null),
                stripeRefundId:      self::text($payment->stripe_refund_id ?? null),
                recordedBy:          $payment->recorded_by ? (int) $payment->recorded_by : null,
                refundKind:          self::text($payment->refund_kind ?? null),
                creditNoteReference: $notes[(int) ($payment->refund_credit_note_id ?? 0)] ?? null,
                updatedAt:           (string) ($payment->updated_at ?? ''),
            );
        }

        return $out;
    }

    // -- Credit notes

    public static function creditNote(CreditNote $note): CreditSnapshot
    {
        return self::creditNotes([$note])[0];
    }

    /**
     * @param CreditNote[] $notes
     * @return list<CreditSnapshot>
     */
    public static function creditNotes(array $notes): array
    {
        if ($notes === []) {
            return [];
        }

        $invoiceIds = [];
        foreach ($notes as $note) {
            $invoiceIds[] = (int) ($note->source_invoice_id ?? 0);
            $invoiceIds[] = (int) ($note->applied_invoice_id ?? 0);
        }

        $refs    = self::references($invoiceIds);
        $refunds = (new PaymentRepository())->refundKeysForCreditNotes(
            array_map(static fn(CreditNote $note): int => (int) $note->id, $notes)
        );

        $out = [];
        foreach ($notes as $note) {
            $source  = (int) ($note->source_invoice_id ?? 0);
            $applied = (int) ($note->applied_invoice_id ?? 0);
            $out[]   = new CreditSnapshot(
                id:                      (int) $note->id,
                reference:               (string) ($note->reference_number ?? ''),
                clientId:                (int) ($note->client_id ?? 0),
                amount:                  self::money($note->amount ?? 0),
                status:                  (string) ($note->status ?? ''),
                sourceInvoiceReference:  $source > 0 ? ($refs[$source] ?? null) : null,
                appliedInvoiceReference: $applied > 0 ? ($refs[$applied] ?? null) : null,
                refundPaymentId:         $refunds[(int) $note->id] ?? null,
                reason:                  self::text($note->reason ?? null),
                updatedAt:               (string) ($note->updated_at ?? ''),
            );
        }

        return $out;
    }

    // -- Lookups

    /**
     * Invoice references by id, in one read.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    private static function references(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return [];
        }

        $refs = [];
        foreach ((new InvoiceRepository())->findByIds($ids) as $invoice) {
            $refs[(int) $invoice->id] = (string) ($invoice->reference_number ?? '');
        }

        return $refs;
    }

    /**
     * Credit note references by id, in one read.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    private static function creditReferences(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return [];
        }

        $refs = [];
        foreach ((new CreditNoteRepository())->findByIds($ids) as $note) {
            $refs[(int) $note->id] = (string) ($note->reference_number ?? '');
        }

        return $refs;
    }

    // -- Values

    /** Money as a two-decimal string, the way every snapshot carries it. */
    public static function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** A date as Y-m-d, or null for none or a zero date. */
    public static function day(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null || str_starts_with($value, '0000') ? null : substr($value, 0, 10);
    }

    private static function text(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}

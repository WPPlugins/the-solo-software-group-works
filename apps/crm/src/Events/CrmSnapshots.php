<?php
// src/Events/CrmSnapshots.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Events\Billing\CreditSnapshot;
use TSSG\Works\Events\Billing\PaymentSnapshot;
use TSSG\Works\Utils\CalculationUtils;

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
        // The invoices each one was consolidated into and, for a
        // deposit, the one it is applied to, read in one batch.
        $refs  = self::references(array_merge(
            array_map(static fn(Invoice $invoice): int => (int) ($invoice->consolidated_into_id ?? 0), $invoices),
            array_map(static fn(Invoice $invoice): int => (int) ($invoice->parent_invoice_id ?? 0), $invoices)
        ));
        // A deposit's write-off refunds (snapshot version 3), read in one
        // batch for the deposits among them.
        $writeOffs = (new PaymentRepository())->writeOffsByInvoice(array_map(
            static fn(Invoice $invoice): int => !empty($invoice->is_deposit) ? (int) $invoice->id : 0,
            $invoices
        ));
        // The invoices a merge folded into each one (version 3).
        $originals = (new InvoiceRepository())->originalsByConsolidated(
            array_map(static fn(Invoice $invoice): int => (int) $invoice->id, $invoices)
        );
        // The invoices whose balance a Previous Balance line carries
        // (version 5), with the invoice each says carries it.
        $carried = self::carriedSources($lines);
        // The job each one bills (version 6).
        $jobs = (new InvoiceRepository())->jobsBilled($invoices);

        $out = [];
        foreach ($invoices as $invoice) {
            $out[] = self::document($invoice, $lines[(int) $invoice->id] ?? [], $refs, $writeOffs, $originals[(int) $invoice->id] ?? [], $carried, $jobs[(int) $invoice->id] ?? 0);
        }

        return $out;
    }

    /**
     * One invoice as the ledger sees it. Each line carries what the
     * invoice charged it (snapshot version 4, CRM_V2.md section 11):
     * whether it was taxed, at what rate, and its stored share of the
     * invoice's tax, so the lines sum to the invoice's tax to the
     * cent. A taxed line also carries tax_base, the amount it was
     * taxed on, and tax_rate_ref where its rate is a named one; a
     * line that is not a typed one carries line_kind. A key joins a
     * line only when it carries a value and an untaxed line reads as
     * it did in version 3, so an untaxed invoice of typed lines keeps
     * its revision. item_id is the Library item the line was picked
     * from (version 6, section 12), null on a line nobody picked one
     * for, as it has read since version 1; the job the invoice bills
     * rides the document and joins its fingerprint only when there is
     * one, so an invoice with no item and no job keeps its revision
     * too.
     * A Previous Balance line whose carry is in effect names the
     * invoice it carries in carried_from (version 5), and by id in
     * carried_from_id (version 7, outside the fingerprint): the ledger
     * moves that invoice's receivable here and books no sale for the
     * line, and the id names the leg where the invoice has no posting
     * for its reference to resolve through.
     * The key joins only then, so an unsent line's follow and a line
     * whose invoice no longer says this one carries it read as lines.
     * A deposit names the invoice it is applied to, trashed or not
     * (snapshot version 2); a hard-deleted one has nulled the link. A
     * deposit carries its write-off refunds (version 3); every other
     * document carries 0.00.
     *
     * @param array<int, object> $items
     * @param array<int, string> $refs      invoice id => reference
     * @param array<int, float>  $writeOffs deposit id => write-off refunds
     * @param list<int>          $originals the invoices merged into this one
     * @param array<int, array{reference: string, into: int}> $carried an invoice a line carries => its reference and the invoice it says carries it
     * @param int                $jobId     the job the invoice bills, 0 for none
     */
    private static function document(Invoice $invoice, array $items, array $refs, array $writeOffs = [], array $originals = [], array $carried = [], int $jobId = 0): BillingDocumentSnapshot
    {
        $lines = [];

        foreach ($items as $item) {
            $byRate = !empty($item->use_quantity_rate);
            $rate   = CalculationUtils::percentString($item->tax_rate ?? 0);
            $taxed  = !empty($item->taxable) && $rate !== '0.0000';
            $kind   = (string) ($item->line_kind ?: 'text');
            $ref    = trim((string) ($item->tax_rate_ref ?? ''));
            $picked = (int) ($item->library_item_id ?? 0);

            $line = [
                'kind'        => (string) ($item->rate_basis ?: 'flat'),
                'description' => trim((string) ($item->title ?? '')),
                'quantity'    => $byRate ? self::money($item->quantity ?? 0) : '',
                'rate'        => $byRate ? self::money($item->rate ?? 0) : '',
                'amount'      => self::money($item->amount ?? 0),
                'taxable'     => $taxed,
                'tax_rate'    => $taxed ? $rate : '0.00',
                'tax_amount'  => $taxed ? self::money($item->tax_amount ?? 0) : '0.00',
                'item_id'     => $picked > 0 ? $picked : null,
            ];

            if ($kind !== 'text') {
                $line['line_kind'] = $kind;
            }
            if ($taxed && $ref !== '') {
                $line['tax_rate_ref'] = $ref;
            }
            if ($taxed) {
                $line['tax_base'] = self::money($item->tax_base ?? 0);
            }
            if ($kind === InvoiceLineItem::KIND_CARRY_FORWARD) {
                $from = $carried[(int) ($item->carried_from_id ?? 0)] ?? null;
                if ($from !== null && $from['into'] === (int) $invoice->id && $from['reference'] !== '') {
                    $line['carried_from']    = $from['reference'];
                    $line['carried_from_id'] = (int) $item->carried_from_id;
                }
            }

            $lines[] = $line;
        }

        $consolidated = (int) ($invoice->consolidated_into_id ?? 0);
        $parent       = (int) ($invoice->parent_invoice_id ?? 0);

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
            parentInvoiceId:  $parent > 0 ? $parent : null,
            parentReference:  $parent > 0 ? ($refs[$parent] ?? null) : null,
            writtenOff:       self::money(!empty($invoice->is_deposit) ? ($writeOffs[(int) $invoice->id] ?? 0) : 0),
            consolidatedFrom: $originals,
            jobId:            $jobId > 0 ? $jobId : null,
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
                // A row with no paid time is dated by its creation, never
                // by its last update: a merge's move updates the row.
                paidAt:              self::text($payment->paid_at ?? null) ?? self::text($payment->created_at ?? null),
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
                sourceKind:              self::text($note->source_kind ?? null),
                refundMethod:            self::text($note->refund_method ?? null),
                sourceInvoiceId:         $source > 0 ? $source : null,
                appliedInvoiceId:        $applied > 0 ? $applied : null,
                // The day the credit arose: the day written on one
                // brought in from another product or made by a split,
                // else the day its row was created. Nothing else on a
                // note says it once the note has been applied or
                // refunded.
                issuedOn:                $note->issuedDay() ?: null,
                splitFromId:             (int) ($note->split_from_id ?? 0) ?: null,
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
     * The invoices the Previous Balance lines of a batch carry, in one
     * read: each one's reference and the invoice it says carries it.
     *
     * @param array<int, array<int, object>> $lines invoice id => its lines
     * @return array<int, array{reference: string, into: int}>
     */
    private static function carriedSources(array $lines): array
    {
        $ids = [];
        foreach ($lines as $items) {
            foreach ($items as $item) {
                if ((string) ($item->line_kind ?? '') === InvoiceLineItem::KIND_CARRY_FORWARD && (int) ($item->carried_from_id ?? 0) > 0) {
                    $ids[] = (int) $item->carried_from_id;
                }
            }
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach ((new InvoiceRepository())->findByIds($ids) as $earlier) {
            $out[(int) $earlier->id] = [
                'reference' => (string) ($earlier->reference_number ?? ''),
                'into'      => (float) ($earlier->carried_forward ?? 0) > 0.004 ? (int) ($earlier->carried_into_id ?? 0) : 0,
            ];
        }

        return $out;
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

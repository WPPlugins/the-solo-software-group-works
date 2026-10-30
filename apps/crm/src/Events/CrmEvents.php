<?php
// src/Events/CrmEvents.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Payment;
use TSSG\Works\Crm\Providers\CrmParty;
use TSSG\Works\Events\AbstractDomainEvent;
use TSSG\Works\Events\Billing\ClientCreated;
use TSSG\Works\Events\Billing\CreditNoteApplied;
use TSSG\Works\Events\Billing\CreditNoteIssued;
use TSSG\Works\Events\Billing\CreditNoteRefunded;
use TSSG\Works\Events\Billing\CreditNoteVoided;
use TSSG\Works\Events\Billing\InvoiceDeleted;
use TSSG\Works\Events\Billing\InvoiceEdited;
use TSSG\Works\Events\Billing\InvoiceIssued;
use TSSG\Works\Events\Billing\InvoiceVoided;
use TSSG\Works\Events\Billing\PaymentRecorded;
use TSSG\Works\Events\Billing\PaymentRefunded;
use TSSG\Works\Events\Billing\PromoRedeemed;
use TSSG\Works\Events\Events;
use TSSG\Works\Model\AbstractModel;

/**
 * The CRM's dispatch points (EVENTS.md, The events; CRM_V2.md,
 * section 4): each announces a committed write as the typed event
 * core declares, carrying a snapshot (CrmSnapshots) and never a
 * model. The invoice events ride the model's own save() and
 * delete(), so every path that issues, edits, voids or removes an
 * invoice announces it; the payment, credit and promo events are
 * called from the service that made the write, after it; the
 * client event from the draft-promotion listener. Nothing here
 * reads a request or sends a message.
 */
final class CrmEvents
{
    /**
     * The row columns whose change makes an issued invoice a new
     * revision. The lines ride the snapshot and change the row's
     * totals when they change money; a line's wording alone does
     * not, and the catch-up walk carries that to Books.
     */
    private const INVOICE_ROW_FIELDS = [
        'client_id', 'issue_date', 'due_date', 'currency', 'subtotal',
        'discount_amount', 'discount_is_percent', 'tax_amount', 'total',
        'is_recurring', 'is_deposit',
    ];

    // -- Invoices

    /**
     * After Invoice::save(): issued on the first leave from unsent,
     * voided on the move to cancelled or superseded, edited when an
     * issued invoice's row fields moved. A draft, an unsent invoice
     * and a status the row already had announce nothing. The void
     * carries the revision Books holds, which the status change
     * itself leaves as it was: status is no part of the fingerprint.
     *
     * @param array<string, mixed>|null $before the row as loaded; null for an insert
     */
    public static function invoiceSaved(Invoice $invoice, ?array $before): void
    {
        $status = (string) ($invoice->status ?? '');

        if ($invoice->isDraft() || !self::issued($status)) {
            return;
        }

        $wasIssued = $before !== null
            && empty($before['draft'])
            && self::issued((string) ($before['status'] ?? ''));

        if (!$wasIssued) {
            if (!self::voided($status)) {
                Events::dispatch(new InvoiceIssued(CrmSnapshots::invoice($invoice)));
            }

            return;
        }

        if (self::voided($status)) {
            if (!self::voided((string) ($before['status'] ?? ''))) {
                $snapshot = CrmSnapshots::invoice($invoice);
                Events::dispatch(new InvoiceVoided($snapshot, AbstractDomainEvent::revisionOf($snapshot->fingerprint())));
            }

            return;
        }

        if (self::rowRevision($before) !== self::rowRevision($invoice->toArray())) {
            Events::dispatch(new InvoiceEdited(CrmSnapshots::invoice($invoice)));
        }
    }

    /**
     * The revision Books holds for an issued invoice, read before a
     * delete while the lines are still there; null for a draft or
     * an unsent invoice, which Books never saw.
     */
    public static function invoiceRevision(Invoice $invoice): ?string
    {
        if ($invoice->isDraft() || !self::issued((string) ($invoice->status ?? ''))) {
            return null;
        }

        return AbstractDomainEvent::revisionOf(CrmSnapshots::invoice($invoice)->fingerprint());
    }

    /** After Invoice::delete() or forceDelete(), with the revision read before it. */
    public static function invoiceDeleted(Invoice $invoice, ?string $revision): void
    {
        if ($revision === null) {
            return;
        }

        Events::dispatch(new InvoiceDeleted((int) $invoice->id, (string) ($invoice->reference_number ?? ''), $revision));
    }

    // -- Payments

    public static function paymentRecorded(Payment $payment): void
    {
        Events::dispatch(new PaymentRecorded(CrmSnapshots::payment($payment)));
    }

    public static function paymentRefunded(Payment $refund): void
    {
        Events::dispatch(new PaymentRefunded(CrmSnapshots::payment($refund)));
    }

    // -- Credit notes

    public static function creditNoteIssued(CreditNote $credit): void
    {
        Events::dispatch(new CreditNoteIssued(CrmSnapshots::creditNote($credit)));
    }

    /** $amount is signed: the credit's amount when it lands on the invoice, its negative when it is taken off. */
    public static function creditNoteApplied(CreditNote $credit, Invoice $invoice, float $amount): void
    {
        Events::dispatch(new CreditNoteApplied(
            CrmSnapshots::creditNote($credit),
            (string) ($invoice->reference_number ?? ''),
            CrmSnapshots::money($amount)
        ));
    }

    /** The revision Books holds for a credit, read before a void: its status is part of the fingerprint. */
    public static function creditRevision(CreditNote $credit): string
    {
        return AbstractDomainEvent::revisionOf(CrmSnapshots::creditNote($credit)->fingerprint());
    }

    public static function creditNoteVoided(CreditNote $credit, string $previousRevision): void
    {
        Events::dispatch(new CreditNoteVoided(CrmSnapshots::creditNote($credit), $previousRevision));
    }

    /** $paymentId is the refund row that cashed the credit out, 0 when none was written. */
    public static function creditNoteRefunded(CreditNote $credit, int $paymentId): void
    {
        Events::dispatch(new CreditNoteRefunded(
            CrmSnapshots::creditNote($credit),
            $paymentId,
            CrmSnapshots::money($credit->amount ?? 0)
        ));
    }

    // -- Promo codes and clients

    /** @param array<string, mixed> $result PromoCodeService::validate()'s answer for the code applied */
    public static function promoRedeemed(array $result, AbstractModel $record): void
    {
        Events::dispatch(new PromoRedeemed(
            (int) ($result['promo_code_id'] ?? 0),
            (string) ($result['code'] ?? ''),
            CrmSnapshots::money($result['amount'] ?? 0),
            self::recordType($record),
            (int) $record->id
        ));
    }

    /** A client that just left its draft, as the party Books will see (CrmParty). */
    public static function clientCreated(AbstractClient $client): void
    {
        $party = (new CrmParty())->find((int) $client->id);

        if ($party !== null) {
            Events::dispatch(new ClientCreated($party));
        }
    }

    // -- Values

    private static function issued(string $status): bool
    {
        return $status !== '' && $status !== Invoice::STATUS_UNSENT;
    }

    private static function voided(string $status): bool
    {
        return in_array($status, [Invoice::STATUS_CANCELLED, Invoice::STATUS_SUPERSEDED], true);
    }

    /** The revision of the row fields alone, normalised the way the snapshot carries them. */
    private static function rowRevision(array $row): string
    {
        $fields = [];

        foreach (self::INVOICE_ROW_FIELDS as $field) {
            $value = $row[$field] ?? null;

            $fields[$field] = match ($field) {
                'client_id'              => (int) $value,
                'issue_date', 'due_date' => CrmSnapshots::day($value),
                'currency'               => strtoupper((string) ($value ?? '')),
                'discount_is_percent',
                'is_recurring',
                'is_deposit'             => !empty($value),
                default                  => CrmSnapshots::money($value ?? 0),
            };
        }

        return AbstractDomainEvent::revisionOf($fields);
    }

    /** The record's kind as a plain word: invoice, quote, and the proposal subtypes by their own names. */
    private static function recordType(AbstractModel $record): string
    {
        $class = get_class($record);
        $short = strrchr($class, '\\');

        return strtolower($short === false ? $class : substr($short, 1));
    }
}

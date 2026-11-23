<?php
// src/Providers/CrmBillingSource.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Crm\Components\DueDatePreset;
use TSSG\Works\Crm\Events\CrmSnapshots;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceLineItemRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Service\InvoiceCreationService;
use TSSG\Works\Crm\Service\ServicePlanService;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;
use TSSG\Works\Utils\Money;

/**
 * The CRM's billing as Books reads it (EVENTS.md, "The walk"):
 * issued invoices, payments and credit notes changed after a
 * cursor, in (updated_at, id) order, each as the plain snapshot
 * core defines (CrmSnapshots, the builders the dispatch points use
 * too) and never a model. A cursor is "<updated_at>|<id>" of the
 * last row handed out, '' (or anything else) from the start, and
 * a page that comes back empty hands the cursor back unchanged.
 * Drafts and the trash are left out, as the accounting exports
 * leave them out. Reached through
 * Apps::provider(BillingSource::class); nothing in Books names
 * this class.
 */
final class CrmBillingSource implements BillingSource
{
    /** The one source type the CRM issues. */
    public const SOURCE_INVOICE = CrmSnapshots::SOURCE_INVOICE;

    /** Where an empty cursor starts. */
    private const FLOOR = '1970-01-01 00:00:00';

    public function changedSince(string $cursor, int $limit): array
    {
        [$at, $id] = self::parse($cursor);
        $invoices  = (new InvoiceRepository())->changedSince($at, $id, $limit);

        return [CrmSnapshots::invoices($invoices), self::after($invoices, $cursor)];
    }

    public function deletedSince(string $cursor, int $limit): array
    {
        [$at, $id] = self::parse($cursor);
        $rows      = (new InvoiceRepository())->deletedSince($at, $id, $limit);
        $last      = $rows === [] ? null : $rows[count($rows) - 1];

        return [
            array_map(static fn(array $row): array => [self::SOURCE_INVOICE, $row['id']], $rows),
            $last ? $last['deleted_at'] . '|' . $last['id'] : $cursor,
        ];
    }

    public function snapshot(string $sourceType, int $sourceId): ?BillingDocumentSnapshot
    {
        if ($sourceType !== self::SOURCE_INVOICE || $sourceId <= 0) {
            return null;
        }

        $invoice = (new InvoiceRepository())->findLive($sourceId);

        return $invoice ? CrmSnapshots::invoice($invoice) : null;
    }

    public function paymentsSince(string $cursor, int $limit): array
    {
        [$at, $id] = self::parse($cursor);
        $payments  = (new PaymentRepository())->changedSince($at, $id, $limit);

        return [CrmSnapshots::payments($payments), self::after($payments, $cursor)];
    }

    public function creditsSince(string $cursor, int $limit): array
    {
        [$at, $id] = self::parse($cursor);
        $notes     = (new CreditNoteRepository())->changedSince($at, $id, $limit);

        return [CrmSnapshots::creditNotes($notes), self::after($notes, $cursor)];
    }

    public function openReceivables(): array
    {
        return (new InvoiceRepository())->openReceivables();
    }

    /**
     * Issued deposits no live invoice uses, as snapshots beside the
     * state of the invoice each was applied to
     * (InvoiceRepository::findUnappliedDeposits()).
     */
    public function unappliedDeposits(?int $clientId = null): array
    {
        $rows      = (new InvoiceRepository())->findUnappliedDeposits($clientId);
        $snapshots = CrmSnapshots::invoices(array_column($rows, 'invoice'));

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = ['deposit' => $snapshots[$i], 'parent_state' => $row['parent_state']];
        }

        return $out;
    }

    /**
     * A client's credit notes, voided ones included, oldest first, so
     * the ledger can count each credit's receivable legs toward the
     * invoices it was drawn from and applied to.
     */
    public function creditsForClient(int $clientId): array
    {
        $notes = (new CreditNoteRepository())->findByClient($clientId);

        return CrmSnapshots::creditNotes(array_reverse($notes));
    }

    /**
     * The client's carried balances in effect, as pairs of references:
     * the invoice whose balance moved and the invoice carrying it, so
     * the ledger can count the receivable the carrying invoice's entry
     * moved toward the invoice it came from.
     */
    public function carriedForClient(int $clientId): array
    {
        return (new InvoiceRepository())->carriedForClient($clientId);
    }

    /**
     * What a ledger starting on a day would read, from four counts
     * the repositories keep: the documents dated on or after it, the
     * invoices and credit notes from before it that come in as
     * opening balances, everything older that it never reads, and the
     * first invoice's date. A day that is not a date counts nothing.
     */
    public function countsFrom(string $date): array
    {
        $invoices = new InvoiceRepository();

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [
                'invoices'       => 0,
                'payments'       => 0,
                'credits'        => 0,
                'open_before'    => 0,
                'credits_before' => 0,
                'before'         => 0,
                'earliest'       => $invoices->earliestIssued(),
            ];
        }

        $issued   = $invoices->countsFrom($date);
        $payments = (new PaymentRepository())->countsFrom($date);
        $credits  = (new CreditNoteRepository())->countsFrom($date);

        return [
            'invoices'       => $issued['from'],
            'payments'       => $payments['from'],
            'credits'        => $credits['from'],
            'open_before'    => $issued['open_before'],
            'credits_before' => $credits['held_before'],
            'before'         => $issued['settled_before'] + $payments['before'] + $credits['done_before'],
            'earliest'       => $invoices->earliestIssued(),
        ];
    }

    // -- Cursors

    /** @return array{0: string, 1: int} the stamp and id a cursor names, or the start */
    private static function parse(string $cursor): array
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $cursor, $match)) {
            return [self::FLOOR, 0];
        }

        return [$match[1], (int) $match[2]];
    }

    /** The cursor after a page: its last row's stamp and id, or the one given when the page is empty. */
    private static function after(array $rows, string $cursor): string
    {
        if ($rows === []) {
            return $cursor;
        }

        $last = $rows[count($rows) - 1];

        return (string) $last->updated_at . '|' . (int) $last->id;
    }

    /**
     * The bills the repeating sources will make through a day, stepped
     * as the generator steps them (Invoice::computeNextGenerationDate())
     * and stopped where it stops them: at a linked service's contract
     * end, a metered plan allowed the one bill after it that its last
     * period's work owes (GenerateRecurringInvoices::advanceSource()).
     * A day already past is today's, since the generator makes a
     * missed bill on its next run. Each is priced as its source stands,
     * less the Previous Balance and late fee lines a generated invoice
     * never copies; a metered plan's template is an estimate.
     */
    public function recurringAhead(string $from, string $through): array
    {
        $rows  = [];
        $lines = new InvoiceLineItemRepository();

        foreach ((new InvoiceRepository())->findRecurringScheduled($through) as $source) {
            if (!$source->canGenerate()) {
                continue;
            }

            $end = null;
            if ($source->recurring_service_id) {
                $service = Service::find((int) $source->recurring_service_id);
                if (!$service instanceof Service || $service->isDeleted()) {
                    continue;
                }
                $end = $service->contract_end ? (string) $service->contract_end : null;
            }

            // Service plans are paid; on the free build no source is metered.
            $metered  = class_exists(ServicePlanService::class) && ServicePlanService::meteredPlanForSource($source) !== null;
            $amount   = self::billedAmount($source, $lines);
            $preset   = $source->due_date_preset ?: DueDatePreset::defaultPreset();
            $currency = (string) ($source->currency ?: 'USD');
            $day      = (string) $source->next_generation_date;
            $previous = null;

            // A cadence reaches the horizon in at most a year of weeks;
            // the cap keeps a source with a broken frequency from
            // stepping for ever.
            for ($step = 0; $day !== '' && $day <= $through && $step < 60; $step++) {
                // The day already scheduled is made whatever it is; a
                // later one past the contract end only as a metered
                // plan's last bill.
                if ($previous !== null && $end !== null && $day > $end && !($metered && $previous <= $end)) {
                    break;
                }

                $made   = max($day, $from);
                $rows[] = [
                    'reference' => (string) ($source->reference_number ?? ''),
                    'client_id' => (int) $source->client_id,
                    'date'      => $made,
                    'due_date'  => InvoiceCreationService::computeDueDate($made, $preset) ?? $made,
                    'amount'    => $amount->toDecimal(),
                    'currency'  => $currency,
                    'estimate'  => $metered,
                    'url'       => $source->adminEditUrl(),
                ];

                if ($end !== null && $day > $end) {
                    break;
                }

                $previous = $day;
                $day      = (string) $source->computeNextGenerationDate($day);
            }
        }

        usort($rows, static fn(array $a, array $b): int => [$a['due_date'], $a['reference']] <=> [$b['due_date'], $b['reference']]);

        return $rows;
    }

    /** A source's total less the lines a generated invoice leaves behind. */
    private static function billedAmount(Invoice $source, InvoiceLineItemRepository $lines): Money
    {
        $currency = (string) ($source->currency ?: 'USD');
        $amount   = Money::fromDecimal((string) ($source->total ?? '0'), $currency);

        foreach ($lines->findByInvoice((int) $source->id) as $line) {
            if ($line->is_carry_forward || $line->isLateFee()) {
                $amount = $amount->minus(Money::fromDecimal((string) ($line->amount ?? '0'), $currency));
            }
        }

        return $amount->isNegative() ? Money::ofMinor(0, $currency) : $amount;
    }
}

<?php
// src/Providers/CrmBillingSource.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Crm\Events\CrmSnapshots;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Events\Billing\BillingDocumentSnapshot;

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
}

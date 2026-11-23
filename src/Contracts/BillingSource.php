<?php
// src/Contracts/BillingSource.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Events\Billing\BillingDocumentSnapshot;

/**
 * The billing documents of an app, as snapshots, for the app that
 * posts them to a ledger. The CRM implements it over its invoice,
 * payment and credit note repositories and lists the class in
 * CrmApp::provides(); Books asks Apps::provider(BillingSource::class)
 * and never names a CRM class. Every cursor is opaque to the
 * caller: the implementation pages by (updated_at, id), excludes
 * drafts and trash, and hands back the cursor to continue from
 * (EVENTS.md, The walk).
 */
interface BillingSource
{
    /** The source type that asks for an invoice by one of its lines. */
    public const SOURCE_INVOICE_LINE = 'invoice_line';

    /**
     * Billing documents changed after the cursor, oldest first.
     *
     * @return array{0: list<BillingDocumentSnapshot>, 1: string} the snapshots and the next cursor
     */
    public function changedSince(string $cursor, int $limit): array;

    /**
     * Source keys deleted after the cursor.
     *
     * @return array{0: list<array{0: string, 1: int}>, 1: string} [source type, source id] pairs and the next cursor
     */
    public function deletedSince(string $cursor, int $limit): array;

    /**
     * One document as it stands, by source type and id; null when
     * the source has no live record of it. SOURCE_INVOICE_LINE asks
     * for the invoice an invoice line belongs to, which is how Books
     * names the invoice a billed cost went on (Billables); a source
     * that does not know its lines answers null and Books says "an
     * invoice".
     */
    public function snapshot(string $sourceType, int $sourceId): ?BillingDocumentSnapshot;

    /** @return array{0: list<\TSSG\Works\Events\Billing\PaymentSnapshot>, 1: string} */
    public function paymentsSince(string $cursor, int $limit): array;

    /** @return array{0: list<\TSSG\Works\Events\Billing\CreditSnapshot>, 1: string} */
    public function creditsSince(string $cursor, int $limit): array;

    /**
     * Every open receivable, per client.
     *
     * @return list<array{client_id: int, reference: string, due_date: ?string, balance: string}>
     */
    public function openReceivables(): array;

    /**
     * Issued deposit invoices no live invoice uses: live (no draft, no
     * trash), not cancelled, superseded or refunded, and applied to no
     * invoice or to one in the trash, cancelled or superseded. A deposit
     * applied to an unsent invoice is applied. Oldest first; one
     * client's alone when $clientId is given (EVENTS.md, The walk).
     *
     * @return list<array{deposit: BillingDocumentSnapshot, parent_state: ?string}>
     *         parent_state is null when there is no invoice, else 'trashed', 'cancelled' or 'superseded'
     */
    public function unappliedDeposits(?int $clientId = null): array;

    /**
     * A client's credit notes, voided ones included, oldest first, so the
     * ledger can count each credit's receivable legs toward the invoices
     * it was drawn from and applied to (EVENTS.md, The walk).
     *
     * @return list<\TSSG\Works\Events\Billing\CreditSnapshot>
     */
    public function creditsForClient(int $clientId): array;

    /**
     * A client's carried balances in effect: each invoice whose unpaid
     * balance a later invoice carries as a Previous Balance line, with
     * the invoice carrying it, both by reference and oldest first. The
     * carrying invoice's entry moves the receivable inside its own
     * posting, so the ledger asks for the pairs to count that leg
     * toward the invoice it came from (EVENTS.md, The walk).
     *
     * @return list<array{from: string, into: string}>
     */
    public function carriedForClient(int $clientId): array;

    /**
     * What a ledger starting on $date would read, for the screen
     * that lets a person choose that date and for the progress of
     * the first walk after it: the invoices, the payments and the
     * credit notes dated on or after it; the invoices dated before it
     * that still owed something on it and the credit notes that arose
     * before it and were still on account on it, each of which comes
     * in as an opening balance; every other document older than it,
     * which the ledger never reads; and the first invoice's date. A
     * figure is a count of live documents as they stand, so a
     * document that changes while a walk runs moves it.
     *
     * @return array{invoices: int, payments: int, credits: int, open_before: int, credits_before: int, before: int, earliest: ?string}
     */
    public function countsFrom(string $date): array;

    /**
     * The invoices the app's repeating sources will make from $from
     * through $through, for a cash outlook (Books' modules/month-end.md
     * 5): one row a bill, the day it will be made, the day it will be
     * due, and its amount as the source stands today, a decimal
     * string. A source whose lines bill work as it is done (a metered
     * plan) answers its template's amount and says it is an estimate.
     * Nothing is made or changed by asking.
     *
     * @return list<array{reference: string, client_id: int, date: string, due_date: string, amount: string, currency: string, estimate: bool, url: string}>
     */
    public function recurringAhead(string $from, string $through): array;
}

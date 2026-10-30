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
}

<?php
// src/Contracts/Billables.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * Unbilled costs an invoice line may take, the fifth contract:
 * Books provides it and the CRM consumes it, the direction
 * TaxRates runs. A BillableLine carries a typed id, description,
 * price, date and a job reference only; cost, vendor, markup and
 * receipt never cross (ARCHITECTURE.md, The public boundary). With
 * Books absent the provider is null and the invoice editor shows
 * nothing.
 */
interface Billables
{
    /** @return list<\TSSG\Works\Events\Billing\BillableLine> unbilled lines for a client, optionally one job, oldest first */
    public function unbilled(int $clientId, ?int $jobId = null): array;

    /**
     * The invoice line took these costs; they leave the unbilled list
     * and lock until release().
     *
     * @param list<string> $billableIds BillableLine ids ('expense:31')
     */
    public function markBilled(array $billableIds, int $invoiceLineId): void;

    /** The invoice line was deleted; the expenses return to unbilled. */
    public function release(int $invoiceLineId): void;
}

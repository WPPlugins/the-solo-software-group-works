<?php
// src/Contracts/Party.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Events\Billing\PartySnapshot;

/**
 * Looks up the other side of a billing document: the CRM client an
 * invoice, payment or credit note belongs to, as the ledger app
 * sees it. The registry hands out one provider per interface, so
 * the provider is the finder and the per-client fields (display
 * name, business flag, email, billing address lines, tax exempt)
 * ride on PartySnapshot. The CRM implements it over AbstractClient
 * and HasAddresses; Books reads the snapshot and never a model.
 */
interface Party
{
    public function find(int $id): ?PartySnapshot;

    /** @return list<PartySnapshot> the closest matches on a name or an email, at most $limit */
    public function search(string $term, int $limit): array;

    /** The admin URL of the party's own record, or '' when it has none. */
    public function adminUrl(int $id): string;
}

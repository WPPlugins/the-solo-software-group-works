<?php
// src/Contracts/Party.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

use TSSG\Works\Events\Billing\JobSnapshot;
use TSSG\Works\Events\Billing\PartySnapshot;

/**
 * Looks up the other side of a billing document: the CRM client an
 * invoice, payment or credit note belongs to, as the ledger app
 * sees it. The registry hands out one provider per interface, so
 * the provider is the finder and the per-client fields (display
 * name, business flag, email, billing address lines, tax exempt)
 * ride on PartySnapshot, and a client's jobs ride on JobSnapshot
 * for the job field an expense or a journal line carries. jobs()
 * names the jobs a report found on posted lines, whatever became of
 * them since, and names() does the same for the clients, in one
 * read for a page of them, where find() builds one whole snapshot
 * at a time. The CRM implements it over AbstractClient and
 * HasAddresses; Books reads the snapshots and never a model.
 */
interface Party
{
    public function find(int $id): ?PartySnapshot;

    /**
     * @param list<int> $ids
     * @return array<int, string> the display names of those ids, by id, a trashed party included; an id nothing holds is left out
     */
    public function names(array $ids): array;

    /** @return list<PartySnapshot> the closest matches on a name or an email, at most $limit */
    public function search(string $term, int $limit): array;

    /** The admin URL of the party's own record, or '' when it has none. */
    public function adminUrl(int $id): string;

    /** @return list<JobSnapshot> the client's live jobs, newest first, for a select under a client field */
    public function jobsFor(int $clientId): array;

    /**
     * @param list<int> $ids
     * @return array<int, JobSnapshot> the jobs of those ids, by id, a trashed one included; an id nothing holds is left out
     */
    public function jobs(array $ids): array;
}

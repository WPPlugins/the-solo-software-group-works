<?php
// src/Providers/CrmParty.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\Party;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Events\Billing\JobSnapshot;
use TSSG\Works\Events\Billing\PartySnapshot;

/**
 * A client as the other side of a billing document, for Books
 * (ARCHITECTURE.md, "Addresses"): found by id or by a search on
 * the name and the email, as the plain PartySnapshot core defines.
 * A draft or trashed client is no party. The billing address is
 * the one in the billing role, else the primary one, as a document
 * prints it. A client's jobs cross as JobSnapshot for the job field
 * Books draws under a client, and jobs() and names() name the jobs
 * and the clients a report found on posted lines. Reached through
 * Apps::provider(Party::class).
 */
final class CrmParty implements Party
{
    /** How many ids one read of names() asks for, so the statement stays small on any host. */
    private const NAMES_PER_READ = 500;

    public function find(int $id): ?PartySnapshot
    {
        $client = AbstractClient::resolveById($id);

        return $client && !$client->isDeleted() && !$client->isDraft() ? $this->snapshot($client) : null;
    }

    /**
     * The display names of the clients of the ids given, by id. A
     * report of every open invoice names every client on it, and
     * find() costs a client's row, its address and its contact each
     * time; this reads the rows alone, five hundred to a statement
     * (AbstractClient::primeResolveCache()). A trashed client is
     * named, since what was posted for it outlives it; a draft never
     * reached a document, so it is left out with an id nothing holds.
     */
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        $out = [];

        foreach (array_chunk($ids, self::NAMES_PER_READ) as $chunk) {
            AbstractClient::primeResolveCache($chunk);

            foreach ($chunk as $id) {
                $client = AbstractClient::resolveById($id);
                $name   = $client && !$client->isDraft() ? trim((string) ($client->title ?? '')) : '';

                if ($name !== '') {
                    $out[$id] = $name;
                }
            }
        }

        return $out;
    }

    public function search(string $term, int $limit): array
    {
        $out = [];

        foreach (AbstractClient::search($term) as $client) {
            if (count($out) >= $limit) {
                break;
            }
            if (!$client->isDraft()) {
                $out[] = $this->snapshot($client);
            }
        }

        return $out;
    }

    public function adminUrl(int $id): string
    {
        return AbstractClient::resolveById($id)?->adminEditUrl() ?? '';
    }

    /**
     * The client's live jobs, newest first: untrashed and past
     * draft, projects and services alike, complete ones among them
     * because a cost lands on a project after it closes. The list
     * queries of a job repository span every type
     * (AbstractJobRepository), so the project one serves.
     */
    public function jobsFor(int $clientId): array
    {
        if ($clientId <= 0) {
            return [];
        }

        $out = [];
        foreach ((new ProjectRepository())->findByClient($clientId) as $job) {
            $out[] = $this->job($job);
        }

        return $out;
    }

    /**
     * The jobs of the ids given, by id. A trashed job is among them,
     * since a line posted for it outlives it and a report still has
     * to name it; a draft never reached a document, so it is left
     * out with an id nothing holds.
     */
    public function jobs(array $ids): array
    {
        $out = [];
        foreach ((new ProjectRepository())->findByIds($ids) as $job) {
            if ($job instanceof AbstractJob && !$job->isDraft()) {
                $out[(int) $job->id] = $this->job($job);
            }
        }

        return $out;
    }

    private function job(AbstractJob $job): JobSnapshot
    {
        return new JobSnapshot(
            id:        (int) $job->id,
            reference: trim((string) ($job->reference_number ?? '')),
            title:     trim((string) ($job->title ?? '')),
            type:      (string) ($job->type ?? ''),
            status:    (string) ($job->status ?? ''),
            clientId:  (int) ($job->client_id ?? 0),
        );
    }

    private function snapshot(AbstractClient $client): PartySnapshot
    {
        return new PartySnapshot(
            id:                  (int) $client->id,
            displayName:         trim((string) ($client->title ?? '')),
            isBusiness:          $client instanceof CommercialClient,
            email:               $client->recipientEmail(),
            billingAddressLines: $this->addressLines($client),
            taxExempt:           !empty($client->tax_exempt),
            taxRateRef:          trim((string) ($client->tax_rate_ref ?? '')) ?: null,
        );
    }

    /**
     * The street lines, the city line as Address::singleLine()
     * joins it, and the country when it is not the default.
     *
     * @return list<string>
     */
    private function addressLines(AbstractClient $client): array
    {
        $repo    = new AddressRepository();
        $address = $repo->findByRole((int) $client->id, 'billing')
            ?? $repo->findByRole((int) $client->id, $client->primaryAddressRole());

        if (!$address instanceof Address) {
            return [];
        }

        $country = trim((string) ($address->country ?? ''));
        $lines   = [
            (string) ($address->street ?? ''),
            (string) ($address->street_2 ?? ''),
            implode(' ', array_filter([$address->city, $address->state, $address->zip])),
            strtoupper($country) === 'US' ? '' : $country,
        ];

        return array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
    }
}

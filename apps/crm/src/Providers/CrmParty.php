<?php
// src/Providers/CrmParty.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Providers;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\Party;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Events\Billing\PartySnapshot;

/**
 * A client as the other side of a billing document, for Books
 * (ARCHITECTURE.md, "Addresses"): found by id or by a search on
 * the name and the email, as the plain PartySnapshot core defines.
 * A draft or trashed client is no party. The billing address is
 * the one in the billing role, else the primary one, as a document
 * prints it. Reached through Apps::provider(Party::class).
 */
final class CrmParty implements Party
{
    public function find(int $id): ?PartySnapshot
    {
        $client = AbstractClient::resolveById($id);

        return $client && !$client->isDeleted() && !$client->isDraft() ? $this->snapshot($client) : null;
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

    private function snapshot(AbstractClient $client): PartySnapshot
    {
        return new PartySnapshot(
            id:                  (int) $client->id,
            displayName:         trim((string) ($client->title ?? '')),
            isBusiness:          $client instanceof CommercialClient,
            email:               $client->recipientEmail(),
            billingAddressLines: $this->addressLines($client),
            taxExempt:           !empty($client->tax_exempt),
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

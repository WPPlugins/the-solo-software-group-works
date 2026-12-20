<?php
// src/Mail/ClientParties.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\MailParties;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Mail\Parties;

/**
 * The CRM's answer to who an address belongs to: its clients, their
 * contacts and client drafts (MAIL.md, Part 11, Who an address is).
 * All three are a client to Mail, listed under Clients.
 *
 * A contact is answered as the client it is on, under the contact's
 * own name: the conversation is with that client, and its card, its
 * records and where the conversation is filed are the client's. So
 * every answer names a client's class and id, and Mail needs to know
 * nothing of contacts.
 *
 * A client in the Trash is no one the business knows, and neither is
 * a contact of one. A lead, an inactive and an archived client are
 * all still clients.
 */
final class ClientParties implements MailParties
{
    // -- The contract

    public function byAddress(array $addresses): array
    {
        $found = [];

        foreach ((new ResidentialClientRepository())->mailRowsByEmails($addresses) as $row) {
            self::add($found, (int) $row['id'], $row, self::clientName($row));
        }

        foreach ((new ContactRepository())->mailRowsByEmails($addresses) as $row) {
            self::add($found, (int) $row['client_id'], $row, self::contactName($row));
        }

        return $found;
    }

    public function search(string $term, int $limit): array
    {
        $found = [];

        foreach ((new ResidentialClientRepository())->mailRowsLike($term, $limit) as $row) {
            self::add($found, (int) $row['id'], $row, self::clientName($row));
        }

        foreach ((new ContactRepository())->mailRowsLike($term, $limit) as $row) {
            self::add($found, (int) $row['client_id'], $row, self::contactName($row));
        }

        $matches = [];

        foreach ($found as $address => $parties) {
            foreach ($parties as $party) {
                $matches[] = $party + ['address' => (string) $address];
            }
        }

        return array_slice($matches, 0, max(0, $limit));
    }

    // -- A row as a party

    /**
     * Adds a row's client under the row's address, once: a client
     * whose own address a contact of theirs also keeps is answered
     * under the client's name.
     *
     * @param array<string, list<array{model: class-string, id: int, name: string, kind: string}>> $found by address
     * @param array<string, mixed> $row
     */
    private static function add(array &$found, int $clientId, array $row, string $name): void
    {
        $address = strtolower(trim((string) ($row['email'] ?? '')));
        $model   = (string) ($row['type'] ?? '') === 'commercial' ? CommercialClient::class : ResidentialClient::class;

        if ($address === '' || $clientId <= 0) {
            return;
        }

        foreach ($found[$address] ?? [] as $held) {
            if ($held['id'] === $clientId) {
                return;
            }
        }

        $found[$address][] = ['model' => $model, 'id' => $clientId, 'name' => $name, 'kind' => Parties::KIND_CLIENT];
    }

    /** A business by its name, a person by first and last name, as an email would carry it. */
    private static function clientName(array $row): string
    {
        $title = trim((string) ($row['title'] ?? ''));

        if ((string) ($row['type'] ?? '') === 'commercial') {
            return $title;
        }

        $name = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));

        return $name !== '' ? $name : $title;
    }

    /** A contact by first and last name, and by the client's where it has none. */
    private static function contactName(array $row): string
    {
        $name = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));

        return $name !== '' ? $name : trim((string) ($row['title'] ?? ''));
    }
}

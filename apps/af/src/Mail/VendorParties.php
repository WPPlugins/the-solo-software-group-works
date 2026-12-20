<?php
// src/Mail/VendorParties.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Contracts\MailParties;
use TSSG\Works\Mail\Parties;

/**
 * Books' answer to who an address belongs to: its vendors (core's
 * MAIL.md, Part 11, Who an address is). A vendor's mail is Other mail
 * and never a new sender's, and a vendor is offered in To to a person
 * who holds Books. Where one address is also a client's, the client
 * wins: core's Mail\Parties puts the answers in order, so nothing
 * here asks the CRM.
 *
 * An unnamed draft, a vendor in the Trash and a team member's own
 * vendor (the payee of their reimbursements) answer for nobody: the
 * first two are no one the business knows yet, and a teammate is
 * core's to answer, as Team. An archived vendor still answers, as an
 * archived client does. Both editions keep it, as they keep the To
 * search it serves.
 */
final class VendorParties implements MailParties
{
    // -- The contract

    public function byAddress(array $addresses): array
    {
        $found = [];

        foreach ((new VendorRepository())->mailRowsByEmails($addresses) as $row) {
            $address = strtolower(trim((string) ($row['email'] ?? '')));

            if ($address !== '') {
                $found[$address][] = self::party($row);
            }
        }

        return $found;
    }

    public function search(string $term, int $limit): array
    {
        $found = [];

        foreach ((new VendorRepository())->mailRowsLike($term, $limit) as $row) {
            $found[] = self::party($row) + ['address' => strtolower(trim((string) ($row['email'] ?? '')))];
        }

        return $found;
    }

    // -- The answer

    /**
     * @param array<string, mixed> $row
     * @return array{model: class-string, id: int, name: string, kind: string}
     */
    private static function party(array $row): array
    {
        return [
            'model' => Vendor::class,
            'id'    => (int) ($row['id'] ?? 0),
            'name'  => trim((string) ($row['name'] ?? '')),
            'kind'  => Parties::KIND_VENDOR,
        ];
    }
}

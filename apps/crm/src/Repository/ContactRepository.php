<?php
// src/Repository/ContactRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Database\Tables\MailItemTable;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for business contacts.
 *
 * Primary contact always sorts first (is_primary DESC).
 */
final class ContactRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_contacts';
    protected ?string $modelClass = Contact::class;

    /**
     * All non-deleted contacts for a client, primary first.
     *
     * @return Contact[]
     */
    public function findByClientId(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->sortBy('is_primary', 'DESC')
        );
    }

    /**
     * Every contact that keeps an address, whichever client it is
     * on, with trashed ones left out.
     *
     * @return Contact[]
     */
    public function findByEmail(string $email): array
    {
        // An empty address is nobody's; '' would read as "is null".
        if ($email === '') {
            return [];
        }

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('email', $email)
        );
    }

    /**
     * Every active contact whose number matches, digits only.
     *
     * The inbound handler needs this for the same reason clients
     * do: a commercial client's texts usually go to its primary
     * contact, so a STOP sent from that handset has to reach the
     * row whose tier gates the send. Without it the keyword
     * matched the company row or nothing at all.
     *
     * Matches the bare ten digits as well as the eleven-digit
     * form, because a number stored one way and dialled the other
     * is the same number.
     *
     * @return Contact[]
     */
    public function findActiveByPhone(string $phone, bool $withTrash = false): array
    {
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '' || strlen($digits) < 7) {
            return [];
        }

        $bare = (strlen($digits) === 11 && str_starts_with($digits, '1'))
            ? substr($digits, 1)
            : $digits;

        $query = $this->query();
        if (!$withTrash) {
            $query->excludeDeleted();
        }

        return $this->execute(
            $query
                ->wherePrepared('(phone_clean = %s OR phone_clean = %s)', $digits, $bare)
                ->sortBy('id', 'ASC')
        );
    }

    /**
     * How many active contacts hold a number but no consent.
     *
     * Feeds the count on the Apply action beside the attestation.
     * A bulk grant should say how many records it is about to
     * touch before it touches them.
     */
    public function countUnconsentedWithPhone(): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('sms_consent_tier', 'none')
                ->where("phone_clean IS NOT NULL AND phone_clean != ''")
        );
    }

    /**
     * Active contacts holding a number but no consent, oldest
     * first, in pages. The bulk grant walks these rather than
     * loading every one, because it writes a ledger row per
     * record and a large install would otherwise build the whole
     * set in memory before writing anything.
     *
     * @return Contact[]
     */
    public function findUnconsentedWithPhone(int $limit, int $offset = 0): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('sms_consent_tier', 'none')
                ->where("phone_clean IS NOT NULL AND phone_clean != ''")
                ->sortBy('id', 'ASC')
                ->limit($limit)
                ->offset($offset)
        );
    }

    /**
     * Clear is_primary on all contacts for a client.
     */
    public function clearPrimary(int $clientId): void
    {
        $this->executeUpdate(
            $this->query()->filter('client_id', $clientId),
            ['is_primary' => 0]
        );
    }

    /**
     * Set a specific contact as primary.
     */
    public function setPrimary(int $clientId, int $contactId): bool
    {
        $this->clearPrimary($clientId);

        return $this->executeUpdate(
            $this->query()
                ->filter('id', $contactId)
                ->filter('client_id', $clientId),
            ['is_primary' => 1]
        ) > 0;
    }

    /**
     * Count non-deleted contacts for a client.
     */
    public function countByClient(int $clientId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
        );
    }

    /**
     * Find a contact by its email verification token.
     */
    public function findByVerifyToken(string $token): ?Contact
    {
        // An empty token is nobody's: filter() reads '' as "is null",
        // which every contact with no link pending would match.
        if ($token === '') {
            return null;
        }

        $results = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('email_verify_token', $token)
                ->limit(1)
        );

        return $results[0] ?? null;
    }

    /**
     * Find a contact by its SMS opt-in token (non-expired).
     */
    public function findByOptinToken(string $token): ?Contact
    {
        // An empty token is nobody's; '' would read as "is null".
        if ($token === '') {
            return null;
        }

        $results = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('sms_optin_token', $token)
                ->wherePrepared('sms_optin_expires > %s', current_time('mysql'))
                ->limit(1)
        );

        return $results[0] ?? null;
    }

    /**
     * Resolve a contact by its durable public_token. Powers the
     * per-contact marketing opt-in and unsubscribe pages. No
     * expiry: the token is the contact's permanent handle.
     */
    public function findByPublicToken(string $token): ?Contact
    {
        // An empty token is nobody's; '' would read as "is null".
        if ($token === '') {
            return null;
        }

        $results = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('public_token', $token)
                ->limit(1)
        );

        return $results[0] ?? null;
    }

    /**
     * Duplicate-detection keys for the import service: every
     * non-deleted contact's email and phone with its company's
     * title for the "matches a contact on {company}" skip
     * reason. Joined here because repos own SQL and the import
     * needs one load, not N title lookups.
     *
     * @return array<int, array{client_id: string, email: ?string, phone: ?string, company: ?string}>
     */
    public function dedupeRows(): array
    {
        $clients = ClientTable::tableName();

        return $this->db->get_results(
            $this->db->prepare(
                "SELECT ct.client_id, ct.email, ct.phone, cl.title AS company
                 FROM %i ct
                 INNER JOIN %i cl ON cl.id = ct.client_id
                 WHERE ct.deleted_at IS NULL
                   AND cl.deleted_at IS NULL
                   AND (ct.email IS NOT NULL OR ct.phone IS NOT NULL)",
                $this->table,
                $clients
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The contacts who keep one of these addresses, each with the
     * client it is on, as the few columns Mail asks for
     * (Mail\ClientParties). A contact is known through its client,
     * so one on a trashed client is left out with the trashed
     * contacts, and one on a client draft is in.
     *
     * @param list<string> $emails
     * @return list<array{client_id: string, type: string, title: ?string, first_name: ?string, last_name: ?string, email: string}>
     */
    public function mailRowsByEmails(array $emails): array
    {
        $emails = array_values(array_unique(array_filter($emails, static fn($email): bool => (string) $email !== '')));

        if ($emails === []) {
            return [];
        }

        return $this->db->get_results(
            $this->db->prepare(
                'SELECT ct.client_id, cl.type, cl.title, ct.first_name, ct.last_name, ct.email
                 FROM %i ct
                 INNER JOIN %i cl ON cl.id = ct.client_id
                 WHERE ct.deleted_at IS NULL
                   AND cl.deleted_at IS NULL
                   AND ct.email IN (' . implode(',', array_fill(0, count($emails), '%s')) . ')
                 ORDER BY ct.is_primary DESC, ct.id ASC',
                $this->table,
                ClientTable::tableName(),
                ...$emails
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The contacts whose name holds what was typed, with an address
     * or without, at a live client: how the assistant finds the
     * client a person works for when no client goes by their name
     * (FindClientByNameTool).
     *
     * @return list<array{client_id: string, first_name: ?string, last_name: ?string}>
     */
    public function namedLike(string $term, int $limit): array
    {
        $term = trim($term);

        if ($term === '' || $limit <= 0) {
            return [];
        }

        $like = '%' . $this->db->esc_like($term) . '%';

        return $this->db->get_results(
            $this->db->prepare(
                "SELECT ct.client_id, ct.first_name, ct.last_name
                 FROM %i ct
                 INNER JOIN %i cl ON cl.id = ct.client_id
                 WHERE ct.deleted_at IS NULL
                   AND cl.deleted_at IS NULL
                   AND cl.draft = 0
                   AND CONCAT_WS(' ', ct.first_name, ct.last_name) LIKE %s
                 ORDER BY ct.is_primary DESC, ct.first_name ASC, ct.id ASC
                 LIMIT %d",
                $this->table,
                ClientTable::tableName(),
                $like,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The same columns for the contacts with an address whose name
     * or address holds what was typed, for the To field of an email.
     *
     * @return list<array{client_id: string, type: string, title: ?string, first_name: ?string, last_name: ?string, email: string}>
     */
    public function mailRowsLike(string $term, int $limit): array
    {
        $term = trim($term);

        if ($term === '' || $limit <= 0) {
            return [];
        }

        $like = '%' . $this->db->esc_like($term) . '%';

        return $this->db->get_results(
            $this->db->prepare(
                "SELECT ct.client_id, cl.type, cl.title, ct.first_name, ct.last_name, ct.email
                 FROM %i ct
                 INNER JOIN %i cl ON cl.id = ct.client_id
                 WHERE ct.deleted_at IS NULL
                   AND cl.deleted_at IS NULL
                   AND ct.email IS NOT NULL AND ct.email <> ''
                   AND (ct.email LIKE %s
                        OR CONCAT_WS(' ', ct.first_name, ct.last_name) LIKE %s)
                 ORDER BY ct.is_primary DESC, ct.first_name ASC, ct.id ASC
                 LIMIT %d",
                $this->table,
                ClientTable::tableName(),
                $like,
                $like,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Primary contact per client for export rows, one query per
     * batch: the is_primary contact when one exists, else the
     * lowest-id contact.
     *
     * @param int[] $clientIds
     * @return array<int, Contact> keyed by client_id
     */
    /**
     * Every contact of each client named, primary first, as
     * findByClientId() reads one client's: for a page of clients at
     * once (the clients list, ClientListController).
     *
     * @param int[] $clientIds
     * @return array<int, Contact[]> by client id; a client with none is absent
     */
    public function forClients(array $clientIds): array
    {
        $clientIds = array_values(array_unique(array_filter(array_map('intval', $clientIds))));

        if ($clientIds === []) {
            return [];
        }

        $contacts = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared(
                    'client_id IN (' . implode(',', array_fill(0, count($clientIds), '%d')) . ')',
                    ...$clientIds
                )
                ->sortBy('is_primary', 'DESC')
                ->thenBy('id', 'ASC')
        );

        $byClient = [];

        foreach ($contacts as $contact) {
            $byClient[(int) $contact->client_id][] = $contact;
        }

        return $byClient;
    }

    public function primaryForClients(array $clientIds): array
    {
        $clientIds = array_values(array_filter(array_map('intval', $clientIds)));
        if (empty($clientIds)) {
            return [];
        }

        $contacts = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared(
                    'client_id IN (' . implode(',', array_fill(0, count($clientIds), '%d')) . ')',
                    ...$clientIds
                )
                ->sortBy('id', 'ASC')
        );

        $map = [];
        foreach ($contacts as $contact) {
            $clientId = (int) $contact->client_id;

            if (!isset($map[$clientId])) {
                $map[$clientId] = $contact;
                continue;
            }

            if ((int) ($map[$clientId]->is_primary ?? 0) === 0
                && (int) ($contact->is_primary ?? 0) === 1
            ) {
                $map[$clientId] = $contact;
            }
        }

        return $map;
    }

    /**
     * The contacts with an unverified address that one of the newest
     * $recent emails to arrive was sent from and passed its server's
     * sender check, as AbstractClientRepository::unverifiedWritingIn()
     * reads the clients.
     *
     * @return list<int>
     */
    public function unverifiedWritingIn(int $recent): array
    {
        return array_map('intval', $this->db->get_col(
            $this->db->prepare(
                "SELECT DISTINCT c.id
                 FROM (SELECT from_address FROM %i
                       WHERE direction = 'in' AND auth = 'pass'
                       ORDER BY id DESC LIMIT %d) AS recent
                 JOIN %i c ON c.email = recent.from_address
                 WHERE c.deleted_at IS NULL
                   AND c.email_verified_at IS NULL",
                MailItemTable::tableName(),
                max(1, $recent),
                $this->table
            )
        ) ?: []);
    }
}

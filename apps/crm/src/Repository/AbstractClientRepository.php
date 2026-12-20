<?php
// src/Repository/AbstractClientRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Database\Tables\ContactTable;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Database\Tables\MailItemTable;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;

/**
 * Base repository for client models (Residential, Commercial).
 *
 * Single table with STI type discriminator. Type scoping on
 * find/findOneBy is handled by the base applyTypeScope().
 * List queries return all types with correct hydration via
 * hydrateRow/fromRow.
 */
abstract class AbstractClientRepository extends AbstractRepository
{
    /** reaching()'s two narrowings. */
    public const REACH_EMAIL     = 'email';
    public const REACH_CONSENTED = 'consented';

    /**
     * The businesses whose primary contact has an email: the record an
     * email to the business goes to, and whose consent answers for it
     * (CommercialClient::emailRecipientRecord()). The contacts table
     * is bound as %i.
     */
    private const EMAILED_CONTACT = "SELECT client_id FROM %i WHERE is_primary = 1 AND deleted_at IS NULL AND email IS NOT NULL AND TRIM(email) != ''";

    protected string $table = 'tssg_crm_clients';
    protected ?string $modelClass = null;

    /** @var list<string> the narrowings this copy reads by, REACH_* */
    private array $reach = [];

    /**
     * Hydrate rows using the STI factory for correct subclass.
     */
    protected function hydrateRow(array $row): AbstractModel
    {
        return AbstractClient::fromRow($row);
    }

    // -- Who a send reaches

    /**
     * A copy of this repository whose lists read only the clients a
     * send can reach, for core's picker (SendAudience::ONLY_EMAILED,
     * ONLY_CONSENTED; Sending\ClientsAudience). REACH_EMAIL keeps a
     * client with an email of their own, or a business whose primary
     * contact has one, the address recipientEmail() answers.
     * REACH_CONSENTED keeps a client whose marketing consent holds,
     * asked of the record that consent answers to
     * (marketingRecipient()): a business's primary contact with an
     * email, else the client's own row. findPaginated(),
     * countFiltered() and idsFiltered() all read through
     * scopeForViewMode(), so the list, its count and Select all agree.
     *
     * @param list<string> $reach REACH_* values
     */
    public function reaching(array $reach): static
    {
        $copy        = clone $this;
        $copy->reach = array_values(array_intersect([self::REACH_EMAIL, self::REACH_CONSENTED], $reach));

        return $copy;
    }

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        parent::scopeForViewMode($query, $viewMode);

        if ($this->reach === []) {
            return;
        }

        $contacts = ContactTable::tableName();
        $business = CommercialClient::TYPE;

        if (in_array(self::REACH_EMAIL, $this->reach, true)) {
            $query->wherePrepared(
                "((email IS NOT NULL AND TRIM(email) != '') OR (type = %s AND id IN (" . self::EMAILED_CONTACT . ')))',
                $business,
                $contacts
            );
        }

        // A business with such a contact answers by the contact's
        // consent; anyone else by their own row's
        if (in_array(self::REACH_CONSENTED, $this->reach, true)) {
            $query->wherePrepared(
                '((type = %s AND id IN (' . self::EMAILED_CONTACT . ' AND marketing_optin = 1))'
                . ' OR (marketing_optin = 1 AND NOT (type = %s AND id IN (' . self::EMAILED_CONTACT . '))))',
                $business,
                $contacts,
                $business,
                $contacts
            );
        }
    }

    // -- Lookup queries

    /**
     * Every live client of both types as id, type and title, sorted
     * by title: one narrow read for a picker that needs no model
     * (the calendar's New meeting). query() is not type-scoped, so
     * the one statement covers the shared table.
     *
     * @return array<int, array{id: string, type: string, title: ?string}>
     */
    public function pickerRows(): array
    {
        [$sql, $params] = $this->query()
            ->select('id, type, title')
            ->excludeDeleted()
            ->excludeDrafts()
            ->sortBy('title', 'ASC')
            ->toSelectSql();

        return $this->db->get_results($this->db->prepare($sql, $params), ARRAY_A) ?: [];
    }

    /**
     * Every id the Clients list's filters match, at most $cap, read
     * as countFiltered() reads the same filters: the picker's Select
     * all that match runs the filters again here rather than taking a
     * list from the page (Sending\ClientsAudience::idsFor()). Oldest
     * first, so a cap leaves out the same clients each time.
     *
     * @return list<int>
     */
    public function idsFiltered(FilterCollection $filters, int $cap, string $viewMode = 'default'): array
    {
        $filters = $filters->expand($this->modelClass);
        $query   = $this->query()->select('id');

        $this->scopeForViewMode($query, $viewMode);

        $query->filters($filters)
              ->sortBy('id', 'ASC')
              ->limit(max(1, $cap));

        if ($filters->has('search')) {
            $orderedIds = $this->getSearchOrderedIds($filters->getValue('search'), null);
            $query->withOrderedIds(empty($orderedIds) ? [-1] : $orderedIds);
        }

        [$sql, $params] = $query->toSelectSql();

        if ($sql === '') {
            return [];
        }

        return array_map('intval', $this->db->get_col($this->db->prepare($sql, $params)) ?: []);
    }

    /**
     * Find any active client row by ID without type scoping.
     * Returns raw array for AbstractClient::resolveById().
     */
    public function findActiveRawById(int $id): ?array
    {
        [$sql, $params] = $this->query()
            ->filter('id', $id)
            ->excludeDeleted()
            ->limit(1)
            ->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * Find all active client rows matching a phone number.
     * Normalizes to digits and matches against phone_clean.
     *
     * @return array Raw row arrays for factory hydration
     */
    /**
     * How many active clients hold a number but no consent.
     *
     * Feeds the count on the Apply action beside the
     * attestation. Counted across every client subtype, because
     * the attestation is a statement about the whole business and
     * not about residential intake alone; the shared table makes
     * that one query rather than two.
     */
    public function countUnconsentedWithPhone(): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('sms_consent_tier', 'none')
                ->where("phone_clean IS NOT NULL AND phone_clean != ''")
        );
    }

    /**
     * Active clients holding a number but no consent, oldest
     * first, in pages. The bulk grant walks these rather than
     * loading every one, because it writes a ledger row per
     * record.
     *
     * Returns raw rows so the caller can hydrate each to its own
     * subtype through AbstractClient::fromRow(); find() is type
     * scoped and would silently drop half the table.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findUnconsentedRawWithPhone(int $limit, int $offset = 0): array
    {
        [$sql, $args] = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->filter('sms_consent_tier', 'none')
            ->where("phone_clean IS NOT NULL AND phone_clean != ''")
            ->sortBy('id', 'ASC')
            ->limit($limit)
            ->offset($offset)
            ->toSelectSql();

        $rows = $this->db->get_results(
            $this->db->prepare($sql, $args),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /** $withTrash: a STOP reaches a client in the trash too, so its consent does not come back with a restore. */
    public function findActiveRawByPhone(string $phone, bool $withTrash = false): array
    {
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '' || strlen($digits) < 7) {
            return [];
        }

        $bare = (strlen($digits) === 11 && str_starts_with($digits, '1'))
            ? substr($digits, 1)
            : $digits;

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE (deleted_at IS NULL OR %d = 1)
                   AND (phone_clean = %s OR phone_clean = %s)
                 ORDER BY id ASC",
                $this->table,
                $withTrash ? 1 : 0,
                $digits,
                $bare
            ),
            ARRAY_A
        );

        return $rows ?: [];
    }

    /**
     * First active client matching an email or phone identity.
     * Backs the pre-fill duplicate warning on the client edit
     * page; keys mirror the import dedupe (exact email against
     * a ci collation, digits-only phone against phone_clean
     * with the US 1-prefix tolerated). Non-draft matches win
     * over draft shells.
     *
     * @return array{id: int, title: string}|null
     */
    public function findIdentityMatch(
        string $email,
        string $phone,
        int $excludeId = 0
    ): ?array {
        $email  = strtolower(trim($email));
        $digits = preg_replace('/\D+/', '', $phone);

        if (strlen($digits) < 7) {
            $digits = '';
        }

        if ($email === '' && $digits === '') {
            return null;
        }

        $bare = (strlen($digits) === 11 && str_starts_with($digits, '1'))
            ? substr($digits, 1)
            : $digits;

        $clauses = [];
        $args    = [];

        if ($email !== '') {
            $clauses[] = 'email = %s';
            $args[]    = $email;
        }

        if ($digits !== '') {
            $clauses[] = '(phone_clean = %s OR phone_clean = %s)';
            $args[]    = $digits;
            $args[]    = $bare;
        }

        $args[] = $excludeId;

        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT id, title FROM %i
                 WHERE deleted_at IS NULL
                   AND (" . implode(' OR ', $clauses) . ")
                   AND id != %d
                 ORDER BY draft ASC, id ASC
                 LIMIT 1",
                $this->table,
                ...$args
            ),
            ARRAY_A
        );

        return $row
            ? ['id' => (int) $row['id'], 'title' => (string) ($row['title'] ?? '')]
            : null;
    }

    /**
     * The clients not in the trash whose name is exactly this one,
     * whatever its case: the stored title, first and last name in
     * either order, the company name or the trading name. The move
     * from another product knows a customer by its name
     * (IMPORT_EXPORT.md, The move), so this is its match once the
     * record of the move and the email and phone have said nothing.
     * Kept records before drafts, oldest first, a handful at most:
     * the caller passes over one an earlier row of its file took.
     *
     * @return AbstractClient[]
     */
    public function findByExactName(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            return [];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE deleted_at IS NULL
                   AND (title = %s
                        OR CONCAT_WS(' ', NULLIF(TRIM(first_name), ''), NULLIF(TRIM(last_name), '')) = %s
                        OR CONCAT_WS(' ', NULLIF(TRIM(last_name), ''), NULLIF(TRIM(first_name), '')) = %s
                        OR company_name = %s
                        OR dba = %s)
                 ORDER BY draft ASC, id ASC
                 LIMIT 5",
                $this->table,
                $name,
                $name,
                $name,
                $name,
                $name
            ),
            ARRAY_A
        );

        return array_map(fn(array $row) => $this->hydrateRow($row), $rows ?: []);
    }

    /**
     * Search commercial clients by company name, DBA, or title.
     * Separate concern from general search -- used by the
     * parent-company picker only.
     *
     * @return array Array of ['id' => int, 'title' => string]
     */
    public function searchCommercialCompanies(
        string $term,
        int $excludeId = 0,
        int $limit = 10
    ): array {
        $like = '%' . $this->db->esc_like($term) . '%';

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, title, company_name, dba
                 FROM %i
                 WHERE type = 'commercial'
                   AND deleted_at IS NULL
                   AND draft = 0
                   AND id != %d
                   AND (company_name LIKE %s OR dba LIKE %s OR title LIKE %s)
                 ORDER BY title ASC
                 LIMIT %d",
                $this->table,
                $excludeId, $like, $like, $like, $limit
            ),
            ARRAY_A
        ) ?: [];

        return array_map(function ($row) {
            return [
                'id'    => (int) $row['id'],
                'title' => $row['title'] ?: ($row['dba'] ?: $row['company_name']),
            ];
        }, $rows);
    }

    /**
     * Find a client by email address (cross-type).
     * Intentionally does NOT apply type scoping so any
     * client type can be found by email.
     */
    public function findByEmail(string $email): ?AbstractClient
    {
        [$sql, $params] = $this->query()
            ->excludeDeleted()
            ->filter('email', $email)
            ->limit(1)
            ->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Every client that keeps an address as its own, of either
     * type, with trashed ones left out. Two clients can share an
     * address, and a bounce off it is each one's.
     *
     * @return AbstractClient[]
     */
    public function findAllByEmail(string $email): array
    {
        // An empty address is nobody's: filter() reads '' as "is null",
        // which every client with no address would match.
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
     * All clients with a specific status (cross-type).
     *
     * @return AbstractClient[]
     */
    public function findByStatus(string $status): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('status', $status)
        );
    }

    /**
     * Find a client by verification token (email or phone,
     * non-expired). Multi-column OR requires raw SQL.
     */
    public function findByVerificationToken(string $token): ?AbstractClient
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE (
                        (email_verify_token = %s AND email_verify_expires > NOW())
                     OR (phone_verify_token = %s AND phone_verify_expires > NOW())
                       )
                   AND deleted_at IS NULL
                 LIMIT 1",
                $this->table,
                $token,
                $token
            ),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Find a client by SMS opt-in token (non-expired).
     */
    public function findByOptinToken(string $token): ?AbstractClient
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE sms_optin_token = %s
                   AND sms_optin_expires > NOW()
                   AND deleted_at IS NULL
                 LIMIT 1",
                $this->table,
                $token
            ),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Find a client by public_token (cross-type).
     */
    public function findByPublicToken(string $token): ?AbstractClient
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        [$sql, $params] = $this->query()
            ->excludeDeleted()
            ->filter('public_token', $token)
            ->limit(1)
            ->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? $this->hydrateRow($row) : null;
    }

    /**
     * Duplicate-detection keys for the import service: every
     * non-deleted client's id, type, title, email, and
     * phone_clean, loaded once per chunk into in-memory maps.
     * Drafts included; a draft with a matching email is a real
     * record.
     *
     * @return array<int, array{id: string, type: string, title: ?string, email: ?string, phone_clean: ?string}>
     */
    public function dedupeRows(): array
    {
        return $this->db->get_results(
            $this->db->prepare(
                "SELECT id, type, title, email, phone_clean
                 FROM %i
                 WHERE deleted_at IS NULL",
                $this->table
            ),
            ARRAY_A
        ) ?: [];
    }

    // -- Mail

    /**
     * The clients who keep one of these addresses, as the few
     * columns Mail asks for (Mail\ClientParties). Drafts are in: a
     * client being added is already someone the business knows.
     * Trashed ones are out. One narrow read for an arriving email's
     * addresses, since the sync asks for every email it takes.
     *
     * @param list<string> $emails
     * @return list<array{id: string, type: string, title: ?string, first_name: ?string, last_name: ?string, email: string}>
     */
    public function mailRowsByEmails(array $emails): array
    {
        $emails = array_values(array_unique(array_filter($emails, static fn($email): bool => (string) $email !== '')));

        if ($emails === []) {
            return [];
        }

        return $this->db->get_results(
            $this->db->prepare(
                'SELECT id, type, title, first_name, last_name, email
                 FROM %i
                 WHERE deleted_at IS NULL
                   AND email IN (' . implode(',', array_fill(0, count($emails), '%s')) . ')
                 ORDER BY draft ASC, id ASC',
                $this->table,
                ...$emails
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The same columns for the clients with an address whose name or
     * address holds what was typed, for the To field of an email.
     * The name is matched as it is kept and as "First Last", which a
     * person's title, "Last, First", does not hold.
     *
     * @return list<array{id: string, type: string, title: ?string, first_name: ?string, last_name: ?string, email: string}>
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
                "SELECT id, type, title, first_name, last_name, email
                 FROM %i
                 WHERE deleted_at IS NULL
                   AND email IS NOT NULL AND email <> ''
                   AND (title LIKE %s
                        OR company_name LIKE %s
                        OR email LIKE %s
                        OR CONCAT_WS(' ', first_name, last_name) LIKE %s)
                 ORDER BY draft ASC, title ASC, id ASC
                 LIMIT %d",
                $this->table,
                $like,
                $like,
                $like,
                $like,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The clients with an unverified address that one of the newest
     * $recent emails to arrive was sent from and passed its server's
     * sender check (MailItem's auth), which proves the address as its
     * link would (EmailVerificationService::proveWrittenIn()).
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

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['first_name', 'last_name', 'company_name', 'dba'],
            expressions: ["CONCAT(first_name, ' ', last_name)"],
            emailColumn: 'email',
            phoneColumn: 'phone_clean',
        );
    }
}

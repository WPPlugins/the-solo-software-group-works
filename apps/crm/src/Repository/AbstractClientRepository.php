<?php
// src/Repository/AbstractClientRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;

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
    protected string $table = 'tssg_crm_clients';
    protected ?string $modelClass = null;

    /**
     * Hydrate rows using the STI factory for correct subclass.
     */
    protected function hydrateRow(array $row): AbstractModel
    {
        return AbstractClient::fromRow($row);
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

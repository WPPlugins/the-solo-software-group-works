<?php
// src/Repository/AbstractProposalRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;

/**
 * Base repository for proposal models (Quote, Estimate, Custom).
 *
 * Single table with STI type discriminator. Type scoping on
 * find/findOneBy is handled by the base applyTypeScope(). List
 * queries return all types with correct hydration via
 * hydrateRow/fromRow.
 */
abstract class AbstractProposalRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_proposals';
    protected ?string $modelClass = null;

    /**
     * Hydrate rows using the STI factory for correct subclass.
     */
    protected function hydrateRow(array $row): AbstractModel
    {
        return AbstractProposal::fromRow($row);
    }

    // -- Lookup queries

    /**
     * Find any active proposal row by ID without type scoping.
     * Returns raw array for AbstractProposal::resolveById().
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
     * Find any active proposal by public token without type
     * scoping, hydrated to its concrete type. The public page
     * resolves tokens here; findOneBy cannot serve because it
     * scopes to the repository's own type and would miss every
     * other subtype.
     */
    public function findAnyByToken(string $token): ?AbstractProposal
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        [$sql, $params] = $this->query()
            ->filter('public_token', $token)
            ->excludeDeleted()
            ->limit(1)
            ->toSelectSql();

        $row = $this->db->get_row(
            $this->db->prepare($sql, $params),
            ARRAY_A
        );

        return $row ? AbstractProposal::fromRow($row) : null;
    }

    /**
     * The client's proposals, any type, that could be signed today,
     * newest first, at most $limit: sent or viewed (the statuses
     * AbstractProposal::canAccept() takes, so a revised proposal,
     * edited since it went out, cannot fill the limit), with a
     * public link, and not past its expiry (an expiry date of today
     * has passed, as AbstractProposal::isExpired() reads it). The
     * field actions panel keeps canAccept() as a guard.
     *
     * @return AbstractProposal[]
     */
    public function findSignableByClient(int $clientId, int $limit, string $today): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->wherePrepared(
                    'status IN (%s, %s)',
                    AbstractProposal::STATUS_SENT,
                    AbstractProposal::STATUS_VIEWED
                )
                ->where("public_token IS NOT NULL AND public_token <> ''")
                ->wherePrepared('(expiry_date IS NULL OR expiry_date > %s)', $today)
                ->sortBy('created_at', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * @return AbstractProposal[]
     */
    public function findByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The most recent proposals across all types, newest
     * first. Backs the client sidebar Related panel.
     *
     * @return AbstractProposal[]
     */
    public function findRecentByClient(int $clientId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
                ->limit($limit)
        );
    }

    /**
     * Count of a client's non-draft proposals across all types.
     */
    public function countByClient(int $clientId): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('client_id', $clientId)
        );
    }

    /**
     * @return AbstractProposal[]
     */
    public function findByStatus(string $status): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->filter('status', $status)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * Addendums for an original proposal (oldest first).
     *
     * @return AbstractProposal[]
     */
    public function findByParent(int $parentId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('parent_id', $parentId)
                ->sortBy('version', 'ASC')
        );
    }

    // -- Expiry

    /**
     * Expired proposals not yet marked.
     *
     * @return AbstractProposal[]
     */
    public function findExpired(): array
    {
        $now = current_time('mysql');

        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT * FROM %i
                 WHERE deleted_at IS NULL
                   AND status IN ('sent', 'viewed')
                   AND expiry_date IS NOT NULL
                   AND expiry_date < %s",
                $this->table,
                $now
            ),
            ARRAY_A
        );

        return array_map(
            fn($row) => $this->hydrateRow($row),
            $rows ?: []
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        $clients = ClientTable::tableName();
        $users   = $this->db->users;

        return new SearchConfig(
            columns: ['title', 'reference_number', 'description'],
            joins: [
                new SearchJoin('LEFT JOIN %i c ON c.id = t.client_id', $clients, ['c.title']),
                new SearchJoin('LEFT JOIN %i u ON u.ID = t.prepared_by', $users, ['u.display_name']),
            ],
            encodedColumns: ['u.display_name'],
            dateFields: ['created_at', 'updated_at', 'sent_at', 'expiry_date'],
        );
    }
}

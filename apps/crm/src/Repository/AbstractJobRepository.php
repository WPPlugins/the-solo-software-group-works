<?php
// src/Repository/AbstractJobRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Database\Tables\ClientTable;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;

/**
 * Base repository for job models (Project, Service).
 *
 * Single table with STI type discriminator. Type scoping on
 * find/findOneBy is handled by the base applyTypeScope(), and so is
 * findReadyToActivate(), whose caller merges the concrete
 * repositories' results. List queries return all types with
 * correct hydration via hydrateRow/fromRow.
 */
abstract class AbstractJobRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_jobs';
    protected ?string $modelClass = null;

    /**
     * Hydrate rows using the STI factory for correct subclass.
     */
    protected function hydrateRow(array $row): AbstractModel
    {
        return AbstractJob::fromRow($row);
    }

    // -- Lookup queries

    /**
     * Find any active job row by ID without type scoping.
     * Returns raw array for AbstractJob::resolveById().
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
     * @return AbstractJob[]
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
     * The most recent jobs across all types, newest first.
     * Backs the client sidebar Related panel.
     *
     * @return AbstractJob[]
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
     * Count of a client's non-draft jobs across all types.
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
     * @return AbstractJob[]
     */
    public function findByProposal(int $proposalId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('proposal_id', $proposalId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * @return AbstractJob[]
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
     * Inactive jobs of this repository's type whose start_date has
     * arrived, ready to flip to active. StartScheduledJobs runs this
     * on the project and the service repository and merges the two,
     * so each returns its own type only; unscoped, both returned every
     * ready job, and each was started and logged twice.
     *
     * @return AbstractJob[]
     */
    public function findReadyToActivate(): array
    {
        $today = current_time('Y-m-d');

        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->filter('status', 'inactive')
            ->filter('start_date', $today, '<=')
            ->sortBy('start_date', 'ASC');

        $this->applyTypeScope($query);

        return $this->execute($query);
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
                new SearchJoin('LEFT JOIN %i u ON u.ID = t.assigned_to', $users, ['u.display_name']),
            ],
            encodedColumns: ['u.display_name'],
            dateFields: ['created_at', 'updated_at', 'start_date', 'due_date'],
        );
    }
}

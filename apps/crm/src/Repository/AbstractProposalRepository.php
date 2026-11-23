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

    // -- Reports (the Books repo's modules/reports.md 5 and 10)

    /**
     * How the proposals put to a client in a window came out, by the
     * month each was sent, across every type: how many were sent, and
     * of those how many are accepted, rejected, expired or still open
     * (sent or viewed). A proposal signed in person was never sent
     * (ProposalService::finalizeAcceptance() stamps accepted_at alone),
     * so it counts in the month it was signed; leaving it out would
     * drop the wins a business closes on site. A revised proposal is
     * left out, since the revision that replaced it is a proposal of
     * its own and counts in the month it was sent.
     *
     * @return list<array{month: string, sent: int, accepted: int, rejected: int, expired: int, open: int}> oldest month first
     */
    public function outcomesByMonth(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT LEFT(COALESCE(sent_at, accepted_at), 7) AS month,
                        COUNT(*) AS sent,
                        COALESCE(SUM(CASE WHEN status = %s THEN 1 ELSE 0 END), 0) AS accepted,
                        COALESCE(SUM(CASE WHEN status = %s THEN 1 ELSE 0 END), 0) AS rejected,
                        COALESCE(SUM(CASE WHEN status = %s THEN 1 ELSE 0 END), 0) AS expired,
                        COALESCE(SUM(CASE WHEN status IN (%s, %s) THEN 1 ELSE 0 END), 0) AS still_open
                 FROM %i
                 WHERE deleted_at IS NULL
                   AND draft = 0
                   AND status NOT IN (%s, %s)
                   AND DATE(COALESCE(sent_at, accepted_at)) BETWEEN %s AND %s
                 GROUP BY month
                 ORDER BY month ASC",
                AbstractProposal::STATUS_ACCEPTED,
                AbstractProposal::STATUS_REJECTED,
                AbstractProposal::STATUS_EXPIRED,
                AbstractProposal::STATUS_SENT,
                AbstractProposal::STATUS_VIEWED,
                $this->table,
                AbstractProposal::STATUS_REVISED,
                AbstractProposal::STATUS_DRAFT,
                $from,
                $to
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            'month'    => (string) $row['month'],
            'sent'     => (int) $row['sent'],
            'accepted' => (int) $row['accepted'],
            'rejected' => (int) $row['rejected'],
            'expired'  => (int) $row['expired'],
            'open'     => (int) $row['still_open'],
        ], $rows ?: []);
    }

    /**
     * Every proposal put to a client and still waiting for an answer,
     * the oldest sent first, with its client's name, across every
     * type: sent or viewed, which is what open means wherever a
     * proposal is counted (outcomesByMonth()). One accepted,
     * rejected, expired or revised has its answer and is not here.
     *
     * @return list<array{id: int, type: string, reference: string, client_id: int, client: string, status: string, sent_at: ?string, viewed_at: ?string, expiry_date: ?string, total: string}>
     */
    public function openRows(): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT p.id, p.type, p.reference_number, p.client_id, c.title AS client,
                        p.status, p.sent_at, p.viewed_at, p.expiry_date, p.total
                 FROM %i p
                 LEFT JOIN %i c ON c.id = p.client_id
                 WHERE p.deleted_at IS NULL
                   AND p.draft = 0
                   AND p.status IN (%s, %s)
                 ORDER BY p.sent_at IS NULL ASC, p.sent_at ASC, p.id ASC",
                $this->table,
                ClientTable::tableName(),
                AbstractProposal::STATUS_SENT,
                AbstractProposal::STATUS_VIEWED
            ),
            ARRAY_A
        );

        $day = static fn(mixed $stamp): ?string => $stamp === null || $stamp === '' ? null : substr((string) $stamp, 0, 10);

        return array_map(static fn(array $row): array => [
            'id'          => (int) $row['id'],
            'type'        => (string) $row['type'],
            'reference'   => (string) ($row['reference_number'] ?? ''),
            'client_id'   => (int) $row['client_id'],
            'client'      => trim((string) ($row['client'] ?? '')),
            'status'      => (string) $row['status'],
            'sent_at'     => $day($row['sent_at'] ?? null),
            'viewed_at'   => $day($row['viewed_at'] ?? null),
            'expiry_date' => $day($row['expiry_date'] ?? null),
            'total'       => number_format((float) $row['total'], 2, '.', ''),
        ], $rows ?: []);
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

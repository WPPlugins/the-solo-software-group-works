<?php
// src/Repository/ServiceRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Service;

/**
 * Service repository: scoped to type='service'.
 *
 * Adds service-specific queries for the visit generator and
 * active service lookup for recurring invoice configuration.
 * The displayed next_service_date is written here (the jobs
 * table) from a value the visit repository computes, so neither
 * repo reaches across tables.
 */
final class ServiceRepository extends AbstractJobRepository
{
    protected ?string $modelClass = Service::class;

    /**
     * Active services for a client. Used by invoice recurring
     * config to populate the service picker dropdown.
     *
     * @return Service[]
     */
    public function findActiveByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->filter('client_id', $clientId)
                ->filter('draft', 0)
                ->sortBy('title', 'ASC')
        );
    }

    /**
     * Live services that follow the account's default renewal term,
     * holding none of $ownTerms themselves, and send their renewal
     * reminder $lead days or more before the end: the ones a default
     * that short would leave with the reminder at or past the term's
     * start (Service::defaultTermError()).
     *
     * @param string[] $ownTerms The terms a service can hold itself
     */
    public function countFollowingDefaultTerm(int $lead, array $ownTerms): int
    {
        $placeholders = implode(', ', array_fill(0, count($ownTerms), '%s'));

        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->wherePrepared('contract_end_remind_days >= %d', $lead)
                ->wherePrepared(
                    "(renewal_term IS NULL OR renewal_term NOT IN ({$placeholders}))",
                    ...$ownTerms
                )
        );
    }

    /**
     * Live services the visit generator runs against. Visits follow
     * the schedule, not billing, so this returns every graduated
     * service regardless of its active/inactive billing state. A
     * completed service generates nothing, so it is excluded.
     *
     * @return Service[]
     */
    public function findGenerating(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->filter('draft', 0)
                ->filter('status', Service::STATUS_COMPLETE, '!=')
        );
    }

    /**
     * Every untrashed service that is not complete, drafts included,
     * since a draft's visits can hold reminders too. The 1.1.0
     * catch-up converges what 1.0.11 left on each one's visits.
     *
     * @return Service[]
     */
    public function findNotComplete(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->filter('status', Service::STATUS_COMPLETE, '!=')
        );
    }

    /**
     * Ids of every service the user leads, trashed ones included, as
     * the effective-assignee rule reads them
     * (ServiceVisitRepository::scheduledForAssignee()). Read
     * through idx_assigned.
     *
     * @return int[]
     */
    public function idsLedBy(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        [$sql, $params] = $this->query()
            ->select('id')
            ->filter('assigned_to', $userId)
            ->filter('type', 'service')
            ->sortBy('id', 'ASC')
            ->toSelectSql();

        return array_map('intval', $this->db->get_col($this->db->prepare($sql, $params)));
    }

    /**
     * Untrashed services the user leads whose contract ends today or
     * later: the ones whose end-of-term notice goes to that lead
     * (Service::desiredSchedules()), which a role change converges.
     *
     * @return Service[]
     */
    public function findLedWithTermFrom(int $userId, string $today): array
    {
        if ($userId <= 0) {
            return [];
        }

        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->filter('assigned_to', $userId)
                ->wherePrepared('contract_end IS NOT NULL AND contract_end >= %s', $today)
        );
    }

    /**
     * Services whose contract term has arrived and which have not
     * been set never to renew. The auto-renew cron's candidate
     * list; the caller applies the resolved renewal rule, since a
     * NULL term follows the account default and cannot be decided
     * in SQL.
     *
     * Uses <= rather than = so a term that lapsed while cron was
     * down still renews on the next run instead of being skipped
     * forever. A completed service is excluded; an inactive one is
     * not, since billing state does not decide the contract term.
     *
     * @return Service[]
     */
    public function findRenewalCandidates(string $today): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('type', 'service')
                ->filter('draft', 0)
                ->filter('status', Service::STATUS_COMPLETE, '!=')
                ->wherePrepared(
                    '(renewal_term IS NULL OR renewal_term <> %s)',
                    Service::RENEWAL_TERM_NONE
                )
                ->wherePrepared('contract_end IS NOT NULL AND contract_end <= %s', $today)
                ->sortBy('contract_end', 'ASC')
        );
    }

    /**
     * Write next_service_date directly. The value is computed by
     * ServiceVisitRepository (earliest upcoming scheduled visit)
     * and may be null when none remain. A targeted atomic UPDATE
     * so it never triggers Service::save and its lifecycle hooks.
     */
    public function updateNextServiceDate(int $serviceId, ?string $date): bool
    {
        $now = current_time('mysql');

        if ($date === null) {
            $result = $this->db->query(
                $this->db->prepare(
                    "UPDATE %i
                     SET next_service_date = NULL, updated_at = %s
                     WHERE id = %d",
                    $this->table,
                    $now,
                    $serviceId
                )
            );
        } else {
            $result = $this->db->query(
                $this->db->prepare(
                    "UPDATE %i
                     SET next_service_date = %s, updated_at = %s
                     WHERE id = %d",
                    $this->table,
                    $date,
                    $now,
                    $serviceId
                )
            );
        }

        return $result !== false;
    }
}

<?php
// src/Repository/ProjectRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Project;

/**
 * Project repository: scoped to type='project'.
 * Inherits all queries from AbstractJobRepository, and adds the
 * lookup a lead's role change converges reminders through.
 */
final class ProjectRepository extends AbstractJobRepository
{
    protected ?string $modelClass = Project::class;

    /**
     * Projects the user leads whose manager reminders a change of
     * that user's role has to converge (RoleInstaller), a page at a
     * time by id: untrashed, past draft, not complete, with the
     * reminder on and a start or due date today or later (a reminder
     * fires days before its date, so one for an earlier date has
     * passed). Read through idx_assigned.
     *
     * @return Project[]
     */
    public function findRemindingLedBy(int $userId, string $today, int $afterId, int $limit): array
    {
        if ($userId <= 0) {
            return [];
        }

        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->filter('assigned_to', $userId)
            ->filter('status', Project::STATUS_COMPLETE, '!=')
            ->filter('remind_admin', 1)
            ->wherePrepared('(start_date >= %s OR due_date >= %s)', $today, $today)
            ->wherePrepared('id > %d', $afterId)
            ->sortBy('id', 'ASC')
            ->limit(max(1, $limit));

        $this->applyTypeScope($query);

        return $this->execute($query);
    }
}

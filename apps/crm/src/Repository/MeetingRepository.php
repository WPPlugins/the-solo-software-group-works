<?php
// src/Repository/MeetingRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are recorded by UpgradeRunner or logged, never written into HTML.

use TSSG\Works\Crm\Database\Tables\JobTable;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for meeting records.
 *
 * Lookups by client, job, and pending status for the
 * meeting request/response flow.
 */
final class MeetingRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_meetings';
    protected ?string $modelClass = Meeting::class;

    /**
     * All non-deleted meetings for a client, newest first.
     *
     * @return Meeting[]
     */
    public function findByClient(int $clientId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * The single active (non-terminal) meeting for a client, if any.
     *
     * Active = pending, rescheduled, or accepted, and dated $today or
     * later (an undated request counts). Rejected and cancelled are
     * terminal and ignored, and so is an accepted meeting that has
     * already happened: CleanupPastMeetings keeps those as history,
     * so without the floor one would block every new request for
     * the client. The effective date is the one findPastMeetingIds()
     * reads, compared the other way. Only one active meeting exists
     * at a time by design, so this drives the sidebar action button
     * and the calendar's meeting offer. Newest first as a guard if
     * data ever drifts.
     *
     * @param string|null $today Y-m-d; null means the site's today
     */
    public function findActiveByClient(int $clientId, ?string $today = null): ?Meeting
    {
        $rows = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('client_id', $clientId)
                ->wherePrepared(
                    "status IN (%s, %s, %s)",
                    'pending', 'rescheduled', 'accepted'
                )
                ->wherePrepared(
                    "((CASE WHEN status = 'rescheduled' AND client_proposed_date IS NOT NULL "
                    . "THEN client_proposed_date ELSE proposed_date END) >= %s "
                    . "OR proposed_date IS NULL)",
                    $today ?? current_time('Y-m-d')
                )
                ->sortBy('created_at', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * All non-deleted meetings for a job, newest first.
     *
     * @return Meeting[]
     */
    public function findByJob(int $jobId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('job_id', $jobId)
                ->sortBy('created_at', 'DESC')
        );
    }

    /**
     * All pending meetings.
     *
     * @return Meeting[]
     */
    public function findPending(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('status', 'pending')
                ->sortBy('proposed_date', 'ASC')
        );
    }
    
    /**
     * IDs of past meetings CleanupPastMeetings trashes: only those
     * left unanswered (pending, rescheduled) or rejected, whose
     * effective date is before $today. Accepted meetings stay as
     * calendar history, and so do cancelled ones, which the rule
     * (owner decision, 2026-10-02) does not name. Drafts and rows
     * already in the trash are never touched.
     *
     * Rescheduled meetings use the client's countered date (the live
     * proposal) when there is one; all others use proposed_date, the
     * date Meeting::chosenDate() reads. The CASE expression cannot be
     * built through filter(), so this uses wherePrepared for the date
     * comparison.
     */
    public function findPastMeetingIds(string $today): array
    {
        [$sql, $params] = $this->query()
            ->select('id')
            ->excludeDeleted()
            ->wherePrepared(
                'status IN (%s, %s, %s)',
                'pending', 'rescheduled', 'rejected'
            )
            ->wherePrepared(
                "(CASE WHEN status = 'rescheduled' AND client_proposed_date IS NOT NULL "
                . "THEN client_proposed_date ELSE proposed_date END) < %s",
                $today
            )
            ->toSelectSql();

        return array_map(
            'intval',
            $this->db->get_col($this->db->prepare($sql, $params))
        );
    }

    /**
     * Give every meeting with no host its job's lead (1.1.0 step).
     * A meeting with no job, or whose job has no lead, stays NULL;
     * a lead stored as 0 is no lead, and copying it would give the
     * meeting a host no user has. One set-based UPDATE; a second run
     * finds nothing to do. A failed one (a deadlock, a lock-wait
     * timeout) throws with the database's error, so the step is
     * recorded and retried rather than stamped done.
     *
     * @return int Meetings stamped
     * @throws \RuntimeException When the UPDATE fails
     */
    public function backfillHostsFromJobLead(): int
    {
        $result = $this->db->query(
            $this->db->prepare(
                'UPDATE %i AS m
                 INNER JOIN %i AS j ON j.id = m.job_id
                 SET m.host_user_id = j.assigned_to,
                     m.updated_at = m.updated_at
                 WHERE m.host_user_id IS NULL
                   AND j.assigned_to > 0',
                $this->table,
                JobTable::tableName()
            )
        );

        if ($result === false) {
            throw new \RuntimeException('Meeting host backfill failed: ' . $this->db->last_error);
        }

        return (int) $result;
    }
}

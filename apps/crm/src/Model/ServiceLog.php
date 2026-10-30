<?php
// src/Model/ServiceLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\Traits\HasCompletion;
use TSSG\Works\Crm\Repository\ServiceLogRepository;
use TSSG\Works\Crm\Service\ServiceLogService;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Model\AbstractModel;

/**
 * Service log -- the after-action record for a service visit.
 *
 * Created manually after a visit is conducted, tied to its
 * visit via visit_id (one log per visit). job_id mirrors the
 * visit's service so the per-service logs list keeps working.
 * Admin fills in notes, attaches files, and marks complete;
 * completion flips the parent visit's status. Trashing a
 * completed log returns its visit to scheduled, and restoring
 * one passes ServiceLogService::restoreForVisit(), which refuses
 * when the visit already has another live log.
 *
 * completed_by records who completed the log. Every complete path
 * passes ServiceLogService::complete(), which stamps it; reopen()
 * clears it. A log completed before 1.1.0 has it blank.
 */
class ServiceLog extends AbstractModel implements RowScoped
{
    use HasCompletion {
        reopen as private reopenCompletion;
    }
    use HasDateFilter;

    protected static string $uploadDir = 'service-logs';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'notes'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'notes'        => 'plaintext',
            'completed_by' => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'notes' => ['max_length' => 10000],
        ];
    }

    // -- Display

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    public function formattedDate(): string
    {
        return FormatUtils::date($this->service_date);
    }

    /**
     * A log has no title of its own: it is the record of a visit's
     * day. The page header and every save's answer (ModelSaveHandler)
     * read this, so a save never renames the header "Untitled".
     */
    public function displayTitle(): string
    {
        return 'Service Log for ' . $this->formattedDate();
    }

    public function notesPreview(int $length = 80): string
    {
        return $this->truncateText(
            (string) ($this->notes ?? ''),
            $length
        );
    }

    // -- Relations

    /**
     * The visit this log records, or null for legacy logs with
     * no visit link.
     */
    public function visit(): ?ServiceVisit
    {
        if (!$this->visit_id) {
            return null;
        }
        return ServiceVisit::find((int) $this->visit_id);
    }

    /**
     * Who may act on this log (Access::canActOn()): the lead comes
     * from the log's visit when it has one, else from the service
     * the log was written against. A log with no visit (its visit
     * was hard-deleted and the foreign key set visit_id to NULL)
     * has no assignee, so only managers and the lead reach it.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        if (Access::canViewAllSchedules($userId)) {
            return true;
        }

        $visit   = $this->visit_id ? $this->visit() : null;
        $service = $visit?->service() ?? Service::find((int) $this->job_id);

        if (Access::leads($userId, (int) ($service?->assigned_to ?? 0))) {
            return true;
        }

        if ($ability === 'manage' || $visit === null) {
            return false;
        }

        return $visit->isAssignedTo($userId) && Access::isFieldUser($userId);
    }

    // -- Lifecycle

    /** Reopening clears the author along with the completion stamp. */
    public function reopen(): void
    {
        $this->reopenCompletion();
        $this->completed_by = null;
    }

    /**
     * A completed log's visit returns to scheduled; an open log
     * leaves its visit as it is, so a skipped visit is never
     * revived. A second trash of an already-trashed log flips
     * nothing: softDelete() reports true with no row changed, and
     * by then the visit may hold a new completed log.
     */
    public function delete(): bool
    {
        $wasLive = !$this->isDeleted();

        if (!parent::delete()) {
            return false;
        }

        if ($wasLive && $this->isCompleted() && class_exists(ServiceLogService::class)) {
            ServiceLogService::flipVisit($this, ServiceVisit::STATUS_SCHEDULED, ServiceVisit::STATUS_COMPLETED);
        }

        return true;
    }

    /**
     * Refused when the visit already has another live log. The
     * services module is paid; the free build restores the row
     * alone.
     */
    public function restore(): bool
    {
        if (class_exists(ServiceLogService::class) && !ServiceLogService::restoreForVisit($this)) {
            return false;
        }

        return parent::restore();
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'is_completed' => [
                '0' => 'Incomplete',
                '1' => 'Completed',
            ],
            'service_date_range' => static::getDateRangeOptions(),
            default              => [],
        };
    }

    /** @return static[] */
    public static function findByJobRecent(int $jobId, int $limit = 10): array
    {
        return static::repo()?->findByJobRecent($jobId, $limit) ?? [];
    }

    /**
     * The service's last few logs as plain rows, newest first by
     * service date, trashed logs left out.
     *
     * This is the one named exception to assignee scoping
     * (CALENDAR.md Part 5): a visit's viewer sees what was done
     * last on the service without opening other people's logs. So
     * the rows are read-only and carry no links. The author is
     * completed_by, blank until a log is completed and on one
     * completed before 1.1.0; the authors are primed in one
     * cache_users() call before they are named. Notes are plain
     * text, escaped by the template.
     *
     * @return list<array{id: int, date: string, author: string, notes: string, is_completed: bool}>
     */
    public static function recentSummaries(int $jobId, int $limit = 3): array
    {
        $logs = static::repo()?->findByJobRecent($jobId, $limit) ?? [];

        $authorIds = [];
        foreach ($logs as $log) {
            $authorIds[] = (int) ($log->completed_by ?? 0);
        }

        $authorIds = array_values(array_unique(array_filter($authorIds)));
        if ($authorIds) {
            cache_users($authorIds);
        }

        $rows = [];
        foreach ($logs as $log) {
            $authorId = (int) ($log->completed_by ?? 0);

            $rows[] = [
                'id'           => (int) $log->id,
                'date'         => $log->formattedDate(),
                'author'       => $authorId > 0 ? UserSettings::displayName($authorId) : '',
                'notes'        => trim((string) ($log->notes ?? '')),
                'is_completed' => $log->isCompleted(),
            ];
        }

        return $rows;
    }

    public static function countByJob(int $jobId): int
    {
        return static::repo()?->countByJob($jobId) ?? 0;
    }

    /**
     * Batch file counts keyed by service log ID.
     *
     * @return array<int, int>
     */
    public static function fileCountsByIds(array $logIds): array
    {
        if (empty($logIds)) {
            return [];
        }
        $repo = new \TSSG\Works\Repository\FileRepository();
        return $repo->countByOwners(static::class, $logIds);
    }

    /** Admin edit URL for this service log. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-service-log-edit&id=' . $this->id);
    }

    protected static function repositoryClass(): string
    {
        return ServiceLogRepository::class;
    }
}

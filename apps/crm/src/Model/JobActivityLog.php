<?php
// src/Model/JobActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Model\ActivityLog;

/**
 * Job-scoped activity log: the rows logged against a project, a
 * service or a service's visits and logs, as
 * CrmApp::activityScopes() lists the classes.
 *
 * recordField() writes the line a field action leaves on the
 * visit's service, whoever took it and wherever it settled.
 */
class JobActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_CREATED               = 'created';
    public const ACTION_AUTO_STARTED          = 'auto_started';
    public const ACTION_TASK_ADDED            = 'task_added';
    public const ACTION_TASK_COMPLETED        = 'task_completed';
    public const ACTION_TASK_REOPENED         = 'task_reopened';
    public const ACTION_TASK_SENT             = 'task_sent';
    public const ACTION_SERVICE_LOG_COMPLETED = 'service_log_completed';
    public const ACTION_SERVICE_LOG_SENT      = 'service_log_sent';
    public const ACTION_VISIT_GENERATED       = 'visit_generated';
    public const ACTION_VISIT_ADDED           = 'visit_added';
    public const ACTION_VISIT_SKIPPED         = 'visit_skipped';
    public const ACTION_VISIT_RESCHEDULED     = 'visit_rescheduled';
    public const ACTION_VISIT_RESTORED        = 'visit_restored';
    public const ACTION_VISIT_ASSIGNED        = 'visit_assigned';
    public const ACTION_VISIT_OVERLAP_APPROVED = 'visit_overlap_approved';
    public const ACTION_SCHEDULE_RESET        = 'schedule_reset';
    public const ACTION_FIELD_ACTION          = 'field_action';
    public const ACTION_SERVICE_ENDED         = 'service_ended';
    public const ACTION_SERVICE_RENEWED       = 'service_renewed';
    public const ACTION_MEETING_SENT          = 'meeting_sent';
    public const ACTION_MEETING_ACCEPTED      = 'meeting_accepted';
    public const ACTION_MEETING_REJECTED      = 'meeting_rejected';
    public const ACTION_MEETING_RESCHEDULED   = 'meeting_rescheduled';
    public const ACTION_MEETING_CONFIRMED     = 'meeting_confirmed';
    public const ACTION_MEETING_CANCELLED     = 'meeting_cancelled';
    public const ACTION_PHOTOS_FROM_EMAIL     = 'photos_from_email';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_CREATED               => 'Created',
                self::ACTION_AUTO_STARTED          => 'Auto-Started',
                self::ACTION_TASK_ADDED            => 'Task Added',
                self::ACTION_TASK_COMPLETED        => 'Task Completed',
                self::ACTION_TASK_REOPENED         => 'Task Reopened',
                self::ACTION_TASK_SENT             => 'Task Sent',
                self::ACTION_SERVICE_LOG_COMPLETED => 'Service Log Completed',
                self::ACTION_SERVICE_LOG_SENT      => 'Service Log Sent',
                self::ACTION_VISIT_GENERATED       => 'Visit Generated',
                self::ACTION_VISIT_ADDED           => 'Visit Added',
                self::ACTION_VISIT_SKIPPED         => 'Visit Skipped',
                self::ACTION_VISIT_RESCHEDULED     => 'Visit Rescheduled',
                self::ACTION_VISIT_RESTORED        => 'Visit Restored',
                self::ACTION_VISIT_ASSIGNED        => 'Visit Reassigned',
                self::ACTION_VISIT_OVERLAP_APPROVED => 'Overlap Approved',
                self::ACTION_SCHEDULE_RESET        => 'Schedule Reset',
                self::ACTION_FIELD_ACTION          => 'Field Action',
                self::ACTION_SERVICE_ENDED         => 'Service Ended',
                self::ACTION_SERVICE_RENEWED       => 'Service Renewed',
                self::ACTION_MEETING_SENT          => 'Meeting Sent',
                self::ACTION_MEETING_ACCEPTED      => 'Meeting Accepted',
                self::ACTION_MEETING_REJECTED      => 'Meeting Declined',
                self::ACTION_MEETING_RESCHEDULED   => 'Meeting Rescheduled',
                self::ACTION_MEETING_CONFIRMED     => 'Meeting Confirmed',
                self::ACTION_MEETING_CANCELLED     => 'Meeting Cancelled',
                self::ACTION_PHOTOS_FROM_EMAIL     => 'Photos Saved from an Email',
            ],
            default => [],
        };
    }

    /**
     * The one writer of the field action line (CALENDAR.md Part 11,
     * Audit): "{what} in the field on visit #45 by Alex", logged on
     * the visit's service. The actor is passed in rather than read
     * through recordAdmin(), because a card payment settles on the
     * webhook, which has no current user.
     *
     * Null when the visit's service is gone.
     */
    public static function recordField(
        ServiceVisit $visit,
        string $what,
        int $actorId,
        array $meta = []
    ): ?ActivityLog {
        $service = $visit->service();

        if (!$service) {
            return null;
        }

        $name = $actorId > 0 ? UserSettings::displayName($actorId) : '';
        $desc = $what . ' in the field on visit #' . (int) $visit->id;

        if ($name !== '') {
            $desc .= ' by ' . $name;
        }

        return self::record(
            $service,
            self::ACTION_FIELD_ACTION,
            $desc,
            ['visit_id' => (int) $visit->id] + $meta,
            $actorId > 0 ? 'admin' : 'system',
            $actorId > 0 ? $actorId : null
        );
    }
}

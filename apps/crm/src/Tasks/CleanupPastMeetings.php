<?php
// src/Tasks/CleanupPastMeetings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Tasks\AbstractTask;

/**
 * Daily soft-delete of past meetings that were never answered
 * (pending, rescheduled) or were rejected. Accepted meetings stay
 * as calendar history; cancelled ones are left alone too, though
 * the calendar does not show them. The filter is
 * MeetingRepository::findPastMeetingIds(). Recoverable:
 * CleanupSoftDeletedRecords purges them once they age past the
 * soft-delete retention window.
 */
class CleanupPastMeetings extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_cleanup_past_meetings';
    }

    protected static function handle(): void
    {
        $repo = Meeting::repo();
        if (!$repo) {
            return;
        }

        $ids = $repo->findPastMeetingIds(current_time('Y-m-d'));

        $deleted = 0;
        foreach ($ids as $id) {
            $meeting = Meeting::find($id);
            if ($meeting && $meeting->delete()) {
                $deleted++;
            }
        }

        if ($deleted > 0) {
            static::log("Soft-deleted {$deleted} past meeting(s).");
        }
    }
}

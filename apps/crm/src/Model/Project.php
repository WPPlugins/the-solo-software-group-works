<?php
// src/Model/Project.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Crm\Service\JobService;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Model\CalendarEntry;

/**
 * Project -- a one-time, scoped engagement with a defined
 * start date, due date, and deliverable.
 *
 * Scheduled messages:
 *   project-reminder   Manager, N days before start_date.
 *   project-due        Manager, N days before due_date.
 *
 * The manager-reminder fields (remind_admin / admin_remind_days)
 * are declared here rather than on AbstractJob: they are a
 * project concern, since services drive reminders from their
 * visit rows instead.
 *
 * Calendar: one all-day row from start_date through due_date,
 * shown to the lead, blocking nothing. It is the one entry that
 * spans several days in a single row. A draft, a trashed project
 * or one with neither date declares nothing.
 */
class Project extends AbstractJob implements HasScheduledMessages, HasCalendarEntries
{
    use SchedulesMessages;
    use DeclaresCalendarEntries;

    public const TYPE = 'project';

    // -- Field declarations

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'status', 'start_date', 'due_date', 'remind_admin',
            'admin_remind_days', 'estimated_cost', 'actual_cost'
        ]);
    }

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'remind_admin'      => 'bool',
            'admin_remind_days' => 'positive_int',
        ]);
    }

    /**
     * Days until due date. Negative means overdue. Returns
     * null if no due date set.
     */
    public function daysUntilDue(): ?int
    {
        if (!$this->due_date) {
            return null;
        }

        $now = new \DateTime(current_time('Y-m-d'));
        $due = new \DateTime($this->due_date);

        return (int) $now->diff($due)->format('%r%a');
    }

    public function isOverdue(): bool
    {
        $days = $this->daysUntilDue();
        return $days !== null && $days < 0 && $this->status === self::STATUS_ACTIVE;
    }

    // -- HasScheduledMessages

    public function desiredSchedules(): array
    {
        if ($this->draft) {
            return [];
        }

        if ($this->status === self::STATUS_COMPLETE) {
            return [];
        }

        $entries = [];

        $entries = array_merge($entries, $this->datedReminders(
            'project-reminder',
            (string) ($this->start_date ?? '')
        ));

        $entries = array_merge($entries, $this->datedReminders(
            'project-due',
            (string) ($this->due_date ?? '')
        ));

        // Drop entries whose computed time has already passed;
        // stale reminders dispatched after the date is moot.
        $now = time();
        $entries = array_values(array_filter(
            $entries,
            static fn (array $e) => strtotime($e['scheduled_for']) >= $now
        ));

        return $entries;
    }

    public function defaultRecipient(): ?object
    {
        return $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
    }

    // -- HasCalendarEntries

    /**
     * One row covering the project's dates. Either date alone
     * stands for both; a due date before the start is read as the
     * start, so the row never ends before it begins.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || $this->isDeleted() || $this->isDraft()) {
            return [];
        }

        $start = (string) ($this->start_date ?: $this->due_date);
        $last  = (string) ($this->due_date ?: $this->start_date);

        if ($start === '') {
            return [];
        }

        $first = $this->calendarWindow($start, null, null);
        $final = $this->calendarWindow($last, null, null);
        if ($first === null || $final === null) {
            return [];
        }

        if ($last < $start) {
            $final = $first;
        }

        $lead = (int) $this->assigned_to ?: null;

        return [[
            'entry_key'    => CalendarEntry::entryKey(1),
            'kind'         => CalendarEntry::KIND_PROJECT,
            'status'       => (string) ($this->status ?? ''),
            'user_id'      => $lead,
            'lead_user_id' => $lead,
            'client_id'    => (int) $this->client_id ?: null,
            'job_id'       => (int) $this->id,
            'starts_at'    => $first['starts_at'],
            'ends_at'      => $final['ends_at'],
            'all_day'      => 1,
            'blocks_time'  => 0,
            'span_day'     => 1,
            'span_days'    => 1,
            'uid'          => CalendarEntry::uid(CalendarEntry::KIND_PROJECT, (int) $this->id),
        ]];
    }

    // -- Internals

    /**
     * Build the manager reminder entry for a given (slug, target
     * date), when the manager reminder is enabled.
     *
     * @return array<int, array>
     */
    private function datedReminders(string $slug, string $date): array
    {
        if ($date === '') {
            return [];
        }

        // A lead outside the core tier (moved to Servicer, or out of
        // the CRM) cannot open the project the reminder links to, so
        // the project has no lead to remind; JobService::
        // stillScheduled() refuses a row queued before the change.
        if (
            $this->remind_admin
            && $this->admin_remind_days
            && $this->assigned_to
            && Access::isCrmUser((int) $this->assigned_to)
        ) {
            $admin = get_user_by('id', (int) $this->assigned_to);
            if ($admin) {
                return [$this->reminderEntry(
                    $slug,
                    $date,
                    (int) $this->admin_remind_days,
                    $admin
                )];
            }
        }

        return [];
    }

    private function reminderEntry(
        string $slug,
        string $date,
        int $daysBefore,
        object $recipient
    ): array {
        return [
            'slug'          => $slug,
            'scheduled_for' => gmdate(
                'Y-m-d 09:00:00',
                strtotime("-{$daysBefore} days", strtotime($date))
            ),
            'context'       => ['project_id' => (int) $this->id],
            'recipient'     => $recipient,
            'gate'          => [JobService::class, 'stillScheduled'],
        ];
    }

    protected static function repositoryClass(): string
    {
        return ProjectRepository::class;
    }
}

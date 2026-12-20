<?php
// src/Model/Meeting.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;

/**
 * Meeting/appointment request model.
 *
 * Standalone record optionally linked to a job. Created
 * from job, proposal, or client action panels. Status
 * flow: draft -> pending (sent) -> accepted/rejected/
 * rescheduled/cancelled. Rescheduled meetings return to
 * pending when the admin counters with a new time. A meeting
 * the client already agreed to is kept as accepted in the one
 * step, with no request (MeetingService::sendConfirmation()).
 *
 * Does NOT use the AbstractModel draft promotion system.
 * Lifecycle is managed entirely through the status column.
 *
 * host_user_id is the user the meeting belongs to: whoever sent
 * it, stamped once by MeetingService (sendRequest() or
 * sendConfirmation()) when it is created. A counter or a
 * reschedule never restamps it.
 *
 * Calendar: one row on the host's schedule, at the chosen date
 * and time (the client's counter while rescheduled), all day
 * when there is no time. Only an accepted, timed meeting blocks
 * the slot. Draft, rejected, cancelled and trashed meetings
 * declare nothing.
 */
class Meeting extends AbstractModel implements HasCalendarEntries
{
    use DeclaresCalendarEntries;

    protected static string $uploadDir = 'meetings';

    public const DURATION_OPTIONS = [
        15  => '15 minutes',
        30  => '30 minutes',
        60  => '1 hour',
        90  => '1.5 hours',
        120 => '2 hours',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'title'       => 'text',
            'description' => 'plaintext',
            'location'    => 'text',
            'reject_reason' => 'plaintext',
            'host_user_id'  => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'         => ['max_length' => 255],
            'description'   => ['max_length' => 10000],
            'location'      => ['max_length' => 500],
            'reject_reason' => ['max_length' => 5000],
        ];
    }

    // -- Draft bypass (meetings use status enum)

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Status guards

    public function canSend(): bool
    {
        return in_array($this->status, [
            'draft', 'rescheduled',
        ], true)
            && $this->client_id
            && $this->proposed_date;
    }

    public function canAccept(): bool
    {
        return $this->status === 'pending';
    }

    public function canReject(): bool
    {
        return $this->status === 'pending';
    }

    public function canReschedule(): bool
    {
        return $this->status === 'pending';
    }

    public function canResend(): bool
    {
        return $this->status === 'rescheduled';
    }

    /**
     * Whether the admin can accept the client's counter-proposal.
     */
    public function canAdminAccept(): bool
    {
        return $this->status === 'rescheduled'
            && $this->client_proposed_date;
    }

    /**
     * Whether the admin can cancel. Any live meeting qualifies;
     * rejected and cancelled are already terminal.
     */
    /**
     * The live set (pending, rescheduled, accepted), and only out of
     * the trash: a trashed meeting is gone to the person who put it
     * there, and cancelling or moving one sent its client a notice
     * (security pass 5, R8a F9).
     */
    public function canCancel(): bool
    {
        return !$this->isDeleted()
            && in_array($this->status, [
                'pending', 'rescheduled', 'accepted',
            ], true);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isAccepted(): bool
    {
        return $this->status === 'accepted';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isRescheduled(): bool
    {
        return $this->status === 'rescheduled';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    // -- Display helpers

    public function durationLabel(): string
    {
        $min = (int) $this->duration_minutes;

        if (isset(self::DURATION_OPTIONS[$min])) {
            return self::DURATION_OPTIONS[$min];
        }

        if ($min > 0) {
            $hours     = floor($min / 60);
            $remaining = $min % 60;

            if ($hours && $remaining) {
                return "{$hours}h {$remaining}m";
            }

            return $hours
                ? "{$hours} hour" . ($hours > 1 ? 's' : '')
                : "{$min} minutes";
        }

        return '';
    }

    public function formattedDate(): string
    {
        return $this->proposed_date
            ? FormatUtils::date($this->proposed_date)
            : '';
    }

    public function formattedTime(): string
    {
        if (!$this->proposed_time) {
            return '';
        }

        return gmdate('g:i A', strtotime($this->proposed_time));
    }

    public function formattedClientDate(): string
    {
        return $this->client_proposed_date
            ? FormatUtils::date($this->client_proposed_date)
            : '';
    }

    public function formattedClientTime(): string
    {
        if (!$this->client_proposed_time) {
            return '';
        }

        return gmdate('g:i A', strtotime($this->client_proposed_time));
    }

    // -- Chosen date and time

    /**
     * The date the meeting is currently set for: the client's
     * counter while it is rescheduled, otherwise the proposal.
     */
    public function chosenDate(): ?string
    {
        return $this->readsClientProposal()
            ? $this->client_proposed_date
            : $this->proposed_date;
    }

    /** The time that goes with chosenDate(); null when untimed. */
    public function chosenTime(): ?string
    {
        return $this->readsClientProposal()
            ? $this->client_proposed_time
            : $this->proposed_time;
    }

    /** No time chosen: the meeting is for the day, not an hour. */
    public function isUntimed(): bool
    {
        $time = $this->chosenTime();
        return $time === null || $time === '';
    }

    /**
     * Start of the chosen slot in the site timezone. An untimed
     * meeting starts at midnight, and endDateTime() runs it to the
     * next one.
     */
    public function proposedDateTime(): ?\DateTimeImmutable
    {
        $date = $this->chosenDate();

        if (!$date) {
            return null;
        }

        $str = $date . ' ' . ($this->chosenTime() ?: '00:00:00');

        try {
            return new \DateTimeImmutable($str, wp_timezone());
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * End of the chosen slot: the next midnight for an untimed
     * meeting, otherwise the start plus duration_minutes (an hour
     * when none is set). The calendar row and the .ics both read
     * this pair.
     */
    public function endDateTime(): ?\DateTimeImmutable
    {
        $start = $this->proposedDateTime();

        if (!$start) {
            return null;
        }

        if ($this->isUntimed()) {
            return $start->modify('+1 day');
        }

        $minutes = (int) $this->duration_minutes;

        return $start->modify('+' . ($minutes > 0 ? $minutes : 60) . ' minutes');
    }

    private function readsClientProposal(): bool
    {
        return $this->status === 'rescheduled'
            && !empty($this->client_proposed_date);
    }

    /**
     * A time as the column stores it, H:i:s, read the way PHP reads
     * one ("14:30", "2:30 PM"); null for blank or for words that are
     * no time. The by-hand form and the assistant's two meeting tools
     * read through here: the tools stored the model's text as it came,
     * and "2:30 PM" became 02:30 while the question said 2:30 PM
     * (security pass 5, R8a F10).
     */
    public static function clockTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $stamp = strtotime($value);

        return $stamp === false ? null : gmdate('H:i:s', $stamp);
    }

    /**
     * Whether a raw date (+ optional time) falls before now, in the
     * site timezone. A missing or unparseable time counts as start of
     * day. Used to reject meetings proposed in the past from either
     * side (admin send, client reschedule).
     */
    public static function dateTimeIsPast(string $date, ?string $time = null): bool
    {
        $date = trim($date);
        if ($date === '' || strtotime($date) === false) {
            return false;
        }

        $time = trim((string) $time);
        $stamp = $date . ' ' . ($time !== '' && strtotime($time) !== false
            ? $time
            : '00:00:00');

        try {
            $proposed = new \DateTimeImmutable($stamp, wp_timezone());
        } catch (\Exception) {
            return false;
        }

        $now = new \DateTimeImmutable('now', wp_timezone());

        return $proposed < $now;
    }

    public function statusBadgeClass(): string
    {
        return 'tssg-badge tssg-badge-status-'
            . ($this->status ?? 'draft');
    }

    // -- Sanitizer overrides (date/time normalization)

    /**
     * Legacy wrapper. MeetingHandler calls this explicitly
     * before save. setAutoFields also generates the token as
     * a safety net, but this method preserves the existing
     * caller contract.
     */
    public function generateToken(): string
    {
        $this->public_token = $this->generatePublicToken();
        return $this->public_token;
    }

    protected function sanitizeProposedDate(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return ($v !== '' && strtotime($v) !== false)
            ? gmdate('Y-m-d', strtotime($v))
            : null;
    }

    protected function sanitizeProposedTime(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return ($v !== '' && strtotime($v) !== false)
            ? gmdate('H:i:s', strtotime($v))
            : null;
    }

    protected function sanitizeClientProposedDate(
        mixed $value
    ): ?string {
        return $this->sanitizeProposedDate($value);
    }

    protected function sanitizeClientProposedTime(
        mixed $value
    ): ?string {
        return $this->sanitizeProposedTime($value);
    }

    protected function sanitizeDurationMinutes(mixed $value): ?int
    {
        $v = (int) ($value ?? 0);
        return $v > 0 ? $v : null;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    // -- HasCalendarEntries

    /**
     * One row for the chosen slot on the host's schedule. A sent
     * meeting shows while it waits for an answer; only once it is
     * accepted, and only when it has a time, does it block the
     * slot. Draft, rejected and cancelled meetings declare
     * nothing, and neither does a trashed one.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || $this->isDeleted()) {
            return [];
        }

        // An unset status is the column default.
        $status = (string) ($this->status ?: 'draft');
        if (in_array($status, ['draft', 'rejected', 'cancelled'], true)) {
            return [];
        }

        $start = $this->proposedDateTime();
        $end   = $this->endDateTime();
        if (!$start || !$end) {
            return [];
        }

        $host  = (int) $this->host_user_id ?: null;
        $timed = !$this->isUntimed();

        return [[
            'entry_key'    => CalendarEntry::entryKey(1),
            'kind'         => CalendarEntry::KIND_MEETING,
            'status'       => $status,
            'user_id'      => $host,
            'lead_user_id' => $host,
            'client_id'    => (int) $this->client_id ?: null,
            'job_id'       => (int) $this->job_id ?: null,
            'starts_at'    => $start->format('Y-m-d H:i:s'),
            'ends_at'      => $end->format('Y-m-d H:i:s'),
            'all_day'      => $timed ? 0 : 1,
            'blocks_time'  => $status === 'accepted' && $timed ? 1 : 0,
            'span_day'     => 1,
            'span_days'    => 1,
            'uid'          => CalendarEntry::uid(CalendarEntry::KIND_MEETING, (int) $this->id),
        ]];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MeetingRepository::class;
    }
}

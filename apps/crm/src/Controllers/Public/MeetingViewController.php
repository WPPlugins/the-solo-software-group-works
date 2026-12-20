<?php
// src/Controllers/Public/MeetingViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Service\MeetingService;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Service\IcsService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Controllers\Public\AbstractPublicController;

/**
 * Public meeting view/respond page.
 *
 * URL: https://site.com/tssg/meeting/TOKEN
 *
 * GET: renders meeting details with accept/reject/reschedule form.
 * POST: processes client response and fires admin notification.
 * GET with ?ics=1: downloads .ics calendar file.
 *
 * Activity logs against the context model: job if job_id
 * exists, otherwise client. Uses MeetingService::logActivity()
 * with 'client' actor type.
 */
final class MeetingViewController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_meeting';
    }

    protected static function rewriteSlug(): string
    {
        return 'meeting';
    }

    protected static function handle(string $token): void
    {
        // Both meeting views share one stylesheet; the result card
        // rides public-result.css, scoped to its own body class.
        PublicAssets::style('tssg-meeting-view', 'public/meeting-view.css', root: 'crm');
        PublicAssets::style('tssg-public-result', 'public/public-result.css');

        $repo    = new MeetingRepository();
        $meeting = $repo->findByToken($token);

        if (!$meeting) {
            self::renderPage(
                'public.meeting.meeting-responded',
                [
                    'title'   => 'Meeting Not Found',
                    'heading' => 'Meeting Not Found',
                    'message' => 'This link is invalid or the meeting '
                        . 'has been removed. Please contact us '
                        . 'for assistance.',
                    'success' => false,
                ],
                404
            );
            return;
        }

        // .ics download (after accepting)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only calendar download keyed by the meeting token
        if (sanitize_key($_GET['ics'] ?? '') === '1') {
            self::downloadIcs($meeting);
            return;
        }

        // Handle POST response
        if (self::isPost()) {
            self::handleResponse($meeting);
            return;
        }

        // Already responded
        if (in_array($meeting->status, [
            'accepted', 'rejected',
        ], true)) {
            self::renderResponded($meeting);
            return;
        }

        // Cancelled request: the link is retired, so show a closed
        // message instead of the accept / propose form.
        if ($meeting->status === 'cancelled') {
            self::renderPage(
                'public.meeting.meeting-responded',
                [
                    'title'   => 'Meeting Unavailable',
                    'heading' => 'No Longer Available',
                    'message' => 'This meeting request has been cancelled '
                        . 'and is no longer available. Please contact us '
                        . 'if you have any questions.',
                    'success' => false,
                ]
            );
            return;
        }

        // Show meeting details + respond form
        self::renderMeetingPage($meeting);
    }

    // -- Render: meeting details + respond form

    private static function renderMeetingPage(
        Meeting $meeting,
        ?string $error = null
    ): void {
        $client = AbstractClient::resolveById(
            (int) $meeting->client_id
        );

        self::renderPage(
            'public.meeting.meeting-view',
            [
                'title'      => $meeting->title ?? 'Meeting Request',
                'meeting'    => $meeting,
                'client'     => $client,
                'token'      => $meeting->public_token,
                'nonceField' => static::nonceField((string) $meeting->public_token),
                'error'      => $error,
                'minDate'    => wp_date('Y-m-d'),
            ]
        );
    }

    // -- Render: already responded

    private static function renderResponded(
        Meeting $meeting
    ): void {
        $isAccepted = $meeting->isAccepted();

        $heading = $isAccepted
            ? 'Meeting Confirmed'
            : 'Meeting Declined';

        $message = $isAccepted
            ? 'This meeting has been confirmed. '
              . 'You can download the calendar invite below.'
            : 'This meeting was declined.';

        self::renderPage(
            'public.meeting.meeting-responded',
            [
                'title'   => $heading,
                'heading' => $heading,
                'message' => $message,
                'success' => $isAccepted,
                'meeting' => $meeting,
                'showIcs' => $isAccepted,
                'icsUrl'  => self::icsUrl($meeting),
            ]
        );
    }

    /**
     * The meeting's .ics download: its own page with ?ics=1, built on
     * publicUrl() so the link carries the permalinks' trailing slash
     * and answers without a canonical redirect.
     */
    public static function icsUrl(Meeting $meeting): string
    {
        return add_query_arg('ics', '1', self::publicUrl((string) $meeting->public_token));
    }

    // -- Handle POST response

    private static function handleResponse(Meeting $meeting): void
    {
        $input = self::verifiedInput((string) $meeting->public_token, [
            'meeting_action'       => 'key',
            'reject_reason'        => 'textarea',
            'client_proposed_date' => 'text',
            'client_proposed_time' => 'text',
        ]);

        if ($input === null) {
            self::renderMeetingPage($meeting, self::EXPIRED_MESSAGE);
            return;
        }

        match ($input['meeting_action']) {
            'accept'     => self::accept($meeting),
            'reject'     => self::reject($meeting, $input['reject_reason']),
            'reschedule' => self::reschedule($meeting, $input['client_proposed_date'], $input['client_proposed_time']),
            default      => self::renderMeetingPage($meeting),
        };
    }

    // -- Accept

    private static function accept(Meeting $meeting): void
    {
        if (!$meeting->canAccept()) {
            self::renderResponded($meeting);
            return;
        }

        $meeting->status       = 'accepted';
        $meeting->responded_at = current_time('mysql');
        $meeting->save();

        $client = AbstractClient::resolveById(
            (int) $meeting->client_id
        );

        if ($client) {
            $meetingUrl = self::publicUrl($meeting->public_token);
            $admin      = NotificationService::adminRecipient();

            if ($admin) {
                NotificationService::dispatch(
                    slug:      'meeting-accepted',
                    recipient: $admin,
                    objects:   ['client' => $client],
                    extraCtx:  [
                        'meeting_title'      => $meeting->title ?? 'Meeting',
                        'meeting_date'       => $meeting->formattedDate(),
                        'meeting_time'       => $meeting->formattedTime(),
                        'meeting_admin_link' => self::adminClientUrl($client),
                        'meeting_ics_link'   => self::icsUrl($meeting),
                    ]
                );
            }

            // Client receipt for their own acceptance (the meeting is now
            // confirmed). client_name is left to the recipient cascade so
            // the greeting uses the primary contact / person name.
            NotificationService::dispatch(
                slug:      'meeting-booked',
                recipient: $client,
                objects:   ['client' => $client, 'meeting' => $meeting],
                extraCtx:  [
                    'meeting_title'    => $meeting->title ?? 'Meeting',
                    'meeting_date'     => $meeting->formattedDate(),
                    'meeting_time'     => $meeting->formattedTime(),
                    'meeting_link'     => $meetingUrl,
                    'meeting_ics_link' => self::icsUrl($meeting),
                ]
            );

            self::logMeetingActivity(
                $meeting, JobActivityLog::ACTION_MEETING_ACCEPTED, $client
            );
        }

        self::renderPage(
            'public.meeting.meeting-responded',
            [
                'title'   => 'Meeting Confirmed',
                'heading' => 'Meeting Confirmed',
                'message' => 'Thank you! The meeting has been confirmed.',
                'success' => true,
                'meeting' => $meeting,
                'showIcs' => true,
                'icsUrl'  => self::icsUrl($meeting),
            ]
        );
    }

    // -- Reject

    private static function reject(Meeting $meeting, string $reason): void
    {
        if (!$meeting->canReject()) {
            self::renderResponded($meeting);
            return;
        }

        $meeting->status        = 'rejected';
        $meeting->reject_reason = $reason ?: null;
        $meeting->responded_at  = current_time('mysql');
        $meeting->save();

        $client = AbstractClient::resolveById(
            (int) $meeting->client_id
        );

        if ($client) {
            $admin = NotificationService::adminRecipient();

            if ($admin) {
                // The meeting rides along so {reject_reason} is built
                // per channel (MergeTags::reasonBlock()).
                NotificationService::dispatch(
                    slug:      'meeting-rejected',
                    recipient: $admin,
                    objects:   ['client' => $client, 'meeting' => $meeting],
                    extraCtx:  [
                        'meeting_title'      => $meeting->title ?? 'Meeting',
                        'meeting_date'       => $meeting->formattedDate(),
                        'meeting_admin_link' => self::adminClientUrl($client),
                    ]
                );
            }

            self::logMeetingActivity(
                $meeting, JobActivityLog::ACTION_MEETING_REJECTED, $client
            );
        }

        self::renderPage(
            'public.meeting.meeting-responded',
            [
                'title'   => 'Meeting Declined',
                'heading' => 'Meeting Declined',
                'message' => 'The meeting has been declined. '
                    . 'We will be in touch if needed.',
                'success' => false,
                'meeting' => $meeting,
                'showIcs' => false,
            ]
        );
    }

    // -- Reschedule

    private static function reschedule(Meeting $meeting, string $newDate, string $newTime): void
    {
        if (!$meeting->canReschedule()) {
            self::renderResponded($meeting);
            return;
        }

        $newDate = trim($newDate);
        $newTime = trim($newTime);

        if (!$newDate || strtotime($newDate) === false) {
            self::renderMeetingPage($meeting, 'Please select a valid date to propose.');
            return;
        }

        if (Meeting::dateTimeIsPast($newDate, $newTime)) {
            self::renderMeetingPage($meeting, 'Please choose a time that is not in the past.');
            return;
        }

        $meeting->status               = 'rescheduled';
        $meeting->client_proposed_date  = gmdate(
            'Y-m-d', strtotime($newDate)
        );
        $meeting->client_proposed_time  = ($newTime && strtotime($newTime) !== false)
            ? gmdate('H:i:s', strtotime($newTime))
            : null;
        $meeting->responded_at          = current_time('mysql');
        $meeting->save();

        $client = AbstractClient::resolveById(
            (int) $meeting->client_id
        );

        if ($client) {
            $admin = NotificationService::adminRecipient();

            if ($admin) {
                NotificationService::dispatch(
                    slug:      'meeting-rescheduled',
                    recipient: $admin,
                    objects:   ['client' => $client],
                    extraCtx:  [
                        'meeting_title'      => $meeting->title ?? 'Meeting',
                        'meeting_date'       => $meeting->formattedClientDate(),
                        'meeting_time'       => $meeting->formattedClientTime(),
                        'meeting_admin_link' => self::adminClientUrl(
                            $client, (int) $meeting->id
                        ),
                    ]
                );
            }

            self::logMeetingActivity(
                $meeting, JobActivityLog::ACTION_MEETING_RESCHEDULED, $client
            );
        }

        self::renderPage(
            'public.meeting.meeting-responded',
            [
                'title'   => 'Alternative Time Proposed',
                'heading' => 'Alternative Time Proposed',
                'message' => 'Thank you! Your proposed time has been '
                    . 'sent. You will hear back shortly.',
                'success' => true,
                'meeting' => $meeting,
                'showIcs' => false,
            ]
        );
    }

    // -- .ics download

    private static function downloadIcs(Meeting $meeting): void
    {
        // The calendar row lends its UID and SEQUENCE, so the file
        // fetched after a reschedule updates the earlier one.
        $entry   = CalendarEntry::mainFor(Meeting::class, (int) $meeting->id);
        $content = IcsService::forMeeting($meeting, $entry);

        if ($content === '') {
            wp_die('Unable to generate calendar file.');
        }

        // Named for the business and the date, matching the visit
        // download. The subject is the client's own headline inside
        // the entry; a filename is a poor place for free text.
        $date = $meeting->proposedDateTime()?->format('Y-m-d') ?? '';

        self::streamDownload(
            $content,
            IcsService::filename(
                trim(Settings::companyName() . ' meeting ' . $date)
            ),
            'text/calendar'
        );
    }

    // -- Helpers

    /**
     * Log meeting activity via the shared helper.
     * Resolves context model from meeting data.
     */
    private static function logMeetingActivity(
        Meeting         $meeting,
        string          $action,
        AbstractClient  $client
    ): void {
        $loggable = MeetingService::resolveLoggable(
            $meeting->job_id ? (int) $meeting->job_id : null,
            (int) $meeting->client_id
        );

        if ($loggable) {
            MeetingService::logActivity(
                $loggable,
                $meeting,
                $action,
                $client,
                'client'
            );
        }
    }

    /**
     * Admin CRM link to a client's edit page. Pass a meeting id to
     * deep-link into the response modal (the meeting_respond param
     * meeting.js reads to auto-open the review flow).
     */
    private static function adminClientUrl(
        AbstractClient $client,
        ?int           $meetingId = null
    ): string {
        $url = 'admin.php?page=tssg-client-' . $client->type
            . '&id=' . (int) $client->id;

        if ($meetingId !== null) {
            $url .= '&meeting_respond=' . $meetingId;
        }

        return admin_url($url);
    }
}

<?php
// src/Service/MeetingService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Controllers\Public\MeetingViewController;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\RecipientResolver;

/**
 * Meeting orchestration: create-and-send (or counter), confirm a
 * meeting the client already agreed to, cancel, activity logging,
 * and context resolution. The send, confirm and cancel flows live
 * here so the meeting handler and the AI meeting tools run the
 * identical persist, notify, and log path.
 */
final class MeetingService
{
    /**
     * The sentence that refuses a meeting request while the address
     * it goes to is marked bounced, or null where it may go (core's
     * MESSAGING.md, A bounced address). A request is stamped sent as
     * it is kept, so the page's Send and the assistant's two meeting
     * tools ask before sendRequest() keeps anything. A cancellation
     * is not asked: the meeting is cancelled as it would be, and its
     * notice is the one logged as skipped.
     */
    public static function bounceRefusal(AbstractClient $client, ?Meeting $meeting = null): ?string
    {
        return NotificationService::bounceRefusal(
            RecipientResolver::forContact($client, $meeting?->contact_id)
        );
    }

    /**
     * Create a meeting request, or counter an existing one when a
     * meeting is supplied. A counter keeps the public token so the
     * link already in the client's inbox stays live, and supersedes
     * any client counter-proposal. Persists, dispatches the
     * meeting-request notice, and logs against the job or client.
     *
     * Expected $data keys:
     *   client            AbstractClient  resolved recipient
     *   meeting           ?Meeting        existing row to counter
     *   job_id            ?int            optional job link
     *   title             string
     *   description       string
     *   proposed_date     string          Y-m-d (model sanitizes)
     *   proposed_time     ?string         H:i or H:i:s (model sanitizes)
     *   duration_minutes  ?int
     *   location          string
     *   host_user_id      ?int            the meeting's owner; applied
     *                                     only to a new meeting, so a
     *                                     counter never restamps it
     *
     * @return array{meeting: Meeting, url: string}
     */
    public static function sendRequest(array $data): array
    {
        /** @var AbstractClient $client */
        $client  = $data['client'];
        $meeting = self::drafted($data);

        $meeting->status = 'pending';

        if (!$meeting->save()) {
            throw new \RuntimeException('Failed to save meeting.');
        }

        $url = MeetingViewController::publicUrl($meeting->public_token);

        NotificationService::dispatch(
            slug:      'meeting-request',
            recipient: RecipientResolver::forContact($client, $meeting->contact_id),
            objects:   ['client' => $client, 'meeting' => $meeting],
            extraCtx:  [
                'meeting_title' => $meeting->title ?: 'Meeting',
                'meeting_date'  => $meeting->formattedDate(),
                'meeting_time'  => $meeting->formattedTime(),
                'meeting_link'  => $url,
            ]
        );

        $loggable = self::resolveLoggable(
            $meeting->job_id ? (int) $meeting->job_id : null,
            (int) $client->id
        );
        if ($loggable) {
            self::logActivity($loggable, $meeting, JobActivityLog::ACTION_MEETING_SENT, $client, 'admin');
        }

        return ['meeting' => $meeting, 'url' => $url];
    }

    /**
     * Keep a meeting the client has already agreed to, in place of
     * asking: saved as accepted in the one step, so it is on the
     * calendar at once, and the client is sent the meeting-confirmed
     * notice with its calendar link, not a request (core's MAIL.md,
     * Part 26). On an existing meeting it settles the new time the
     * same way and keeps the public token. Logged as a confirmation
     * against the job or client.
     *
     * Takes the keys sendRequest() takes. It is not refused for a
     * bounced address, as Accept is not: the meeting stands, since
     * it was agreed by other means, and the notice held back is said
     * by whoever called (the AJAX envelope, a confirmed action).
     *
     * @return array{meeting: Meeting, url: string, ics_url: string, channels: string} channels names what
     *         the confirmation went by ("email and text"), '' where nothing went out
     */
    public static function sendConfirmation(array $data): array
    {
        /** @var AbstractClient $client */
        $client  = $data['client'];
        $meeting = self::drafted($data);

        $meeting->status       = 'accepted';
        $meeting->responded_at = $meeting->sent_at;

        if (!$meeting->save()) {
            throw new \RuntimeException('Failed to save meeting.');
        }

        $url    = MeetingViewController::publicUrl($meeting->public_token);
        $icsUrl = MeetingViewController::icsUrl($meeting);

        $results = NotificationService::dispatch(
            slug:      'meeting-confirmed',
            recipient: RecipientResolver::forContact($client, $meeting->contact_id),
            objects:   ['client' => $client, 'meeting' => $meeting],
            extraCtx:  [
                'meeting_title'    => $meeting->title ?: 'Meeting',
                'meeting_date'     => $meeting->formattedDate(),
                'meeting_time'     => $meeting->formattedTime(),
                'meeting_link'     => $url,
                'meeting_ics_link' => $icsUrl,
            ]
        );

        $loggable = self::resolveLoggable(
            $meeting->job_id ? (int) $meeting->job_id : null,
            (int) $client->id
        );
        if ($loggable) {
            self::logActivity($loggable, $meeting, JobActivityLog::ACTION_MEETING_CONFIRMED, $client, 'admin');
        }

        return [
            'meeting'  => $meeting,
            'url'      => $url,
            'ics_url'  => $icsUrl,
            'channels' => NotificationService::describeChannels($results),
        ];
    }

    /**
     * The sentence that says a meeting was confirmed and what its
     * confirmation went by. Naming the channels turns a notifier
     * switched off, or an address held back, into something the
     * person sees in place of a silent success. The page says it of
     * the client in front of the person; the assistant, whose answer
     * is read away from any page, names who.
     */
    public static function confirmedMessage(string $channels, string $who = ''): string
    {
        $kept = $who !== '' ? 'Meeting with ' . $who . ' confirmed' : 'Meeting confirmed';
        $them = $who !== '' ? 'They were' : 'The client was';

        return $channels === ''
            ? $kept . ', but no confirmation went out.'
            : $kept . '. ' . $them . ' sent the confirmation by ' . $channels . '.';
    }

    /**
     * The meeting a send is about, with the form's fields on it and
     * not yet saved: a new one for the client, or the existing one
     * handed in. An existing meeting keeps its public token, so the
     * link already in the client's inbox stays live, and loses the
     * client's own proposal, which the new time supersedes. The
     * caller sets the status.
     */
    private static function drafted(array $data): Meeting
    {
        /** @var AbstractClient $client */
        $client  = $data['client'];
        $meeting = $data['meeting'] ?? null;

        if (!$meeting) {
            $meeting               = new Meeting();
            $meeting->client_id    = (int) $client->id;
            $meeting->job_id       = $data['job_id'] ?? null;
            $meeting->host_user_id = !empty($data['host_user_id']) ? (int) $data['host_user_id'] : null;
            $meeting->generateToken();
        }

        $meeting->title            = (string) ($data['title'] ?? '');
        $meeting->description      = (string) ($data['description'] ?? '');
        $meeting->proposed_date    = $data['proposed_date'] ?? null;
        $meeting->proposed_time    = $data['proposed_time'] ?? null;
        $meeting->duration_minutes = $data['duration_minutes'] ?? null;
        $meeting->location         = (string) ($data['location'] ?? '');

        // The new time supersedes the client's proposal.
        $meeting->client_proposed_date = null;
        $meeting->client_proposed_time = null;

        $meeting->sent_at = current_time('mysql');

        return $meeting;
    }

    /**
     * Cancel a live meeting. A confirmed (accepted) meeting sends
     * the client a cancellation notice; a pending or rescheduled
     * request is only a request, so retiring it just expires the
     * client's respond link with no notice. Logs against the job
     * or client. Caller checks canCancel() first.
     *
     * @return array{was_confirmed: bool}
     */
    public static function cancel(Meeting $meeting): array
    {
        $wasConfirmed = $meeting->isAccepted();

        $meeting->status       = 'cancelled';
        $meeting->responded_at = current_time('mysql');

        if (!$meeting->save()) {
            throw new \RuntimeException('Failed to update meeting.');
        }

        $client = AbstractClient::resolveById((int) $meeting->client_id);

        if ($client) {
            if ($wasConfirmed) {
                NotificationService::dispatch(
                    slug:      'meeting-cancelled',
                    recipient: RecipientResolver::forContact($client, $meeting->contact_id),
                    objects:   ['client' => $client, 'meeting' => $meeting],
                    extraCtx:  [
                        'meeting_title' => $meeting->title ?: 'Meeting',
                        'meeting_date'  => $meeting->formattedDate(),
                        'meeting_time'  => $meeting->formattedTime(),
                    ]
                );
            }

            $loggable = self::resolveLoggable(
                $meeting->job_id ? (int) $meeting->job_id : null,
                (int) $meeting->client_id
            );
            if ($loggable) {
                self::logActivity($loggable, $meeting, JobActivityLog::ACTION_MEETING_CANCELLED, $client, 'admin');
            }
        }

        return ['was_confirmed' => $wasConfirmed];
    }

    /**
     * Log a meeting event against the context model.
     *
     * Builds a rich description with meeting details and
     * linkable entities. Context model is whatever page
     * the action originated from (job, client, proposal).
     * Job-context events dual-record against the client so
     * the client's activity always reflects its meetings.
     *
     * Rescheduled entries carry a Respond link that deep-links
     * into the response modal on the client edit page.
     */
    public static function logActivity(
        AbstractModel   $loggable,
        Meeting         $meeting,
        string          $action,
        ?AbstractClient $client = null,
        string          $actorType = 'admin'
    ): void {
        $title      = $meeting->title ?: 'Untitled meeting';
        $clientName = $client->title ?? 'client';
        $date       = $meeting->formattedDate();
        $time       = $meeting->formattedTime();

        $desc = match ($action) {
            JobActivityLog::ACTION_MEETING_SENT =>
                "Meeting request \"$title\" sent to $clientName"
                . ($date ? " ($date" . ($time ? " at $time" : '') . ')' : ''),

            JobActivityLog::ACTION_MEETING_ACCEPTED =>
                "Meeting \"$title\" accepted by $clientName"
                . ($date ? " ($date" . ($time ? " at $time" : '') . ')' : ''),

            JobActivityLog::ACTION_MEETING_REJECTED =>
                "Meeting \"$title\" declined by $clientName"
                . ($meeting->reject_reason
                    ? ': ' . mb_strimwidth(
                        $meeting->reject_reason, 0, 80, '...'
                    )
                    : ''),

            JobActivityLog::ACTION_MEETING_RESCHEDULED =>
                "Meeting \"$title\" rescheduled by $clientName"
                . ($meeting->formattedClientDate()
                    ? ' to ' . $meeting->formattedClientDate()
                        . ($meeting->formattedClientTime()
                            ? ' at ' . $meeting->formattedClientTime()
                            : '')
                    : ''),

            JobActivityLog::ACTION_MEETING_CONFIRMED =>
                "Meeting \"$title\" confirmed"
                . ($date ? " for $date" . ($time ? " at $time" : '') : ''),

            JobActivityLog::ACTION_MEETING_CANCELLED =>
                "Meeting \"$title\" cancelled",

            default => ucfirst(str_replace('_', ' ', $action))
                . ": $title",
        };

        $links = self::buildLinks($loggable, $client);

        if ($action === JobActivityLog::ACTION_MEETING_RESCHEDULED
            && $client
            && $client->id
        ) {
            $desc   .= ' - Respond';
            $links[] = ActivityLog::link(
                'meeting',
                (int) $meeting->id,
                'Respond',
                [
                    'client_id'   => (int) $client->id,
                    'client_type' => $client->type ?? 'residential',
                ]
            );
        }

        $meta = !empty($links) ? ['links' => $links] : null;

        $actorId = $actorType === 'admin'
            ? (get_current_user_id() ?: null)
            : ($client->id ?? null);

        ActivityLog::record(
            $loggable, $action, $desc, $meta,
            $actorType, $actorId
        );

        if ($client
            && $client->id
            && !($loggable instanceof AbstractClient)
        ) {
            ActivityLog::record(
                $client, $action, $desc, $meta,
                $actorType, $actorId
            );
        }
    }

    /**
     * Build linkable entity references for activity meta.
     */
    private static function buildLinks(
        AbstractModel   $loggable,
        ?AbstractClient $client
    ): array {
        $links = [];

        if ($loggable instanceof AbstractJob) {
            $links[] = ActivityLog::link(
                'job',
                $loggable->id,
                $loggable->reference_number
                    ?? $loggable->title
                    ?? (string) $loggable->id,
                ['job_type' => $loggable->type ?? 'project']
            );
        }

        if ($client && $client->id) {
            $links[] = ActivityLog::link(
                'client',
                $client->id,
                $client->title ?? 'Unknown',
                ['client_type' => $client->type ?? 'residential']
            );
        }

        return $links;
    }

    /**
     * Resolve the context model to log against. If the
     * meeting has a job_id, log against the job. Otherwise
     * log against the client.
     */
    public static function resolveLoggable(
        ?int $jobId,
        ?int $clientId
    ): ?AbstractModel {
        if ($jobId) {
            $job = AbstractJob::resolveById($jobId);
            if ($job) {
                return $job;
            }
        }

        if ($clientId) {
            return AbstractClient::resolveById($clientId);
        }

        return null;
    }
}

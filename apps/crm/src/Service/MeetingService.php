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
 * Meeting orchestration: create-and-send (or counter), cancel,
 * activity logging, and context resolution. The send and cancel
 * flows live here so the meeting handler and the AI meeting tools
 * run the identical persist, notify, and log path.
 */
final class MeetingService
{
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

        // A counter supersedes the client's proposal.
        $meeting->client_proposed_date = null;
        $meeting->client_proposed_time = null;

        $meeting->status  = 'pending';
        $meeting->sent_at = current_time('mysql');

        if (!$meeting->save()) {
            throw new \RuntimeException('Failed to save meeting.');
        }

        $url = MeetingViewController::publicUrl($meeting->public_token);

        NotificationService::dispatch(
            slug:      'meeting-request',
            recipient: RecipientResolver::forContact($client, $meeting->contact_id),
            objects:   ['client' => $client],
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
                    objects:   ['client' => $client],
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

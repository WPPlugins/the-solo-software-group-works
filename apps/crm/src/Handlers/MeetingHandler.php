<?php
// src/Handlers/MeetingHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Meeting;
use TSSG\Works\Crm\Service\MeetingService;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\JobActivityLog;
use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Crm\Controllers\Public\MeetingViewController;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Meeting AJAX operations, dispatched via action_type:
 *
 *   send (default)  Create + dispatch a meeting request, or
 *                   counter an existing one when meeting_id is
 *                   present (new time, status back to pending,
 *                   re-dispatch on the same public token). With
 *                   agreed set (The client already agreed) the
 *                   meeting is saved as accepted and the client is
 *                   sent the confirmation in place of a request.
 *   fetch           Field snapshot for the respond modal.
 *   accept          Adopt the client's proposed time, confirm,
 *                   and notify the client.
 *   cancel          Cancel a live meeting and notify the client.
 *   clients         Live clients for the modal's picker, used when
 *                   it opens with no client in context (the
 *                   calendar's New meeting).
 *   active          The picked client's open meeting as a fetch
 *                   snapshot, or null. send does not refuse a
 *                   second request, so the modal offers this one
 *                   instead of letting the older drop from sight.
 *
 * The send, confirm and cancel persist/notify/log path lives in
 * MeetingService so the AI meeting tools share it. No draft
 * persistence -- meetings are either sent or discarded.
 */
final class MeetingHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_meeting_send';
    }
    
    protected static function actions(): array
    {
        return ['tssg_meeting_send' => 'route'];
    }

    public static function route(): array
    {
        $actionType = self::optionalKey('action_type');

        return match ($actionType) {
            '', 'send' => self::send(),
            'fetch'    => self::fetch(),
            'accept'   => self::accept(),
            'cancel'   => self::cancel(),
            'clients'  => self::clients(),
            'active'   => self::active(),
            default    => throw new AjaxException('Invalid action type.'),
        };
    }

    /**
     * Create-and-send, or counter-propose when meeting_id is
     * present. Validation lives here; the persist, notify, and log
     * are delegated to MeetingService::sendRequest, or to
     * sendConfirmation where the form says the client already
     * agreed. The sender is passed as the host, which a new meeting
     * takes and a counter ignores.
     */
    private static function send(): array
    {
        $clientId = self::requireInt('client_id');

        $date = self::sanitizeDate(self::optionalString('proposed_date'));
        if (!$date) {
            throw new AjaxException('Please select a date.');
        }

        $rawTime = self::optionalString('proposed_time');
        if (Meeting::dateTimeIsPast($date, $rawTime)) {
            throw new AjaxException('The meeting time cannot be in the past.');
        }

        $client = AbstractClient::resolveById($clientId);
        if (!$client) {
            throw new AjaxException('Client not found.', 404);
        }

        $meetingId = self::optionalInt('meeting_id') ?: null;
        $meeting   = null;

        if ($meetingId) {
            $meeting = Meeting::find($meetingId);
            if (!$meeting || $meeting->isDeleted()) {
                throw new AjaxException('Meeting not found.', 404);
            }

            // The meeting is the client's own: a meeting id posted beside
            // another client's id sent that client a link to this one's
            // meeting, its title, place and answer buttons
            // (security pass 5, R8a by hand).
            if ((int) $meeting->client_id !== (int) $client->id) {
                throw new AjaxException('That meeting is another client\'s.', 400);
            }
        }

        $agreed = self::optionalBool('agreed');

        // A request is stamped sent as it is kept, so one to an
        // address marked bounced is refused before anything is. A
        // meeting the client already agreed to stands either way, as
        // an accepted counter does: its notice is the one held back.
        $held = $agreed ? null : MeetingService::bounceRefusal($client, $meeting);
        if ($held !== null) {
            throw new AjaxException($held);
        }

        $data = [
            'client'           => $client,
            'meeting'          => $meeting,
            'job_id'           => self::optionalInt('job_id') ?: null,
            'title'            => self::optionalString('title'),
            'description'      => self::optionalTextarea('description'),
            'proposed_date'    => $date,
            'proposed_time'    => self::sanitizeTime($rawTime),
            'duration_minutes' => self::optionalInt('duration_minutes') ?: null,
            'location'         => self::optionalString('location'),
            'host_user_id'     => get_current_user_id() ?: null,
        ];

        if ($agreed) {
            $result  = MeetingService::sendConfirmation($data);
            $meeting = $result['meeting'];

            return [
                'meeting_id' => $meeting->id,
                'status'     => 'accepted',
                'sent_at'    => $meeting->sent_at,
                'public_url' => $result['url'],
                'ics_url'    => $result['ics_url'],
                'message'    => MeetingService::confirmedMessage($result['channels']),
            ];
        }

        $result  = MeetingService::sendRequest($data);
        $meeting = $result['meeting'];

        return [
            'meeting_id' => $meeting->id,
            'status'     => 'pending',
            'sent_at'    => $meeting->sent_at,
            'public_url' => $result['url'],
            'message'    => 'Meeting request sent.',
        ];
    }

    /**
     * Field snapshot for the respond modal.
     */
    private static function fetch(): array
    {
        return self::snapshot(self::loadMeeting());
    }

    /**
     * Live clients for the picker, both types, labelled and sorted
     * as the edit pages' client pickers are
     * (AbstractClient::pickerOptions(), one narrow read). Reads no
     * input.
     */
    private static function clients(): array
    {
        $options = [];

        foreach (AbstractClient::pickerOptions() as $id => $label) {
            $options[] = ['id' => $id, 'label' => $label];
        }

        return ['clients' => $options];
    }

    /**
     * The picked client's open meeting (pending, rescheduled or
     * accepted), the same one the client's sidebar button acts on.
     */
    private static function active(): array
    {
        $client = AbstractClient::resolveById(self::requireInt('client_id'));
        if (!$client) {
            throw new AjaxException('Client not found.', 404);
        }

        $meeting = (new MeetingRepository())->findActiveByClient((int) $client->id);

        return ['meeting' => $meeting ? self::snapshot($meeting) : null];
    }

    /**
     * A meeting's fields for the modal. Dates come back in
     * input-native formats (Y-m-d, H:i) alongside the formatted
     * display strings: 'when' is the meeting's own time, and
     * 'client_proposed' the client's counter.
     */
    private static function snapshot(Meeting $meeting): array
    {
        $clientProposed = '';
        if ($meeting->formattedClientDate()) {
            $clientProposed = $meeting->formattedClientDate()
                . ($meeting->formattedClientTime()
                    ? ' at ' . $meeting->formattedClientTime()
                    : '');
        }

        $when = $meeting->formattedDate();
        if ($when !== '' && $meeting->formattedTime() !== '') {
            $when .= ' at ' . $meeting->formattedTime();
        }

        return [
            'meeting_id'           => $meeting->id,
            'status'               => $meeting->status,
            'client_id'            => (int) $meeting->client_id,
            'job_id'               => $meeting->job_id ? (int) $meeting->job_id : null,
            'title'                => $meeting->title ?? '',
            'description'          => $meeting->description ?? '',
            'location'             => $meeting->location ?? '',
            'duration_minutes'     => $meeting->duration_minutes ? (int) $meeting->duration_minutes : null,
            'proposed_date'        => $meeting->proposed_date ?? '',
            'proposed_time'        => $meeting->proposed_time ? substr($meeting->proposed_time, 0, 5) : '',
            'client_proposed_date' => $meeting->client_proposed_date ?? '',
            'client_proposed_time' => $meeting->client_proposed_time ? substr($meeting->client_proposed_time, 0, 5) : '',
            'client_proposed'      => $clientProposed,
            'when'                 => $when,
        ];
    }

    /**
     * Accept the client's counter-proposal: adopt their time,
     * confirm the meeting, and notify them with a calendar link.
     */
    private static function accept(): array
    {
        $meeting = self::loadMeeting();

        if (!$meeting->canAdminAccept()) {
            throw new AjaxException('This meeting has no open proposal to accept.');
        }

        $meeting->proposed_date        = $meeting->client_proposed_date;
        $meeting->proposed_time        = $meeting->client_proposed_time;
        $meeting->client_proposed_date = null;
        $meeting->client_proposed_time = null;
        $meeting->status               = 'accepted';
        $meeting->responded_at         = current_time('mysql');

        if (!$meeting->save()) {
            throw new AjaxException('Failed to update meeting.');
        }

        $client     = AbstractClient::resolveById((int) $meeting->client_id);
        $meetingUrl = MeetingViewController::publicUrl($meeting->public_token);
        $icsUrl     = $meetingUrl . '?ics=1';

        if ($client) {
            NotificationService::dispatch(
                slug:      'meeting-confirmed',
                recipient: $client,
                objects:   ['client' => $client, 'meeting' => $meeting],
                extraCtx:  [
                    'meeting_title'    => $meeting->title ?: 'Meeting',
                    'meeting_date'     => $meeting->formattedDate(),
                    'meeting_time'     => $meeting->formattedTime(),
                    'meeting_link'     => $meetingUrl,
                    'meeting_ics_link' => $icsUrl,
                ]
            );

            $loggable = MeetingService::resolveLoggable(
                $meeting->job_id ? (int) $meeting->job_id : null,
                (int) $meeting->client_id
            );
            if ($loggable) {
                MeetingService::logActivity($loggable, $meeting, JobActivityLog::ACTION_MEETING_CONFIRMED, $client, 'admin');
            }
        }

        return [
            'meeting_id' => $meeting->id,
            'status'     => 'accepted',
            'message'    => 'Meeting confirmed.',
            'ics_url'    => $icsUrl,
        ];
    }

    /**
     * Cancel a live meeting and notify the client. Delegates the
     * state change, notice, and log to MeetingService::cancel.
     */
    private static function cancel(): array
    {
        $meeting = self::loadMeeting();

        if (!$meeting->canCancel()) {
            throw new AjaxException('This meeting cannot be cancelled.');
        }

        MeetingService::cancel($meeting);

        return [
            'meeting_id' => $meeting->id,
            'status'     => 'cancelled',
            'message'    => 'Meeting cancelled.',
        ];
    }

    private static function loadMeeting(): Meeting
    {
        $meetingId = self::requireInt('meeting_id');

        // A trashed meeting is gone to the person who put it there;
        // accepting or cancelling one sent its client a notice.
        $meeting = Meeting::find($meetingId);
        if (!$meeting || $meeting->isDeleted()) {
            throw new AjaxException('Meeting not found.', 404);
        }

        return $meeting;
    }

    private static function sanitizeDate(string $value): ?string
    {
        $v = trim($value);
        return ($v !== '' && strtotime($v) !== false) ? gmdate('Y-m-d', strtotime($v)) : null;
    }

    private static function sanitizeTime(string $value): ?string
    {
        return Meeting::clockTime($value);
    }
}

<?php
// src/Controllers/Admin/Traits/ResolvesMeetingState.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Repository\MeetingRepository;

/**
 * Meeting action-button state for sidebar controllers.
 *
 * A meeting belongs to a client, so the same active meeting drives
 * the action button from any page that knows the client: the client
 * edit page, or a job, proposal, or invoice for that client. Only the
 * sidebars that deal with a client mix this in -- surveys, campaigns,
 * presets, and the like never touch meetings, so this stays out of
 * the base sidebar controller.
 *
 * Reads $this->model, which the consuming sidebar inherits from
 * AbstractSidebarController.
 */
trait ResolvesMeetingState
{
    /**
     * State descriptor for the single meeting action button, keyed to
     * the model's client. One meeting is active at a time, so the
     * button is never ambiguous regardless of which page shows it. The
     * blade reads these keys directly with no logic of its own.
     *
     * @return array{
     *   state: string, label: string, variant: string,
     *   action: string, meetingId: ?int, date: string, time: string
     * }
     */
    protected function buildMeetingState(): array
    {
        $none = [
            'state'     => 'none',
            'label'     => 'Schedule Meeting',
            'variant'   => 'navy',
            'action'    => 'schedule',
            'meetingId' => null,
            'date'      => '',
            'time'      => '',
        ];

        $clientId = $this->resolveMeetingClientId();

        if (!$clientId) {
            return $none;
        }

        $meeting = (new MeetingRepository())->findActiveByClient($clientId);

        if (!$meeting) {
            return $none;
        }

        $date = $meeting->formattedDate();
        $time = $meeting->formattedTime();

        return match ($meeting->status) {
            'pending' => [
                'state'     => 'pending',
                'label'     => 'Cancel Meeting Request',
                'variant'   => 'danger',
                'action'    => 'cancel',
                'meetingId' => (int) $meeting->id,
                'date'      => $date,
                'time'      => $time,
            ],
            'rescheduled' => [
                'state'     => 'rescheduled',
                'label'     => 'Review Client-rescheduled Meeting',
                'variant'   => 'navy',
                'action'    => 'review',
                'meetingId' => (int) $meeting->id,
                'date'      => $date,
                'time'      => $time,
            ],
            'accepted' => [
                'state'     => 'accepted',
                'label'     => 'Cancel Meeting',
                'variant'   => 'danger',
                'action'    => 'cancel',
                'meetingId' => (int) $meeting->id,
                'date'      => $date,
                'time'      => $time,
            ],
            default => $none,
        };
    }

    /**
     * The client this sidebar's model belongs to. The client edit
     * page's model is itself the client; job, proposal, and invoice
     * models carry a client_id.
     */
    private function resolveMeetingClientId(): ?int
    {
        if ($this->model instanceof AbstractClient) {
            return $this->model->id ? (int) $this->model->id : null;
        }

        return !empty($this->model->client_id)
            ? (int) $this->model->client_id
            : null;
    }
}

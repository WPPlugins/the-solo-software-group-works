<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/schedule-meeting-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Single meeting action button, state-driven.

    A meeting belongs to a client, so the same active meeting drives
    this button from any page that knows the client: the client edit
    page, or a job, proposal, or invoice for that client. Every one of
    those sidebar controllers supplies $meetingState (resolved in
    AbstractSidebarController::buildMeetingState), so the button reads
    the real state everywhere rather than blindly re-scheduling.

      none         Schedule Meeting       (navy)   -> open schedule modal
      pending      Cancel Request         (red)    -> open cancel confirm
      rescheduled  Review Client's Time    (navy)   -> open respond modal
      accepted     Cancel Meeting         (red)    -> open cancel confirm

    Variables:
      $clientId       int     required
      $meetingState   array   from the sidebar controller
      $prefillTitle   string  optional schedule pre-fill
      $jobId          int     optional job context

    The modals are included once here.
--}}

<button type="button"
        class="tssg-send-btn tssg-meeting-action-btn tssg-meeting-action-btn--{{ $meetingState['variant'] }}"
        data-meeting-action="{{ $meetingState['action'] }}"
        data-meeting-state="{{ $meetingState['state'] }}"
        data-client-id="{{ $clientId }}"
        @if($meetingState['meetingId']) data-meeting-id="{{ $meetingState['meetingId'] }}" @endif
        @if($meetingState['date']) data-meeting-date="{{ $meetingState['date'] }}" @endif
        @if($meetingState['time']) data-meeting-time="{{ $meetingState['time'] }}" @endif
        @if($jobId ?? null) data-job-id="{{ $jobId }}" @endif
        @if($prefillTitle ?? null) data-prefill-title="{{ $prefillTitle }}" @endif>
    <span class="dashicons dashicons-calendar-alt"></span>
    <span class="tssg-meeting-action-label">{{ $meetingState['label'] }}</span>
</button>

@include('admin.partials.meeting-modal')
@include('admin.partials.meeting-cancel-modal')

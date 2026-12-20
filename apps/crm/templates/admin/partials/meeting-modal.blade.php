<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/meeting-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Shared meeting modal. Two modes, switched by meeting.js.

    SCHEDULE (new request, or counter after Reschedule):
      Editable Subject/Date/Time/Duration/Location/Details, then the
      one switch, The client already agreed.
      Footer: one wide Send Request (or Send New Time on a counter).
      With the switch on it reads Confirm Meeting: the meeting is
      saved as accepted and the client is sent the confirmation with
      its calendar link, in place of a request (core's MAIL.md,
      Part 26).

    RESPOND (client proposed an alternative, status = rescheduled):
      Opens on a read-only card of the client's proposed time, mirroring
      the public meeting view. Two wide buttons: Accept (green, adopts
      their time) and Reschedule (reveals the editable form focused on
      the date, footer becomes Send New Time). Dismissal is the top-right
      X only -- there is no footer Cancel here, to avoid confusion with
      cancelling the meeting itself.

    The editable form is wrapped so respond mode can hide it until the
    admin chooses Reschedule. display:none here is JS-toggled initial
    state, never the [hidden] attribute (that breaks jQuery show/hide).

    CLIENT PICKER (schedule mode, no client in context):
      The calendar's New meeting opens the modal with a date and no
      client, so the picker shows and fills from the clients route.
      Opened from a client's own pages it stays hidden.

    OPEN-MEETING OFFER:
      When the picked client already has an open meeting, the offer
      names it and Send is disabled; Review it opens that meeting
      (respond on a client's counter, otherwise the cancel confirm)
      rather than sending a second request beside it.

    Uses the shared tssg-modal-* classes from header.css; form layout is
    scoped under .tssg-meeting-modal in meeting.css.
--}}

<div id="tssg-meeting-modal"
     class="tssg-modal-overlay tssg-meeting-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-meeting-modal-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-meeting-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-meeting-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-meeting-modal-title">
                Schedule Meeting
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-meeting-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body tssg-meeting-body">

            {{-- Hidden context --}}
            <input type="hidden" id="tssg-meeting-client-id" value="">
            <input type="hidden" id="tssg-meeting-job-id" value="">
            <input type="hidden" id="tssg-meeting-id" value="">

            {{-- What the assistant read, where its Book the meeting
                 opened the box (core's MAIL.md, decisions 164 and 170):
                 the line to check the time against before sending. --}}
            <p class="tssg-meeting-note" id="tssg-meeting-note" role="note" style="display:none;"></p>

            {{-- Client's proposed time: read-only card + actions.
                 Respond mode only. Starts hidden via JS initial state. --}}
            <div class="tssg-meeting-review" id="tssg-meeting-review" style="display:none;">
                <div class="tssg-meeting-review-card">
                    <span class="tssg-meeting-review-label">The client proposed</span>
                    <span class="tssg-meeting-review-value" id="tssg-meeting-review-value"></span>
                </div>

                <div class="tssg-meeting-review-actions">
                    <button type="button"
                            class="tssg-modal-btn tssg-meeting-review-accept"
                            id="tssg-meeting-accept">
                        Accept This Time
                    </button>
                    <button type="button"
                            class="tssg-modal-btn tssg-meeting-review-reschedule"
                            id="tssg-meeting-reschedule">
                        Reschedule
                    </button>
                </div>
            </div>

            {{-- Editable form. Hidden in respond mode until Reschedule. --}}
            <div class="tssg-meeting-form" id="tssg-meeting-form">

                {{-- Client picker: no client in context only. --}}
                <div class="tssg-meeting-field tssg-meeting-client-picker"
                     id="tssg-meeting-client-picker"
                     style="display:none;">
                    <label for="tssg-meeting-client-select">Client</label>
                    <select id="tssg-meeting-client-select"
                            class="widefat"
                            data-empty-text="No clients yet.">
                        <option value="">Choose a client</option>
                    </select>
                </div>

                {{-- The picked client's open meeting, offered in place
                     of a second request. --}}
                <div class="tssg-meeting-active"
                     id="tssg-meeting-active"
                     role="status"
                     style="display:none;">
                    <p class="tssg-meeting-active-text" id="tssg-meeting-active-text"></p>
                    <button type="button"
                            class="tssg-modal-btn tssg-modal-btn-ghost tssg-meeting-active-open"
                            id="tssg-meeting-active-open">
                        Review it
                    </button>
                </div>

                <div class="tssg-meeting-field">
                    <label for="tssg-meeting-title">Subject</label>
                    <input type="text"
                           id="tssg-meeting-title"
                           class="widefat"
                           placeholder="Meeting subject"
                           maxlength="255">
                </div>

                <div class="tssg-meeting-row">
                    <div class="tssg-meeting-field tssg-meeting-half">
                        <label for="tssg-meeting-date">Date</label>
                        <input type="date"
                               id="tssg-meeting-date"
                               class="widefat">
                    </div>

                    <div class="tssg-meeting-field tssg-meeting-half">
                        <label for="tssg-meeting-time">Time</label>
                        <input type="time"
                               id="tssg-meeting-time"
                               class="widefat">
                    </div>
                </div>

                <div class="tssg-meeting-field">
                    <label for="tssg-meeting-duration">Duration</label>
                    <select id="tssg-meeting-duration" class="widefat">
                        <option value="">Select duration</option>
                        <option value="15">15 minutes</option>
                        <option value="30">30 minutes</option>
                        <option value="60">1 hour</option>
                        <option value="90">1.5 hours</option>
                        <option value="120">2 hours</option>
                    </select>
                </div>

                <div class="tssg-meeting-field">
                    <label for="tssg-meeting-location">Location</label>
                    <input type="text"
                           id="tssg-meeting-location"
                           class="widefat"
                           placeholder="Address or virtual link"
                           maxlength="500">
                </div>

                <div class="tssg-meeting-field">
                    <label for="tssg-meeting-description">Details</label>
                    <textarea id="tssg-meeting-description"
                              class="widefat"
                              rows="3"
                              placeholder="Additional details for the client"></textarea>
                </div>

                {{-- The client already agreed. Kept out of
                     .tssg-meeting-field, whose input rule would draw
                     the switch as a text box. Its hidden 0 is unused:
                     meeting.js posts the checkbox itself. --}}
                <div class="tssg-meeting-agreed">
                    <x-tssg.toggle-switch
                        name="agreed"
                        label="The client already agreed"
                        hint="The meeting is confirmed at once. The client gets the confirmation with its calendar link, not a request."
                        input-attr="meeting-option"
                        input-id="tssg-meeting-agreed" />
                </div>

            </div>

            {{-- Feedback --}}
            <div class="tssg-meeting-feedback" id="tssg-meeting-feedback" style="display:none;">
                <span class="tssg-meeting-feedback-msg"></span>
            </div>

        </div>

        {{-- Footer: one action, centered. The header X dismisses the
             modal, so no Cancel button here. Hidden in the respond
             review sub-mode (Accept/Reschedule live in the card). --}}
        <x-tssg.modal-footer id="tssg-meeting-footer">
            <x-tssg.modal-button tone="primary" id="tssg-meeting-send">Send Request</x-tssg.modal-button>
        </x-tssg.modal-footer>

    </div>
</div>

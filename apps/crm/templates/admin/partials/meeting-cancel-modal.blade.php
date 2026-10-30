<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/meeting-cancel-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Cancel-intent confirm modal for an active meeting.

    Opened by the sidebar action button when its state is pending
    (Cancel Request) or accepted (Cancel Meeting). The heading, message,
    and subtle line adjust in JS:

      accepted   a cordial email goes to the client on cancel
      request    the respond link is retired, no email is sent

    Then offers three paths:

      Close            dismiss, no change
      Reschedule       open the schedule modal to counter with a
                       new time (status returns to pending)
      Cancel Meeting   cancel the meeting or request (red)

    There is deliberately no "Cancel" button: it would be ambiguous
    next to "Cancel Meeting". Dismissal is "Close" plus the X.

    Controlled by meeting.js. The heading/message lines adjust to the
    pending vs accepted wording in JS.

    Uses the shared tssg-modal-* classes from header.css.
--}}

<div id="tssg-meeting-cancel-modal"
     class="tssg-modal-overlay"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-meeting-cancel-title"
     aria-describedby="tssg-meeting-cancel-message"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-meeting-cancel-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-meeting-cancel-title">Cancel Meeting</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-meeting-cancel-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body">
            <p class="tssg-modal-message" id="tssg-meeting-cancel-message"></p>
            <p class="tssg-modal-subtle" id="tssg-meeting-cancel-subtle"></p>

            {{-- Feedback --}}
            <div class="tssg-meeting-feedback" id="tssg-meeting-cancel-feedback" style="display:none;">
                <span class="tssg-meeting-feedback-msg"></span>
            </div>
        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-primary"
                    id="tssg-meeting-cancel-reschedule">
                Reschedule
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-danger"
                    id="tssg-meeting-cancel-confirm">
                Cancel Meeting
            </button>
        </div>

    </div>
</div>

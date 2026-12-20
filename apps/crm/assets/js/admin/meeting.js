// assets/js/admin/meeting.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Meeting modal controller.
 *
 * One sidebar action button drives the whole flow, its behavior set
 * by data-meeting-action (resolved server-side from the client's
 * single active meeting):
 *
 *   schedule -> open the modal in schedule mode for a new request
 *   cancel   -> open the cancel confirm modal (pending or accepted)
 *   review   -> open the modal in respond mode on the client's
 *               proposed time
 *
 * Schedule mode creates and dispatches in one request. Respond mode
 * shows a read-only card of the client's time with Accept and
 * Reschedule; Reschedule reveals the editable form and turns Send
 * into a counter (status back to pending, client re-notified). The
 * cancel confirm modal offers Close, Reschedule, or Cancel Meeting.
 *
 * A ?meeting_respond=N deep link (from the rescheduled admin email)
 * opens respond mode directly.
 *
 * The form ends in one switch, The client already agreed. With it
 * on, Send reads Confirm Meeting and the same request carries
 * agreed: the meeting is saved as accepted, the client is sent the
 * confirmation with its calendar link in place of a request, and
 * the calendar file is handed over as it is after Accept.
 *
 * TSSGMeeting.open({clientId, jobId, title, location, date, time,
 * duration, details, agreed, note, onSent}) opens schedule mode from
 * script. Every key is optional. date (Y-m-d) and time (H:i) prefill
 * the Date and Time fields, duration is the length in minutes (one
 * that is not on the list is added for that open), details fills
 * Details, agreed opens with the switch on, and note is a line over
 * the form to check the time against (the assistant's reading, from
 * Mail's Book the meeting). With no clientId (the calendar's New
 * meeting) a client picker leads the form, filled once per page from
 * the clients route. A picked client who already has an open meeting
 * is offered that meeting instead of a second request, since send
 * does not refuse one and the client's pages show only the newest:
 * Send is disabled, and Review it opens respond mode in place on a
 * client's counter, or closes the modal for the cancel confirm on a
 * pending or accepted one. onSent(data) replaces the reload after a
 * change: the modal closes and the caller refreshes in place.
 *
 * TSSGMeeting.openRespond(m, when, note) opens respond mode on a
 * fetched meeting; with when ({date, time}) it goes straight to Send
 * a New Time with that time, the way a time a client wrote in an
 * email is answered (MAIL.md, Part 26), with note over it as open()
 * draws it.
 *
 * From Mail: the CRM's Schedule a meeting answers with the event
 * tssg:meeting:open, which core's Mail page triggers on document with
 * {client_id, job_id, title, start, date, time, meeting_id, note},
 * note where the assistant read the time (core's MAIL.md, decision
 * 164). It opens
 * schedule mode for the client, or, where the conversation is about
 * one of their meetings (meeting_id), that meeting's Respond with the
 * time. The press on the client card beside a conversation
 * ([data-meeting-respond]) opens the same on the meeting as it
 * stands: Respond, the client's own new time to accept, where they
 * proposed one, and Change time, Send a New Time on the meeting's own
 * time, where it waits on the client or is confirmed (core's MAIL.md,
 * decision 169).
 *
 * Both modals join the overlay stack (history: true), so Back and
 * Escape close them. A reload, or the next modal, waits for close()
 * to pop the entry, so none is left behind and none is taken by the
 * step back of the one before. The meeting box closes as the Mail
 * page's sheets do: its X, a press outside it at a desk and a swipe
 * down on a phone (core's MAIL.md, decision 157).
 *
 * Requires: jQuery, TSSGAjax, TSSGModal, TSSGFormModal
 * Optional: TSSGSearchable (the client picker), TSSGToast
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-meeting-modal');
    if (!$modal.length) return;

    // Schedule/respond modal fields
    var $clientId    = $('#tssg-meeting-client-id');
    var $jobId       = $('#tssg-meeting-job-id');
    var $meetingId   = $('#tssg-meeting-id');
    var $title       = $('#tssg-meeting-title');
    var $date        = $('#tssg-meeting-date');

    // Block past dates in the picker (server still validates). Local
    // date in YYYY-MM-DD so the native min matches the user's day.
    (function setMinDate() {
        var d = new Date();
        var iso = d.getFullYear() + '-'
            + String(d.getMonth() + 1).padStart(2, '0') + '-'
            + String(d.getDate()).padStart(2, '0');
        $date.attr('min', iso);
    })();
    var $time        = $('#tssg-meeting-time');
    var $duration    = $('#tssg-meeting-duration');
    var $location    = $('#tssg-meeting-location');
    var $description = $('#tssg-meeting-description');
    var $agreed      = $('#tssg-meeting-agreed');
    var $note        = $('#tssg-meeting-note');

    // True while the form is a counter on an existing meeting, which
    // names its button Send New Time.
    var countering = false;

    // How long what was done stays up before the page reloads: a
    // beat for two words, longer for the sentence that says what a
    // confirmation went by.
    var SETTLED_BEAT_MS   = 1200;
    var CONFIRMED_BEAT_MS = 2600;

    var $modalTitle   = $('#tssg-meeting-modal-title');
    var $review       = $('#tssg-meeting-review');
    var $reviewValue  = $('#tssg-meeting-review-value');
    var $form         = $('#tssg-meeting-form');
    var $footer       = $('#tssg-meeting-footer');

    // Meeting currently loaded into the respond modal, used to prefill
    // the counter form when the admin chooses to reschedule.
    var respondMeeting = null;
    var $sendBtn      = $('#tssg-meeting-send');
    var $acceptBtn    = $('#tssg-meeting-accept');
    var $rescheduleBtn = $('#tssg-meeting-reschedule');

    var $feedback    = $('#tssg-meeting-feedback');
    var $feedbackMsg = $feedback.find('.tssg-meeting-feedback-msg');

    // Cancel confirm modal
    var $cancelModal    = $('#tssg-meeting-cancel-modal');
    var $cancelTitle    = $('#tssg-meeting-cancel-title');
    var $cancelMessage  = $('#tssg-meeting-cancel-message');
    var $cancelSubtle   = $('#tssg-meeting-cancel-subtle');
    var $cancelReschedule = $('#tssg-meeting-cancel-reschedule');
    var $cancelConfirm  = $('#tssg-meeting-cancel-confirm');
    var $cancelFeedback = $('#tssg-meeting-cancel-feedback');
    var $cancelFeedbackMsg = $cancelFeedback.find('.tssg-meeting-feedback-msg');

    // Client picker (no client in context) and the open-meeting offer
    var $picker       = $('#tssg-meeting-client-picker');
    var $clientSelect = $('#tssg-meeting-client-select');
    var $active       = $('#tssg-meeting-active');
    var $activeText   = $('#tssg-meeting-active-text');
    var $activeOpen   = $('#tssg-meeting-active-open');

    var clientsLoad   = null;   // the clients request, made once per page
    var activeMeeting = null;   // the picked client's open meeting
    var activeSeq     = 0;      // drops an answer for an earlier pick

    // Called with the reply in place of a reload: set by open(), kept
    // through an in-place respond, carried into the cancel confirm.
    var onSent     = null;
    var cancelDone = null;

    var modal = TSSGFormModal.bind({
        modal:       $modal,
        backdrop:    $('#tssg-meeting-backdrop'),
        closeBtn:    $('#tssg-meeting-close'),
        swipe:       $modal.find('.tssg-meeting-card'),
        submitBtn:   $sendBtn,
        feedback:    $feedback,
        resetForm:   resetForm,
        onSubmit:    submit,
        history:     true,
        id:          'meeting-modal',
    });

    // Escape in the open client list closes the list and goes no
    // further, since the modal's own Escape listens on the document.
    // The list is closed by the time the key bubbles here, so whether
    // it was open is noted on the way down.
    var listEscape = null;

    $modal[0].addEventListener('keydown', function (e) {
        var open = $(e.target).closest('.searchable-wrap').attr('aria-expanded') === 'true';
        listEscape = e.key === 'Escape' && open ? e : null;
    }, true);

    $modal.on('keydown', function (e) {
        if (listEscape && e.originalEvent === listEscape) e.stopPropagation();
    });

    // Its texts are set before each open; the reset clears what the
    // last one left behind.
    var cancelModal = TSSGFormModal.bind({
        modal:     $cancelModal,
        backdrop:  $('#tssg-meeting-cancel-backdrop'),
        closeBtn:  $('#tssg-meeting-cancel-close'),
        resetForm: function () {
            hideFeedback($cancelFeedback, $cancelFeedbackMsg);
            setCancelBusy(false);
        },
        history:   true,
        id:        'meeting-cancel-modal',
    });

    // -- Public API

    window.TSSGMeeting = {
        open: function (opts) {
            opts = opts || {};
            modal.open();
            setScheduleMode();
            sayNote(opts.note);
            $clientId.val(opts.clientId || '');
            $jobId.val(opts.jobId || '');
            $title.val(opts.title || '');
            $location.val(opts.location || '');
            $date.val(opts.date || '');
            $time.val(opts.time || '');
            setLength(opts.duration);
            $description.val(opts.details || '');
            $agreed.prop('checked', !!opts.agreed);
            drawSend();
            onSent = typeof opts.onSent === 'function' ? opts.onSent : null;

            if (opts.clientId) {
                $picker.hide();
            } else {
                showPicker();
            }
        },

        /**
         * Open respond mode on a fetched meeting: read-only card of the
         * client's time with Accept / Reschedule. Fields are seeded so
         * Reschedule starts from the client's suggestion.
         */
        openRespond: function (m, when, note) {
            openRespondWith(m, null);
            sayNote(note);

            if (when && when.date) {
                respondMeeting = $.extend({}, m, {
                    client_proposed_date: when.date,
                    client_proposed_time: when.time || '',
                });
                enterRescheduleSubmode();
            }
        },

        close: modal.close,
    };

    function openRespondWith(m, done) {
        modal.open();
        onSent = done;
        sayNote('');
        showRespond(m || {});
    }

    // The line over the form, the assistant's reading of the time
    // where Book the meeting opened the box; empty on every other open.
    function sayNote(text) {
        $note.text(text || '').toggle(!!text);
    }

    // Respond mode on a meeting, in a modal that is already open.
    function showRespond(m) {
        respondMeeting = m;
        $clientId.val(m.client_id || '');
        $jobId.val(m.job_id || '');
        $meetingId.val(m.meeting_id || '');

        setRespondMode(m.client_proposed || '');
    }

    function isOpen() {
        return typeof modal.isOpen === 'function' ? modal.isOpen() : !$modal.prop('hidden');
    }

    // Close the modal, then run next once its history entry is popped.
    // A modal already closed (Back mid-request) has nothing to pop.
    function closeThen(next) {
        if (!isOpen()) {
            next();
            return;
        }
        $.when(modal.close()).then(next);
    }

    // -- Sidebar action button dispatcher

    $(document).on('click', '.tssg-meeting-action-btn', function () {
        var $btn   = $(this);
        var action = $btn.data('meeting-action');

        if (action === 'schedule') {
            window.TSSGMeeting.open({
                clientId: $btn.data('client-id') || '',
                jobId:    $btn.data('job-id') || '',
                title:    $btn.data('prefill-title') || '',
                location: $btn.data('prefill-location') || '',
            });
            return;
        }

        if (action === 'review') {
            fetchAndRespond($btn.data('meeting-id'));
            return;
        }

        if (action === 'cancel') {
            openCancelModal({
                meetingId: $btn.data('meeting-id'),
                clientId:  $btn.data('client-id'),
                state:     $btn.data('meeting-state'),
                date:      $btn.data('meeting-date') || '',
                time:      $btn.data('meeting-time') || '',
            });
        }
    });

    // -- From a conversation (Schedule a meeting, the client card)

    $(document).on('tssg:meeting:open', function (e, data) {
        var d = data || {};

        if (Number(d.meeting_id)) {
            respondTo(d.meeting_id, d.date ? { date: d.date, time: d.time || '' } : null, d.note || '');
            return;
        }

        window.TSSGMeeting.open({
            clientId: d.client_id || '',
            jobId:    d.job_id || '',
            title:    d.title || '',
            date:     d.date || '',
            time:     d.time || '',
            duration: d.duration || '',
            note:     d.note || '',
        });
    });

    $(document).on('click', '[data-meeting-respond]', function () {
        respondTo($(this).attr('data-meeting-respond'), null);
    });

    // Respond on a meeting still open: the client's own new time to
    // accept where they proposed one, else a new time to send, the
    // one given or the meeting's own to start from.
    function respondTo(meetingId, when, note) {
        if (!Number(meetingId)) return;

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'fetch',
            meeting_id:  meetingId,
        }, { silentFail: true })
            .done(function (m) {
                if (!m || !m.meeting_id) return;

                if (['pending', 'rescheduled', 'accepted'].indexOf(m.status) === -1) {
                    TSSGModal.alert({
                        title:   'Meeting Resolved',
                        message: 'This meeting has already been resolved.',
                    });
                    return;
                }

                if (!when && m.status !== 'rescheduled') {
                    when = { date: m.proposed_date || '', time: m.proposed_time || '' };
                }

                window.TSSGMeeting.openRespond(m, when, note || '');
            });
    }

    // -- Respond deep link (?meeting_respond=N)

    openFromUrlParam();

    function openFromUrlParam() {
        var params    = new URLSearchParams(window.location.search);
        var meetingId = parseInt(params.get('meeting_respond'), 10);
        if (!meetingId) return;

        params.delete('meeting_respond');
        var query = params.toString();
        window.history.replaceState(
            null, '',
            window.location.pathname + (query ? '?' + query : '')
        );

        fetchAndRespond(meetingId);
    }

    function fetchAndRespond(meetingId) {
        if (!meetingId) return;

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'fetch',
            meeting_id:  meetingId,
        }, { silentFail: true })
            .done(function (m) {
                if (!m || !m.meeting_id) return;

                if (m.status !== 'pending' && m.status !== 'rescheduled') {
                    TSSGModal.alert({
                        title:   'Meeting Resolved',
                        message: 'This meeting has already been resolved.',
                    });
                    return;
                }

                window.TSSGMeeting.openRespond(m);
            });
    }

    // -- Accept the client's proposed time

    $acceptBtn.on('click', function () {
        var meetingId = $meetingId.val();
        if (!meetingId) return;

        setReviewBusy(true);

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'accept',
            meeting_id:  meetingId,
        }, { silentFail: true })
            .done(function (res) {
                $(document).trigger('tssg:activity-refresh');
                handCalendarFile(res);
                settled(res, 'Meeting confirmed!');
            })
            .fail(function (res) {
                showFeedback($feedback, $feedbackMsg,
                    TSSGAjax.message(res, 'Failed to confirm meeting.'), 'error');
                setReviewBusy(false);
            });
    });

    // Hand the admin the calendar file right where they confirmed.
    // The endpoint sends the .ics as an attachment, so this downloads
    // without navigating.
    function handCalendarFile(res) {
        var icsUrl = res && res.ics_url;
        if (!icsUrl) return;

        var a = document.createElement('a');
        a.href = icsUrl;
        a.rel  = 'noopener';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    // -- Reschedule: reveal editable form, switch to counter send

    $rescheduleBtn.on('click', function () {
        enterRescheduleSubmode();
    });

    // -- The client already agreed

    $agreed.on('change', drawSend);

    // What Send is called: a confirmation while the switch is on,
    // else a request, or a new time on a counter.
    function drawSend() {
        var label = countering ? 'Send New Time' : 'Send Request';
        $sendBtn.text($agreed.prop('checked') ? 'Confirm Meeting' : label);
    }

    // The length, in minutes. One that is not on the list (a time
    // found in an email need not be a round one) is added for this
    // open, and taken off again by the next.
    function setLength(minutes) {
        minutes = parseInt(minutes, 10) || 0;
        $duration.find('option[data-added]').remove();

        if (minutes > 0 && !$duration.find('option[value="' + minutes + '"]').length) {
            $duration.append(
                $('<option></option>').val(String(minutes)).attr('data-added', '1').text(lengthLabel(minutes))
            );
        }

        $duration.val(minutes > 0 ? String(minutes) : '');
    }

    function lengthLabel(minutes) {
        var hours = Math.floor(minutes / 60);
        var rest  = minutes % 60;
        var parts = [];

        if (hours) parts.push(hours + (hours === 1 ? ' hour' : ' hours'));
        if (rest)  parts.push(rest + ' minutes');

        return parts.join(' ');
    }

    // -- Client picker and the open-meeting offer

    function showPicker() {
        $picker.show();
        $active.hide();
        loadClients();
    }

    function loadClients() {
        if (clientsLoad) return;

        clientsLoad = TSSGAjax.post('tssg_meeting_send', {
            action_type: 'clients',
        }, { silentFail: true })
            .done(function (res) {
                var clients = (res && res.clients) || [];
                clients.forEach(function (c) {
                    $clientSelect.append(
                        $('<option></option>').val(String(c.id)).text(c.label)
                    );
                });
                drawPicker();
            })
            .fail(function () {
                // Asked again on the next open.
                clientsLoad = null;
                showFeedback($feedback, $feedbackMsg,
                    'Could not load the client list. Close and try again.', 'error');
            });
    }

    // The searchable combobox draws its own input from the select, so
    // a list filled or cleared from here has to be drawn again.
    function drawPicker() {
        if (window.TSSGSearchable) window.TSSGSearchable.init($clientSelect);
    }

    $clientSelect.on('change', function () {
        var id = $clientSelect.val() || '';
        $clientId.val(id);
        checkActive(id);
    });

    // Send stays disabled until the picked client is known to have no
    // open meeting, so a quick tap cannot slip a second request in.
    function checkActive(clientId) {
        var seq = ++activeSeq;

        hideOffer();
        if (!clientId) return;

        $sendBtn.prop('disabled', true);

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'active',
            client_id:   clientId,
        }, { silentFail: true })
            .done(function (res) {
                if (seq !== activeSeq) return;
                if (res && res.meeting) {
                    showOffer(res.meeting);
                } else {
                    $sendBtn.prop('disabled', false);
                }
            })
            .fail(function () {
                if (seq !== activeSeq) return;
                $sendBtn.prop('disabled', false);
            });
    }

    function showOffer(m) {
        var label = $clientSelect.find('option:selected').text().trim();
        var text;

        if (m.status === 'rescheduled') {
            text = label + ' proposed a new time: ' + (m.client_proposed || m.when) + '.';
        } else if (m.status === 'accepted') {
            text = label + ' already has a confirmed meeting on ' + m.when + '.';
        } else {
            text = label + ' already has a meeting request for ' + m.when + '.';
        }

        activeMeeting = m;
        $activeText.text(text);
        $active.show();
        $sendBtn.prop('disabled', true);
    }

    function hideOffer() {
        activeMeeting = null;
        $active.hide();
        $activeText.text('');
        $sendBtn.prop('disabled', false);
    }

    // Picker and offer back to their closed state; a late answer for
    // the last pick is dropped.
    function resetPicker() {
        activeSeq++;
        hideOffer();
        $picker.hide();

        if ($clientSelect.val()) {
            $clientSelect.val('');
            drawPicker();
        }
    }

    // A client's counter is answered here; a pending or accepted
    // meeting goes to the cancel confirm, which also offers a new time.
    $activeOpen.on('click', function () {
        var m = activeMeeting;
        if (!m) return;

        if (m.status === 'rescheduled') {
            resetPicker();
            showRespond(m);
            return;
        }

        var ctx = {
            meetingId: m.meeting_id,
            clientId:  m.client_id,
            state:     m.status,
            date:      m.when,
            time:      '',
            onSent:    onSent,
        };

        closeThen(function () { openCancelModal(ctx); });
    });

    // -- Mode helpers

    function setScheduleMode() {
        $modalTitle.text('Schedule Meeting');
        $review.hide();
        $form.show();
        $footer.show();
        countering = false;
        drawSend();
    }

    function setRespondMode(proposalLabel) {
        $modalTitle.text('Client Proposed a New Time');
        $reviewValue.text(proposalLabel);
        $review.show();
        $form.hide();
        // No footer in the review choice: Accept/Reschedule live in the card,
        // dismissal is the top-right X.
        $footer.hide();
        setReviewBusy(false);
    }

    function enterRescheduleSubmode() {
        // Prefill the counter form from the meeting under review so the
        // admin starts from the existing details and the client's time,
        // not a blank form.
        var m = respondMeeting || {};
        $title.val(m.title || '');
        $date.val(m.client_proposed_date || m.proposed_date || '');
        $time.val(m.client_proposed_time || m.proposed_time || '');
        setLength(m.duration_minutes);
        $location.val(m.location || '');
        $description.val(m.description || '');

        $modalTitle.text('Send a New Time');
        $review.hide();
        $form.show();
        $footer.show();
        countering = true;
        drawSend();
    }

    function setReviewBusy(busy) {
        $acceptBtn.prop('disabled', busy);
        $rescheduleBtn.prop('disabled', busy);
    }

    function resetForm() {
        $clientId.val('');
        $jobId.val('');
        $meetingId.val('');
        $title.val('');
        $date.val('');
        $time.val('');
        setLength(0);
        $location.val('');
        $description.val('');
        $agreed.prop('checked', false);
        // Default visible state is the schedule form; respond mode
        // overrides after open. This prevents the review card from
        // bleeding in on a fresh schedule open.
        $review.hide();
        $form.show();
        $footer.show();
        countering = false;
        drawSend();
        resetPicker();
    }

    // -- Submit (schedule create, or counter on reschedule; a
    // confirmation in place of either while the switch is on)

    function submit(api) {
        var clientId = $clientId.val();
        if (!clientId) {
            api.feedback('A client is required.', 'error');
            return;
        }
        if (!$date.val()) {
            api.feedback('Please select a date.', 'error');
            return;
        }

        var agreed = $agreed.prop('checked');

        api.busy(agreed ? 'Confirming...' : 'Sending...');

        TSSGAjax.post('tssg_meeting_send', {
            action_type:      'send',
            meeting_id:       $meetingId.val() || '',
            client_id:        clientId,
            job_id:           $jobId.val() || '',
            title:            $title.val(),
            proposed_date:    $date.val(),
            proposed_time:    $time.val(),
            duration_minutes: $duration.val(),
            location:         $location.val(),
            description:      $description.val(),
            agreed:           agreed ? 1 : 0,
        }, { silentFail: true })
            .done(function (res) {
                $(document).trigger('tssg:activity-refresh');

                // The server says what the confirmation went by, or
                // that none went out: a sentence, so it stays up
                // longer than the two words of a request.
                if (res && res.status === 'accepted') {
                    handCalendarFile(res);
                    settled(res, res.message || 'Meeting confirmed.', CONFIRMED_BEAT_MS);
                    return;
                }

                settled(res, 'Meeting request sent!');
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, agreed ? 'Could not confirm the meeting.' : 'Send failed.')
                    : 'Network error. Try again.';
                api.feedback(msg, 'error');
                // busy(false) puts back the label the button was drawn
                // with, so the one for this mode is drawn again.
                api.busy(false);
                drawSend();
            });
    }

    // -- Cancel confirm modal

    function openCancelModal(ctx) {
        $cancelModal.data('meeting-id', ctx.meetingId);
        $cancelModal.data('client-id', ctx.clientId);
        cancelDone = ctx.onSent || null;

        var when = ctx.date
            ? (ctx.date + (ctx.time ? ' at ' + ctx.time : ''))
            : '';

        if (ctx.state === 'accepted') {
            $cancelModal.data('state', 'accepted');
            $cancelTitle.text('Cancel Meeting');
            $cancelMessage.text(
                when
                    ? 'Cancel the meeting scheduled for ' + when + '?'
                    : 'Cancel this scheduled meeting?'
            );
            $cancelSubtle.text(
                'A cordial email will be sent to the client letting them '
                + 'know the meeting was cancelled.'
            );
            $cancelConfirm.text('Cancel Meeting');
        } else {
            $cancelModal.data('state', 'request');
            $cancelTitle.text('Cancel Request');
            $cancelMessage.text(
                when
                    ? 'Cancel the meeting request for ' + when + '?'
                    : 'Cancel this pending meeting request?'
            );
            $cancelSubtle.text(
                'The client\'s respond link will be retired. No email is '
                + 'sent for a request that was never confirmed.'
            );
            $cancelConfirm.text('Cancel Request');
        }

        cancelModal.open();
    }

    // Resolves once the modal's history entry is popped.
    function closeCancelModal() {
        return cancelModal.close();
    }

    // Reschedule from the cancel modal: hand off to the respond/counter
    // flow with the current meeting loaded, once the cancel modal's
    // step back has landed.
    $cancelReschedule.on('click', function () {
        var meetingId = $cancelModal.data('meeting-id');
        var closed    = closeCancelModal();
        if (!meetingId) return;

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'fetch',
            meeting_id:  meetingId,
        }, { silentFail: true })
            .done(function (m) {
                if (!m || !m.meeting_id) return;

                $.when(closed).then(function () {
                    openRespondWith(m, cancelDone);
                    // Skip the read-only choice: go straight to the
                    // editable counter, since the admin already chose
                    // to reschedule.
                    enterRescheduleSubmode();
                });
            });
    });

    $cancelConfirm.on('click', function () {
        var meetingId = $cancelModal.data('meeting-id');
        if (!meetingId) return;

        setCancelBusy(true);

        TSSGAjax.post('tssg_meeting_send', {
            action_type: 'cancel',
            meeting_id:  meetingId,
        }, { silentFail: true })
            .done(function (res) {
                var text = $cancelModal.data('state') === 'accepted'
                    ? 'Meeting cancelled.'
                    : 'Request cancelled.';
                $(document).trigger('tssg:activity-refresh');

                if (cancelDone) {
                    var done = cancelDone;
                    $.when(closeCancelModal()).then(function () { done(res); });
                    toast(text);
                    return;
                }

                showFeedback($cancelFeedback, $cancelFeedbackMsg,
                    text, 'success');
                setTimeout(function () {
                    $.when(closeCancelModal()).then(reloadPage);
                }, 1200);
            })
            .fail(function (res) {
                showFeedback($cancelFeedback, $cancelFeedbackMsg,
                    TSSGAjax.message(res, 'Failed to cancel meeting.'), 'error');
                setCancelBusy(false);
            });
    });

    function setCancelBusy(busy) {
        $cancelReschedule.prop('disabled', busy);
        $cancelConfirm.prop('disabled', busy);
    }

    // -- Shared feedback helpers (manual: our CSS uses is-success/is-error)

    // The message sits under the form, which on a phone is taller
    // than the modal's body, so it is brought into view: what was
    // sent, or why not, is not left below the fold.
    function showFeedback($wrap, $msg, text, type) {
        $msg.text(text)
            .removeClass('is-success is-error')
            .addClass(type === 'success' ? 'is-success' : 'is-error');
        $wrap.show();

        if ($wrap[0] && $wrap[0].scrollIntoView) {
            $wrap[0].scrollIntoView({ block: 'nearest' });
        }
    }

    function hideFeedback($wrap, $msg) {
        $msg.text('').removeClass('is-success is-error');
        $wrap.hide();
    }

    // A send or accept has landed. Opened with onSent (the calendar),
    // the modal closes and the caller refreshes in place. Otherwise
    // the confirmation shows for a beat (SETTLED_BEAT_MS unless one
    // is handed in), then the modal closes and the page reloads once
    // its history entry is popped.
    function settled(res, text, beat) {
        var done = onSent;

        if (done) {
            closeThen(function () { done(res); });
            toast(text);
            return;
        }

        showFeedback($feedback, $feedbackMsg, text, 'success');
        setTimeout(function () { closeThen(reloadPage); }, beat || SETTLED_BEAT_MS);
    }

    function toast(text) {
        if (window.TSSGToast) window.TSSGToast.show({ message: text });
    }

    // The sidebar button label/color is server-rendered from the
    // meeting's status, so after any state change a reload is the
    // simplest correct refresh.
    function reloadPage() {
        window.location.reload();
    }
});

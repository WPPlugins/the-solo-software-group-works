// assets/js/admin/mail-compose.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The email modal (x-tssg.mail-compose; MAIL.md, Part 10, The email
 * modal and Drafts) and TSSGMail.compose(), which opens it from any
 * Works page.
 *
 * The sheet is drawn once and empty. compose() shows it at once, on
 * the press, with a line that says it is opening, and holds a phone's
 * keyboard in the sheet's keeper, since a phone raises its keyboard
 * only for a focus taken in the press itself (MAIL.md, decision 217).
 * It then asks for the email it opens on (tssg_mail_draft_form),
 * fills the sheet with the answer and moves the focus to To, or to
 * the words where To is filled. An email opened again may be one to
 * read and not write, so it holds no keyboard. A new email has no row until its first keystroke:
 * whatever is in its fields then makes the draft
 * (tssg_mail_draft_new), and from then on every field saves itself
 * through the generic autosave on the draft's own row
 * (tssg_autosave_field), a moment after typing stops, as any record's
 * field does. The green check by the buttons says a save landed.
 * Closing keeps the draft, and a page left mid-word sends what was
 * typed as it goes (save-core.js). There is no Save button.
 *
 * Send hands the draft to the Outbox (tssg_mail_send): the modal
 * closes and a toast counts the ten seconds down with Undo. Undo
 * takes the email back (tssg_mail_undo) and opens it again. When the
 * time is up the page asks for it to leave now (tssg_mail_send_due),
 * and a page closed sooner asks the same as it goes, so the email
 * never waits for a later visitor to the site.
 *
 * Handles:
 *   - compose(options): {draft}, {reply, all}, {forward}, {to,
 *     subject, mailbox, record}, or nothing for an empty new email;
 *     record {model, id} is what the email is about: the server opens
 *     the person's draft there, else starts one to its client, and the
 *     first keystroke's draft carries it
 *   - Change: the mailboxes the person may send as
 *   - Cc and Bcc, folded until asked for
 *   - the lines under To, asked again each time who it is to saves
 *   - the switch that carries the earlier email under an answer
 *   - This is promotional (MAIL.md, Part 18): shown once a client is
 *     on the email or while it is on, and saved as any field is; the
 *     lines under To say who on it opted out and why it may not go
 *   - files: one picked or dropped before the first keystroke makes
 *     the draft first; the weight line follows each change
 *   - Send, Schedule and Discard; Edit and Send again on an email
 *     that waits for its time or failed
 *   - Insert a saved reply: the list asked for on the press
 *     (tssg_mail_replies), the one chosen put in the draft by the
 *     server (tssg_mail_reply_insert) and the form drawn again
 *   - Nudge me if no reply, where the build draws it: the days kept
 *     for the email until it leaves (tssg_mail_nudge)
 *   - for a person whose role sends to a list (Mail\Copies, MAIL.md,
 *     decisions 176 to 183): the Client picker at the end of To, the
 *     send's own picker of clients (TSSGSend.pick()), which lists only
 *     clients with an email and opens its switch This is a marketing
 *     email as This is promotional stands, and whose picks land in To
 *     (tssg_mail_clients), turn Send separately on and set This is
 *     promotional as that switch was, on or off (decision 188); Send
 *     separately, offered once
 *     To names two people (tssg_mail_draft_separately), each copy its
 *     own email; the line under This is promotional, which follows the
 *     email; and The business under Change (tssg_mail_draft_from,
 *     mailbox 0), whose Next hands the draft to the send's confirm with
 *     the clients in To fixed (tssg_mail_business, TSSGSend.start())
 *
 * While the modal is the sheet on top, the body carries
 * tssg-mail-composing: the assistant's pill stays in sight beside it,
 * where it yields to every other dialog, and its sheet offers the
 * email's chips (ai-widget.css, mail-assist.js; MAIL.md, decision
 * 174). On a phone the pill waits in the modal's bar, beside Close,
 * which the body's --tssg-mail-head says the top of (decision 218). Which sheet is on top is kept from every sheet's open and
 * close, the modal's own included.
 *
 * Events, triggered on document:
 *   tssg:mail:draft      {id, thread}  a draft was made, saved, closed
 *                                      with its saves in, taken back
 *                                      or discarded
 *   tssg:mail:sent       {id, thread}  an email left
 *   tssg:mail:composing  on            the modal came to the top, left
 *                                      it, or was drawn again there
 *
 * Public API (window.TSSGMail):
 *   compose(options)  open the modal; answers a promise of the draft's
 *                     id, settled once it has one, or with 0 where the
 *                     modal closed on a new email nothing was typed in
 *   lend(html, title) open the modal on a send's email step (send.js),
 *                     which runs it; answers the sheet
 *   draft()           the id of the draft on the modal, made first
 *                     where there is none and with its saves in; 0 on
 *                     a send's email step (mail-assist.js)
 *
 * Requires: jQuery, TSSGAjax, TSSGSave, TSSGSheet, TSSGToast, TSSGModal,
 *           TSSGRecipients; TSSGSend for the Client picker and a send
 *           as the business
 */

(function (window, $) {
    'use strict';

    var SHEET = 'tssg-mail-compose';
    var FORM  = '[data-mail-compose]';
    var FIELD = '[data-mail-draft]:not([data-mail-locked]) [data-field]';

    var SAVED_MS = 1600;
    var HEARD_MS = 800;

    var $sheet = $();
    var undoSeconds = 10;

    // The email on the modal: its form, its row's id (0 until the
    // first keystroke makes it), the draft_new request while one is
    // out, compose()'s promise, settled once there is an id, and done
    // once it was sent or discarded, so its closing keeps no draft.
    var current = blank($());

    // An email whose ten seconds are running, which a page that goes
    // asks to leave at once.
    var leaving = null;

    var savedTimer = null;
    var heardTimer = null;

    // compose() calls, counted, so an email that comes after a later
    // call, or after the person closed the modal while it opened,
    // opens nothing.
    var asking = 0;

    // The sheets open on the page, oldest first: the modal is on top
    // while it is the last of them.
    var opened = [];

    function blank($form) {
        return { $form: $form, id: 0, making: null, answer: null, done: false };
    }

    // -- Requests

    // TSSGAjax's answer has done, fail and always and no then, so a
    // request a step depends on is wrapped in a Deferred.
    function ask(action, payload) {
        var answer = $.Deferred();

        window.TSSGAjax.post(action, payload || {}, { silentFail: true })
            .done(function (data) { answer.resolve(data || {}); })
            .fail(function (res) { answer.reject(res); });

        return answer.promise();
    }

    function messageOf(res, fallback) {
        return window.TSSGAjax.message(res, fallback);
    }

    function trigger(name, id, thread) {
        $(document).trigger(name, [{ id: Number(id) || 0, thread: Number(thread) || 0 }]);
    }

    // A save landed: the page behind hears once the typing pauses.
    function heard() {
        var id     = current.id;
        var thread = current.$form.attr('data-mail-thread');

        window.clearTimeout(heardTimer);
        heardTimer = window.setTimeout(function () { trigger('tssg:mail:draft', id, thread); }, HEARD_MS);
    }

    // -- Opening

    function compose(options) {
        var opts   = options || {};
        var answer = $.Deferred();
        var start;

        if (opts.draft) {
            start = $.Deferred().resolve({ id: Number(opts.draft) }).promise();
        } else if (opts.reply) {
            start = ask('tssg_mail_draft_reply', { item_id: opts.reply, all: opts.all ? 1 : 0 })
                .then(function (data) { return { id: data.email.id }; });
        } else if (opts.forward) {
            start = ask('tssg_mail_draft_forward', { item_id: opts.forward })
                .then(function (data) { return { id: data.email.id }; });
        } else {
            start = $.Deferred().resolve({
                mailbox_id: opts.mailbox || '',
                to:         JSON.stringify(opts.to || []),
                subject:    opts.subject || '',
                record_model: (opts.record || {}).model || '',
                record_id:    (opts.record || {}).id || '',
                party_model:  (opts.party || {}).model || '',
                party_id:     (opts.party || {}).id || '',
            }).promise();
        }

        // The email on the modal now is closed first, its saves in
        settle();

        var asked = ++asking;
        var early = opening(opts);

        $.when(start, window.TSSGSave.whenIdle()).then(function (payload) {
            if (asked !== asking || (early && !window.TSSGSheet.isOpen(SHEET))) {
                answer.resolve(Number(payload.id) || 0);
                return null;
            }

            return load(payload, answer);
        }).fail(function (res) {
            if (asked === asking && early) window.TSSGSheet.close(SHEET);

            window.TSSGToast.show({ message: messageOf(res, 'The email could not be opened. Try again.'), wrap: true });
            answer.resolve(0);
        });

        return answer.promise();
    }

    /**
     * Show the modal on the press, before its email has come, and
     * answer whether it did. A modal already open keeps what it shows
     * until the new email is in.
     */
    function opening(opts) {
        if (window.TSSGSheet.isOpen(SHEET)) return false;

        current = blank($());

        window.TSSGSheet.fill(SHEET, $('<p class="tssg-sheet__loading" role="status"></p>').text('Opening...'));
        window.TSSGSheet.title(SHEET, opts.reply ? 'Reply' : (opts.forward ? 'Forward' : 'New email'));
        window.TSSGSheet.open(SHEET, { keyboard: !opts.draft });

        return true;
    }

    /**
     * Fill the sheet with the form the server answers for payload
     * ({id} or a new email's mailbox_id, to, subject) and show it.
     */
    function load(payload, answer) {
        return ask('tssg_mail_draft_form', payload).done(function (data) {
            window.TSSGSheet.fill(SHEET, data.html || '');

            var $form = $sheet.find(FORM).first();

            current        = blank($form);
            current.id     = Number($form.attr('data-model-id')) || 0;
            current.answer = answer || null;

            if (!current.id && payload.record_model) $form.attr({ 'data-mail-record-model': payload.record_model, 'data-mail-record-id': payload.record_id });

            window.TSSGSheet.title(SHEET, $form.attr('data-mail-title') || 'New email');

            // An email that waits for its time, is leaving or has left
            // is read here, not written: Edit makes it a draft again.
            if ($form.is('[data-mail-locked]')) $form.find('[contenteditable]').attr('contenteditable', 'false');

            if (current.id && current.answer) {
                current.answer.resolve(current.id);
            }

            if (!window.TSSGSheet.isOpen(SHEET)) window.TSSGSheet.open(SHEET);

            // A draft opened again says at once who on it cannot be
            // written to, as it would the moment they were added.
            if (current.id && !$form.is('[data-mail-locked]')) refreshLines();

            focusFirst($form);
        });
    }

    // Where a person starts: To while it is empty, else the words.
    function focusFirst($form) {
        var $people = $form.find('#tssg-mail-to');
        var $to     = $people.closest('[data-recipients]').find('.searchable-input');

        if ($to.length && !window.TSSGRecipients.get($people).length) {
            $to.trigger('focus');
            return;
        }

        $form.find('.tssg-ee-slot').first().trigger('focus');
    }

    // The modal moves on from its email: what it was holding saves,
    // and the page behind hears of the draft it kept.
    function settle() {
        var was = current;

        current = blank(was.$form);

        if (was.done) return;

        // A draft still being made is waited for: its id is the answer.
        $.when(was.making).always(function () {
            if (was.answer) was.answer.resolve(was.id);
            if (!was.id) return;

            window.TSSGSave.whenIdle().always(function () {
                trigger('tssg:mail:draft', was.id, was.$form.attr('data-mail-thread'));
            });
        });
    }

    // -- The first keystroke

    function valueOf($form, name) {
        return $form.find('[data-recipients-value][name="' + name + '"]').val() || '[]';
    }

    /**
     * The draft's id, making the row first where there is none, with
     * whatever is in the fields now. What is typed while the request
     * is out is saved once the row is there.
     */
    function ensureDraft() {
        var mine  = current;
        var $form = mine.$form;

        if (mine.id) return $.Deferred().resolve(mine.id).promise();
        if (mine.making) return mine.making;

        var $fields = $form.find('[data-field]');
        var sent    = {};

        $fields.each(function () { sent[$(this).data('field')] = window.TSSGSave.getFieldValue($(this)); });

        var making = ask('tssg_mail_draft_new', {
            mailbox_id: $form.attr('data-mail-mailbox'),
            to:         valueOf($form, 'to_json'),
            cc:         valueOf($form, 'cc_json'),
            bcc:        valueOf($form, 'bcc_json'),
            subject:    sent.subject || '',
            body_html:  sent.body_html || '',
            promotional: Number(sent.promotional) ? 1 : '',
            separately:  $form.find('[data-mail-separately]').is(':checked') ? 1 : '',
            as_business: $form.is('[data-mail-business]') ? 1 : '',
            record_model: $form.attr('data-mail-record-model') || '',
            record_id:    $form.attr('data-mail-record-id') || '',
        }).then(function (data) {
            var email = data.email || {};

            mine.id = Number(email.id) || 0;
            $form.attr({ 'data-model-id': mine.id, 'data-mail-draft': mine.id, 'data-mail-thread': email.thread_id || 0 });

            $fields.each(function () {
                var $field = $(this);
                var value  = window.TSSGSave.getFieldValue($field);

                $field.data('original-value', sent[$field.data('field')]);
                if (value !== sent[$field.data('field')]) $(document).trigger('tssg:force-save', [$field]);
            });

            if (mine === current) {
                saidSaved();
                refreshLines();
            }
            trigger('tssg:mail:draft', mine.id, email.thread_id);
            if (mine.answer) mine.answer.resolve(mine.id);

            return mine.id;
        }, function (res) {
            sayError(messageOf(res, 'The email could not be started. Try again.'));

            return $.Deferred().reject().promise();
        });

        mine.making = making;
        making.always(function () { if (mine.making === making) mine.making = null; });

        return making;
    }

    // -- What the modal says

    function sayError(text) {
        current.$form.find('[data-mail-error]').text(text || '').prop('hidden', !text);
    }

    function saidSaved() {
        var $saved = current.$form.find('[data-mail-saved]');

        $saved.find('[data-mail-saved-text]').text('Saved');
        $saved.addClass('is-visible');

        window.clearTimeout(savedTimer);
        savedTimer = window.setTimeout(function () { $saved.removeClass('is-visible'); }, SAVED_MS);
    }

    // The lines under To, This is promotional where a client is on it
    // or it is on, the weight of the files and whether the email is
    // empty, as the row now stands.
    function refreshLines() {
        if (!current.id) return $.Deferred().resolve({}).promise();

        var $form = current.$form;

        return ask('tssg_mail_draft_lines', { id: current.id }).done(function (data) {
            if ($form[0] !== current.$form[0]) return;

            var $lines = $form.find('[data-mail-lines]').empty();

            (data.bounced || []).concat(data.opted_out || []).forEach(function (line) {
                $('<p class="tssg-mail-compose__line"></p>').text(line).appendTo($lines);
            });

            var $promotional = $form.find('[data-mail-promotional]');

            $promotional.prop('hidden', !data.promotable && !$promotional.find('[data-field="promotional"]').is(':checked'));

            if (data.refusal) {
                $('<p class="tssg-mail-compose__line tssg-mail-compose__line--refused"></p>').text(data.refusal).appendTo($lines);
            }

            if (data.bytes) $form.find('[data-mail-bytes]').text(data.bytes);
        });
    }

    // -- A list (Mail\Copies)

    /**
     * Send separately is offered once To names two people, and always
     * while the email is sent as the business, where it is on for good.
     * Copies are emails of their own, so Nudge me if no reply folds
     * away while the email leaves as copies.
     */
    function separateRow() {
        var $form = current.$form;
        var many  = window.TSSGRecipients.get($form.find('#tssg-mail-to')).length > 1;
        var on    = $form.find('[data-mail-separately]').is(':checked');

        $form.find('[data-mail-separately-row]').prop('hidden', !many && !$form.is('[data-mail-business]'));
        $form.find('[data-mail-nudge-row]').prop('hidden', many && on);

        promoteLine();
    }

    /**
     * The line under This is promotional follows the email, from the
     * lines its row carries (MAIL.md, decision 183): sent apart, as the
     * business or separately to two people or more, a quiet question
     * while the switch is off and what each copy gets while it is on;
     * two people in To with Send separately off, the way to that
     * switch; else what the switch adds. A row with no lines, a person
     * who sends one email at a time, keeps the line it was drawn with.
     */
    function promoteLine() {
        var $form = current.$form;
        var $row  = $form.find('[data-mail-promotional]');

        if (!$row.is('[data-mail-promote-one]')) return;

        var on    = $row.find('[data-field="promotional"]').is(':checked');
        var many  = window.TSSGRecipients.get($form.find('#tssg-mail-to')).length > 1;
        var apart = $form.is('[data-mail-business]') || (many && $form.find('[data-mail-separately]').is(':checked'));
        var key   = apart ? (on ? 'each' : 'apart') : (many ? 'many' : 'one');

        $row.find('.field-hint').first().text($row.attr('data-mail-promote-' + key) || '');
    }

    /**
     * This is promotional set as the Client picker's switch This is a
     * marketing email was, on or off (MAIL.md, decision 188): an account
     * update picked with the switch off is no promotional email, so Send
     * does not hold the clients on it who opted out (Mail\Promotional).
     * The person can set it back. Answers the line that says it
     * changed, or '' where it already stood so or cannot be changed.
     */
    function promote(on) {
        var $row    = current.$form.find('[data-mail-promotional]');
        var $switch = $row.find('[data-field="promotional"]');

        if (!$switch.length || $switch.is(':disabled') || $switch.is(':checked') === on) return '';

        if (on) $row.prop('hidden', false);
        $switch.prop('checked', on).trigger('change');

        return on ? 'This is promotional is on.' : 'This is promotional is off.';
    }

    /**
     * The clients the Client picker took land in To after the people
     * it held, each at the address a send to them uses, and Send
     * separately turns on: each gets their own copy. This is
     * promotional follows the picker's switch (promote()). Sending as
     * stays as it was. The server says who was left off and why.
     */
    function addClients(picked) {
        var mine  = current;
        var $form = mine.$form;

        sayError('');

        ask('tssg_mail_clients', {
            to:        valueOf($form, 'to_json'),
            ids:       picked.all ? [] : picked.ids,
            all:       picked.all ? 1 : 0,
            except:    picked.all ? (picked.except || []) : [],
            filters:   JSON.stringify(picked.filters || {}),
            marketing: picked.marketing ? 1 : '',
        }).done(function (data) {
            if (mine !== current) return;

            var $switch = $form.find('[data-mail-separately]');
            var added   = Number(data.added) > 0;
            var said    = data.said ? [data.said] : [];
            var marked  = '';

            window.TSSGRecipients.set($form.find('#tssg-mail-to'), data.to || [], true);

            if (added && !$switch.is(':checked')) $switch.prop('checked', true).trigger('change');
            if (added && typeof picked.marketing === 'boolean') marked = promote(picked.marketing);
            if (marked) said.push(marked);

            separateRow();

            if (said.length) window.TSSGToast.show({ message: said.join(' '), wrap: true });
        }).fail(function (res) {
            sayError(messageOf(res, 'The clients could not be added. Try again.'));
        });
    }

    /**
     * Next, on an email sent as the business: its saves go in, the
     * server says it may go on and names the clients in To, and the
     * send's confirm takes them, each a copy of their own (mail.bulk).
     * A confirm closed unsent opens the email again where it was left.
     */
    function goOn($button) {
        sayError('');

        if (uploading(current.$form)) {
            sayError('Wait for the files to finish uploading.');
            return;
        }

        if (!window.TSSGSend) return;

        window.TSSGAjax.withBusy($button, 'Opening...', function () {
            return ensureDraft().then(function (id) {
                return window.TSSGSave.whenIdle().then(function () {
                    return ask('tssg_mail_business', { id: id });
                });
            });
        }).done(function (data) {
            var email = data.email || {};
            var id    = Number(email.id) || 0;

            window.TSSGSend.start({ kind: data.kind, options: { draft: id }, picked: data.ids || [] }).done(function (answer) {
                if (answer && answer.sent) {
                    trigger('tssg:mail:draft', id, email.thread_id);
                    return;
                }

                compose({ draft: id });
            });
        }).fail(function (res) {
            if (res) sayError(messageOf(res, 'The email could not go on. Try again.'));
        });
    }

    // -- Send, Schedule, Undo

    /**
     * Schedule opens the day and the time, and the foot's presses
     * become Schedule and Cancel until it is closed again (MAIL.md,
     * decision 163: an overlay's presses are its footer).
     */
    function scheduling(on) {
        var $form = current.$form;

        $form.find('[data-mail-schedule]').prop('hidden', !on);
        $form.find('[data-mail-send], [data-mail-schedule-open]').prop('hidden', on);
        $form.find('[data-mail-schedule-send], [data-mail-schedule-cancel]').prop('hidden', !on);
        if (on) $form.find('[data-mail-day]').trigger('focus');
    }

    function uploading($form) {
        return $form.find('.file-upload-tile.is-uploading').length > 0;
    }

    // The modal closes on an email that went or was removed: nothing
    // is kept, so the closing says nothing of a draft.
    function closeDone() {
        current.done = true;
        window.TSSGSheet.close(SHEET);
    }

    /**
     * Send, or Schedule with sendAfter (Y-m-d H:i on the site's clock).
     * The saves go first, so what leaves is what is on the screen.
     */
    function send(sendAfter, $button) {
        var $form = current.$form;

        sayError('');

        if (uploading($form)) {
            sayError('Wait for the files to finish uploading, then send.');
            return;
        }

        window.TSSGAjax.withBusy($button, sendAfter ? 'Scheduling...' : 'Sending...', function () {
            return ensureDraft().then(function (id) {
                return window.TSSGSave.whenIdle().then(function () {
                    return ask('tssg_mail_send', { id: id, send_after: sendAfter || '' });
                });
            });
        }).done(function (data) {
            var email = data.email || {};

            closeDone();

            if (data.scheduled) {
                scheduled(email);
            } else {
                countDown(email, Number(data.undo_seconds) || undoSeconds);
            }
        }).fail(function (res) {
            if (res) sayError(messageOf(res, 'The email could not be sent. Try again.'));
        });
    }

    // An email sent separately counts its copies on the toast.
    function sendingIn(seconds, copies) {
        return 'Sending ' + (copies > 1 ? copies + ' copies ' : '') + 'in ' + seconds + (seconds === 1 ? ' second' : ' seconds');
    }

    // The ten seconds, counted on the toast, with Undo.
    function countDown(email, seconds) {
        var left   = seconds;
        var timer  = null;
        var copies = Number(email.copies) || 0;

        leaving = { id: email.id, thread: email.thread_id };

        var $toast = window.TSSGToast.undo({
            message:  sendingIn(left, copies),
            duration: (seconds + 30) * 1000,
            onUndo:   function ($t) {
                window.clearInterval(timer);
                takeBack(email, $t);
            },
        });

        timer = window.setInterval(function () {
            left -= 1;

            if (left > 0) {
                $toast.find('.tssg-toast__message').text(sendingIn(left, copies));
                return;
            }

            window.clearInterval(timer);
            $toast.find('.tssg-toast__btn').prop('disabled', true);
            $toast.find('.tssg-toast__message').text('Sending...');
            goNow(email, $toast);
        }, 1000);
    }

    // The time is up: the email leaves now, from this page. Sent
    // separately, the first copy leaves now and the others follow
    // from the queue, paced as a list's emails are.
    function goNow(email, $toast) {
        var copies = Number(email.copies) || 0;

        ask('tssg_mail_send_due', { id: email.id }).done(function (data) {
            leaving = null;
            window.TSSGToast.dismiss($toast);

            if (data.sent) {
                var words = String(data.message || '').replace(/^Sent\.\s*/, '');

                window.TSSGToast.show({
                    message: copies > 1
                        ? 'Sent to the first person. The other ' + (copies - 1) + (copies === 2 ? ' copy follows' : ' copies follow') + ' as this mailbox\'s hour allows, each into Sent as it leaves.' + (words ? ' ' + words : '')
                        : data.message || 'Sent.',
                    wrap: true,
                });
                trigger('tssg:mail:sent', email.id, (data.email || {}).thread_id || email.thread_id);
                return;
            }

            window.TSSGToast.show({
                message: data.message || (copies > 1
                    ? 'The copies leave one at a time as this mailbox\'s hour allows, each into Sent as it leaves.'
                    : 'The email is on its way and leaves within a minute.'),
                wrap:    true,
            });

            if (data.failed) trigger('tssg:mail:draft', email.id, email.thread_id);
        }).fail(function (res) {
            window.TSSGToast.dismiss($toast);
            window.TSSGToast.show({ message: messageOf(res, 'The email leaves within a minute.'), wrap: true });
        });
    }

    // Undo, or a change of mind about a scheduled email: a draft
    // again, opened where it was left.
    function takeBack(email, $toast) {
        ask('tssg_mail_undo', { id: email.id }).done(function (data) {
            window.TSSGToast.dismiss($toast);

            if (!data.undone) {
                window.TSSGToast.show({ message: data.message || 'This email has already left.' });
                return;
            }

            leaving = null;
            trigger('tssg:mail:draft', email.id, email.thread_id);
            compose({ draft: email.id });
        }).fail(function (res) {
            window.TSSGToast.dismiss($toast);
            window.TSSGToast.show({ message: messageOf(res, 'The email could not be taken back.'), wrap: true });
        });
    }

    function scheduled(email) {
        trigger('tssg:mail:draft', email.id, email.thread_id);

        window.TSSGToast.undo({
            message:  'Scheduled for ' + (email.when || 'later') + '.',
            duration: 8000,
            onUndo:   function ($t) { takeBack(email, $t); },
        });
    }

    // A page that goes while an email's ten seconds run sends it as
    // it goes: nobody is left to press Undo.
    window.addEventListener('pagehide', function () {
        if (leaving) window.TSSGAjax.beacon('tssg_mail_send_due', { id: leaving.id, leaving: 1 });
    });

    // -- A send's email step

    // A send from a record or a list (TSSGSend, MAIL.md Part 25) is
    // written in this same window, in a mode of its own: no draft
    // row, and the send's script runs what is in it. The email the
    // modal held settles first, as it does on any close.
    function lend(html, title) {
        if (window.TSSGSheet.isOpen(SHEET)) window.TSSGSheet.close(SHEET);

        settle();
        current = blank($());

        window.TSSGSheet.fill(SHEET, html);
        window.TSSGSheet.title(SHEET, title);
        window.TSSGSheet.open(SHEET);

        return $sheet;
    }

    // -- On top

    function onTop() {
        return $sheet.length > 0 && opened.length > 0 && opened[opened.length - 1] === $sheet[0];
    }

    // The body says whether the modal is on top, and the page hears it
    // each time that changes or the modal is drawn again on top.
    function composing() {
        var on = onTop();

        $('body').toggleClass('tssg-mail-composing', on);
        head();
        $(document).trigger('tssg:mail:composing', [on]);
    }

    // Where the modal's bar stands: the assistant's pill waits in it
    // on a phone (ai-widget.css). The panel's own top, which its
    // slide up does not move.
    function head() {
        var panel = $sheet.children('[data-sheet-panel]')[0];

        if (panel) document.body.style.setProperty('--tssg-mail-head', panel.offsetTop + 'px');
    }

    function sheetOpened(e) {
        var sheet = this;

        if (e.target !== sheet) return;

        opened = $.grep(opened, function (one) { return one !== sheet; });
        opened.push(sheet);
        composing();
    }

    function sheetClosed(e) {
        var sheet = this;

        if (e.target !== sheet) return;

        opened = $.grep(opened, function (one) { return one !== sheet; });
        composing();
    }

    // -- Discard

    function discard() {
        var $form = current.$form;
        var id    = current.id;

        if (!id && !current.making) {
            closeDone();
            return;
        }

        ensureDraft().then(function () {
            return window.TSSGSave.whenIdle().then(refreshLines);
        }).done(function (data) {
            if (data.empty) {
                remove($form, current.id);
                return;
            }

            window.TSSGModal.confirm({
                title:        'Discard this email?',
                message:      'What is written and its files are removed. This cannot be undone.',
                confirmLabel: 'Discard',
                onConfirm:    function () { remove($form, current.id); },
            });
        });
    }

    function remove($form, id) {
        ask('tssg_mail_discard', { id: id }).done(function () {
            var thread = $form.attr('data-mail-thread');

            if ($form[0] === current.$form[0]) closeDone();

            window.TSSGToast.show({ message: 'Draft discarded.' });
            trigger('tssg:mail:draft', id, thread);
        }).fail(function (res) {
            sayError(messageOf(res, 'The email could not be discarded. Try again.'));
        });
    }

    // -- Wiring

    function bind() {
        $sheet = $('[data-mail-compose-sheet]').first();

        if (!$sheet.length) return;

        undoSeconds = Number($sheet.attr('data-undo-seconds')) || undoSeconds;

        window.TSSGSheet.bind($sheet[0]);

        // Every field of an email that has its row saves into it.
        window.TSSGSave.bindSaveListeners({
            selector:   FIELD,
            ajaxAction: 'tssg_autosave_field',
            serial:     'mail-draft',

            buildPayload: function ($field) {
                var $scope = $field.closest('[data-model-scope]');

                return {
                    model_class: $scope.attr('data-model-class'),
                    model_id:    $scope.attr('data-model-id'),
                    field:       $field.data('field'),
                    value:       window.TSSGSave.getFieldValue($field),
                };
            },

            getFieldKey: function ($field) {
                return 'mail_' + $field.data('field');
            },
        });

        // The first keystroke in any field, or a person picked, makes
        // the draft.
        $sheet.on('input change', FORM + ' [data-field]', function () {
            if (!current.id && $(this).closest(FORM)[0] === current.$form[0]) ensureDraft();
        });

        // A file picked or dropped before there is a row waits for it,
        // then goes on to the upload as if it had just been picked.
        $sheet.on('change', FORM + ' .file-input-hidden', function (e) {
            if (current.id) return;

            var input = this;

            e.stopPropagation();
            ensureDraft().done(function () { $(input).trigger('change'); });
        });

        $sheet.on('tssg:files-changed', FORM + ' .tssg-file-upload', function () {
            heard();
            refreshLines();
        });

        $(document).on('tssg:field-saved', function (e, data) {
            if (!data || !data.$field || !data.$field.closest(current.$form).length) return;

            saidSaved();
            heard();

            if (/^((to|cc|bcc)_json|promotional)$/.test(String(data.field || ''))) refreshLines();
        });

        $sheet.on('click', '[data-mail-change]', function () {
            var $box = current.$form.find('[data-mail-mailboxes]');
            var open = $box.prop('hidden');

            $box.prop('hidden', !open);
            $(this).attr('aria-expanded', open ? 'true' : 'false');
        });

        // Change: another mailbox, or The business (0), which writes
        // the email again with Next in place of Send.
        $sheet.on('change', '[data-mail-from]', function () {
            var mailboxId = $(this).val();
            var business  = String(mailboxId) === '0';
            var $form     = current.$form;

            // A new email keeps the record it was started from, who it
            // was to and whether each gets their own copy
            if (!current.id) {
                load({
                    mailbox_id:   business ? $form.attr('data-mail-mailbox') : mailboxId,
                    business:     business ? 1 : '',
                    separately:   $form.find('[data-mail-separately]').is(':checked') ? 1 : '',
                    to:           valueOf($form, 'to_json'),
                    record_model: $form.attr('data-mail-record-model') || '',
                    record_id:    $form.attr('data-mail-record-id') || '',
                });
                return;
            }

            var id = current.id;

            window.TSSGSave.whenIdle().always(function () {
                ask('tssg_mail_draft_from', { id: id, mailbox_id: mailboxId })
                    .done(function () { load({ id: id }); })
                    .fail(function (res) { sayError(messageOf(res, 'The mailbox could not be changed. Try again.')); });
            });
        });

        $sheet.on('click', '[data-mail-copies-open]', function () {
            var $copies = current.$form.find('[data-mail-copies]').prop('hidden', false);

            $(this).prop('hidden', true);
            $copies.find('.searchable-input').first().trigger('focus');
        });

        $sheet.on('change', '[data-mail-quote]', function () {
            var $switch = $(this);
            var on      = $switch.is(':checked');

            ensureDraft().done(function (id) {
                ask('tssg_mail_draft_quote', { id: id, on: on ? 1 : 0 })
                    .done(function () { saidSaved(); heard(); })
                    .fail(function (res) {
                        $switch.prop('checked', !on);
                        sayError(messageOf(res, 'The switch could not be changed. Try again.'));
                    });
            });
        });

        // Send separately saves at once, as the quote switch does
        $sheet.on('change', '[data-mail-separately]', function () {
            var $switch = $(this);
            var on      = $switch.is(':checked');

            separateRow();

            ensureDraft().done(function (id) {
                ask('tssg_mail_draft_separately', { id: id, on: on ? 1 : 0 })
                    .done(function () { saidSaved(); heard(); refreshLines(); })
                    .fail(function (res) {
                        $switch.prop('checked', !on);
                        separateRow();
                        sayError(messageOf(res, 'The switch could not be changed. Try again.'));
                    });
            });
        });

        // Who To names decides whether Send separately is offered
        $sheet.on('change', FORM + ' #tssg-mail-to', separateRow);

        $sheet.on('change', FORM + ' [data-mail-promotional] [data-field="promotional"]', promoteLine);

        // The Client picker: the send's picker of clients, which sends
        // nothing; what it took lands in To. It is told whether the
        // email is marked This is promotional, where its switch This
        // is a marketing email starts, from a mailbox or as the
        // business alike (decision 189).
        $sheet.on('click', '[data-mail-picker]', function () {
            if (!window.TSSGSend || !window.TSSGSend.pick) return;

            var mine  = current;
            var $form = mine.$form;

            window.TSSGSend.pick({
                kind:    'mail.bulk',
                title:   'Client picker',
                options: {
                    marketing: $form.find('[data-mail-promotional] [data-field="promotional"]').is(':checked') ? 1 : '',
                },
            }).done(function (picked) {
                if (picked && mine === current) addClients(picked);
            });
        });

        $sheet.on('click', '[data-mail-next]', function () { goOn($(this)); });

        $sheet.on('click', '[data-mail-send]', function () { send('', $(this)); });

        $sheet.on('click', '[data-mail-schedule-open]', function () { scheduling(true); });
        $sheet.on('click', '[data-mail-schedule-cancel]', function () { scheduling(false); });

        $sheet.on('click', '[data-mail-schedule-send]', function () {
            var day  = String(current.$form.find('[data-mail-day]').val() || '');
            var time = String(current.$form.find('[data-mail-time]').val() || '');

            if (!day || !time) {
                sayError('Pick a day and a time to send it.');
                return;
            }

            if (new Date(day + 'T' + time) <= new Date()) {
                sayError('Pick a time later than now.');
                return;
            }

            send(day + ' ' + time, $(this));
        });

        $sheet.on('click', '[data-mail-discard]', discard);

        // An email that waits for its time, or failed, is a draft
        // again on Edit, and a failed one is tried again on Send again.
        $sheet.on('click', '[data-mail-edit]', function () {
            var id = current.id;

            ask('tssg_mail_undo', { id: id }).done(function (data) {
                if (!data.undone) window.TSSGToast.show({ message: data.message || 'This email has already left.' });
                load({ id: id });
            }).fail(function (res) {
                sayError(messageOf(res, 'The email could not be changed. Try again.'));
            });
        });

        $sheet.on('click', '[data-mail-retry]', function () {
            var id     = current.id;
            var thread = current.$form.attr('data-mail-thread');

            ask('tssg_mail_retry', { id: id }).done(function (data) {
                closeDone();

                window.TSSGToast.show({ message: data.message || 'Sent.', wrap: true });
                trigger(data.sent ? 'tssg:mail:sent' : 'tssg:mail:draft', id, thread);
            }).fail(function (res) {
                window.TSSGToast.show({ message: messageOf(res, 'The email could not be sent.'), wrap: true });
            });
        });

        $sheet.on('click', '[data-mail-replies-open]', function () {
            var $button = $(this);
            var $list   = current.$form.find('[data-mail-replies-list]');

            if (!$list.prop('hidden')) {
                $list.prop('hidden', true);
                $button.attr('aria-expanded', 'false');
                return;
            }

            ask('tssg_mail_replies', {}).done(function (data) {
                var replies = data.replies || [];

                $list.empty();

                if (!replies.length) {
                    $list.append($('<p class="field-hint"></p>').text('No saved replies yet. A notifier in the Saved reply category is one.'));
                }

                $.each(replies, function (i, reply) {
                    $list.append($('<button type="button" role="menuitem" class="tssg-mail-compose__reply"></button>').attr('data-mail-reply', reply.id).text(reply.title));
                });

                $list.prop('hidden', false);
                $button.attr('aria-expanded', 'true');
            });
        });

        $sheet.on('click', '[data-mail-reply]', function () {
            var messageId = $(this).attr('data-mail-reply');

            ensureDraft().then(function (id) {
                return window.TSSGSave.whenIdle().then(function () {
                    return ask('tssg_mail_reply_insert', { id: id, message_id: messageId });
                });
            }).done(function (data) {
                load({ id: (data.email || {}).id || current.id });
            }).fail(function (res) {
                sayError(messageOf(res, 'The saved reply could not be put in. Try again.'));
            });
        });

        $sheet.on('change', '[data-mail-nudge-days]', function () {
            var days = Number($(this).val()) || 0;

            ensureDraft().then(function (id) {
                return ask('tssg_mail_nudge', { item_id: id, days: days });
            }).fail(function (res) {
                sayError(messageOf(res, 'The nudge could not be kept. Try again.'));
            });
        });

        // Closing keeps the draft: its saves go, and the page hears.
        $sheet.on('tssg:sheet:close', settle);

        // Which sheet is on top, and the modal drawn again while it is
        $(document).on('tssg:sheet:open', '[data-sheet]', sheetOpened);
        $(document).on('tssg:sheet:close', '[data-sheet]', sheetClosed);
        $sheet.on('tssg:sheet:filled', function () {
            if (onTop()) composing();
        });

        // The bar moves with a keyboard and with what the panel holds
        $sheet.on('tssg:sheet:fit', head);
        if (window.ResizeObserver) new window.ResizeObserver(head).observe($sheet.children('[data-sheet-panel]')[0]);
    }

    $(bind);

    window.TSSGMail = window.TSSGMail || {};
    window.TSSGMail.compose = compose;
    window.TSSGMail.lend    = lend;

    // The AI presses (mail-assist.js) write into the draft on the
    // modal, so they ask for its row the way a file picked before the
    // first keystroke does. A send's email step has no row: 0.
    window.TSSGMail.draft = function () {
        if (!current.$form.length || current.done) return $.Deferred().resolve(0).promise();

        return ensureDraft().then(function (id) {
            return window.TSSGSave.whenIdle().then(function () { return id; });
        });
    };

}(window, jQuery));

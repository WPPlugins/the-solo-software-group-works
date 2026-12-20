// assets/js/admin/send.js
// Copyright (c) 2026 The Solo Software Group

/**
 * One way to send (MAIL.md, Part 25) and TSSGSend.start(), which
 * every Send opens: Send Notifier on a record, a campaign, the two
 * requests, and the email modal's Next on an email sent as the
 * business, whose clients come fixed from its To.
 *
 * start() asks the send (tssg_send_start) and walks the person
 * through its steps on the page Send was pressed on, each in a sheet
 * the admin layout drew empty (x-tssg.send-flow): the box (Email,
 * Text or Both, skipped with one channel), the picker for a list, the
 * email step in the email modal's own window (TSSGMail.lend()), the
 * text step in the text modal, then the confirm. A step for a channel
 * that was not picked is skipped.
 *
 * What the person changes is kept as typed (tssg_send_keep, through
 * TSSGSave like any field), so a send closed half-written opens again
 * as it was left; Start over (tssg_send_forget) brings back what it
 * began with. The confirm (tssg_send_confirm) answers who gets what
 * and a token that fixes them; the offer (tssg_send_switch) changes
 * the token's people, and Send (tssg_send_go) names the token, never
 * a list.
 *
 * One sheet hands over to the next only once the first is gone, its
 * history entry included: a sheet that is an overlay steps back as
 * it closes, and the next opens after that step lands, so the phone's
 * Back closes the step that shows and nothing else.
 *
 * Two callers walk part of it. TSSGSend.pick() opens the picker alone
 * and sends nothing: its button takes the picks back to the caller,
 * the email modal's Client picker, which stays open under it. A send
 * started with picked fixes its people and keeps its words where the
 * caller wrote them, so it opens on the confirm (the email modal's
 * Next, sent as the business: Mail\Copies).
 *
 * The picker is one component for every send to a list (MAIL.md,
 * decisions 184, 185 and 187): the search with Filters beside it,
 * the filters set as chips, one Select all with how many are
 * picked, a list that fills as it nears its end (IntersectionObserver
 * inside the list's own scroll, as the Clients list fills), and the
 * press across the foot, whose words say how many it takes. Select
 * all picks every match, on pages not yet drawn too, and a row
 * unticked after it is kept as an exception, so the server is posted
 * the filters, all and except, never a list it did not draw. Filters
 * opens its own sheet over the picker (tssg-send-filters): the
 * dropdowns there apply only on Show, which says how many they show,
 * and its X leaves the list as it was. A kind may add the switch This
 * is a marketing email (the email modal's), which narrows the list on
 * the server and rides each request as marketing.
 *
 * Handles:
 *   - the box, the picker (the search, the marketing switch, Filters
 *     and its sheet, the chips, Select all, the ticks, the list's
 *     next page), the two steps (Change, the pictures' Remove, Start
 *     over, Next), the confirm (the offer, Send, Schedule)
 *
 * Events, triggered on document:
 *   tssg:send:done  {kind, result}  the send went
 *
 * Public API (window.TSSGSend):
 *   start({kind, subject: {model, id}, options, picked})  answers a
 *       promise settled when the send is done ({sent: true, result})
 *       or closed ({sent: false}); picked, a list of the audience's
 *       ids, skips the picker and the writing steps
 *   pick({kind, title, options})  the picker alone, over the page as
 *       it is; answers a promise of the picks ({ids, all, except,
 *       filters, total, marketing}), or null where it was closed;
 *       marketing is the picker's switch, or null where it has none
 *
 * Requires: jQuery, TSSGAjax, TSSGSave, TSSGSheet, TSSGToast, TSSGModal,
 *           TSSGMail
 */

(function (window, $) {
    'use strict';

    var SHEETS = {
        box:     'tssg-send-box',
        picker:  'tssg-send-picker',
        filters: 'tssg-send-filters',
        email:   'tssg-mail-compose',
        text:    'tssg-text-compose',
        confirm: 'tssg-send-confirm',
    };

    var TITLES = {
        picker:  'Pick who',
        email:   'Email',
        text:    'Text',
        confirm: 'Look it over',
    };

    var STEP     = '[data-send-step]';
    var SAVED_MS = 1600;
    var TYPE_MS  = 300;
    var COUNT_MS = 150;

    // How far under the list's visible end its next page is asked for.
    var AHEAD_PX = 240;

    // The send being walked, or null. moving is true while a step is
    // put away for the next, so its close is no person's close.
    var flow   = null;
    var moving = false;

    var savedTimer  = null;
    var filterTimer = null;
    var countTimer  = null;
    var countSeq    = 0;

    // The picker's watch on the end of its list, while it is drawn.
    var observer = null;

    // -- Requests

    function target() {
        return {
            kind:          flow.kind,
            subject_model: flow.subject.model || '',
            subject_id:    flow.subject.id || 0,
            options:       flow.options,
        };
    }

    function post(action, payload) {
        var answer = $.Deferred();

        window.TSSGAjax.post(action, payload, { silentFail: true })
            .done(function (data) { answer.resolve(data || {}); })
            .fail(function (res) { answer.reject(res); });

        return answer.promise();
    }

    function ask(action, payload) {
        return post(action, $.extend(target(), payload || {}));
    }

    function messageOf(res, fallback) {
        return window.TSSGAjax.message(res, fallback);
    }

    function say($root, text) {
        $root.find('[data-send-error]').first().text(text || '').prop('hidden', !text);
    }

    // -- Opening

    function start(options) {
        var answer  = $.Deferred();
        var subject = (options && options.subject) || {};

        options = options || {};

        if (flow) end(false);

        // A send opened from the email modal (its Next, sent as the
        // business) waits for the modal to go, its history step
        // included.
        away('email', function () { begin(options, subject, answer, ''); });

        return answer.promise();
    }

    // The picker alone, over whatever is open: the email modal stays.
    function pick(options) {
        var answer = $.Deferred();

        options = options || {};

        if (flow) end(false);

        begin(options, {}, answer, 'pick');

        return answer.promise();
    }

    function begin(options, subject, answer, mode) {
        var given = Array.isArray(options.picked) ? $.map(options.picked, function (id) { return Number(id) || null; }) : null;

        window.TSSGAjax.post('tssg_send_start', {
            kind:          options.kind || '',
            subject_model: subject.model || '',
            subject_id:    subject.id || 0,
            options:       options.options || {},
            pick:          mode === 'pick' ? 1 : '',
        }, { silentFail: true }).done(function (data) {
            flow = {
                kind:     data.kind,
                label:    data.label,
                subject:  subject,
                options:  data.options || {},
                can:      data.channels.can,
                channels: data.channels.start.slice(),
                list:     data.list,
                data:     data,
                content:  data.content,
                kept:     !!data.kept,
                mode:     mode,
                given:    given !== null,
                title:    options.title || TITLES.picker,
                picked:   given !== null
                    ? { ids: given, all: false, except: [], total: given.length, firstMatch: given[0] || 0 }
                    : { ids: [], all: false, except: [], total: 0, firstMatch: 0 },
                filters:   {},
                marketing: null,
                page:      1,
                more:      false,
                loading:   false,
                seq:       0,
                token:     '',
                step:     '',
                answer:   answer,
            };

            if (mode === 'pick' && !flow.list) {
                end(false);
                return;
            }

            next('');
        }).fail(function (res) {
            alertOf(messageOf(res, 'This send could not be opened. Try again.'));
            answer.resolve(mode === 'pick' ? null : { sent: false });
        });
    }

    function alertOf(text) {
        if (window.TSSGModal && window.TSSGModal.alert) {
            window.TSSGModal.alert({ title: 'Send', message: text });
        }
    }

    function has(channel) {
        return flow.channels.indexOf(channel) !== -1;
    }

    // The steps of the send being walked. Its picker alone where it
    // was opened to pick; with its people given, no picker and no
    // writing step, since the caller wrote the words.
    function steps() {
        var list = [];

        if (flow.mode === 'pick') return ['picker'];

        if (flow.can.length > 1) list.push('box');
        if (flow.list && !flow.given) list.push('picker');
        if (has('email') && flow.data.email && !flow.given) list.push('email');
        if (has('text') && flow.data.text && !flow.given) list.push('text');
        list.push('confirm');

        return list;
    }

    function next(from) {
        var list = steps();

        go(list[from ? list.indexOf(from) + 1 : 0]);
    }

    // The step before, where there is one.
    function back(from) {
        var list = steps();
        var at   = list.indexOf(from);

        if (at < 1) return false;

        go(list[at - 1]);

        return true;
    }

    // The step that shows is put away, its history step landed, and
    // then the next is drawn.
    function go(step) {
        var was = flow.step;

        away(was, function () {
            if (!flow) return;
            flow.step = step;
            ({ box: box, picker: picker, email: email, text: text, confirm: confirm })[step]();
        });
    }

    function handle(step) {
        var el = document.getElementById(SHEETS[step]);

        return el ? window.TSSGSheet.bind(el) : null;
    }

    function away(step, then) {
        var sheet = step ? handle(step) : null;

        if (!sheet || !sheet.isOpen()) {
            then();
            return;
        }

        var overlay = !sheet.isDocked();
        var done    = false;
        var once    = function () {
            if (done) return;
            done = true;
            $(window).off('popstate', once);
            window.setTimeout(then, 0);
        };

        if (overlay) {
            $(window).on('popstate', once);
            window.setTimeout(once, 600);
        }

        moving = true;
        sheet.close();
        moving = false;

        if (!overlay) once();
    }

    function show(step, html, title) {
        var id = SHEETS[step];

        window.TSSGSheet.fill(id, html);
        window.TSSGSheet.title(id, title);
        window.TSSGSheet.open(id);
    }

    // The flow ends: done, or closed by the person, whose kept edits
    // stay where they were saved. A pick answers its picks, or null.
    function end(sent, result) {
        var was = flow;

        if (!was) return;

        flow = null;
        unwatch();

        // The filters stand over the picker, and go with it
        var filters = document.getElementById(SHEETS.filters);

        if (filters && window.TSSGSheet.isOpen(SHEETS.filters)) {
            moving = true;
            window.TSSGSheet.bind(filters).close();
            moving = false;
        }

        if (was.step) {
            var sheet = handle(was.step);

            if (sheet && sheet.isOpen()) {
                moving = true;
                sheet.close();
                moving = false;
            }
        }

        if (was.mode === 'pick') {
            was.answer.resolve(sent ? result : null);
            return;
        }

        was.answer.resolve(sent ? { sent: true, result: result } : { sent: false });
    }

    // -- The box

    function box() {
        show('box', flow.data.box, flow.label);
    }

    // -- The picker

    function pickerEl() {
        return $('#' + SHEETS.picker).find('[data-send-picker]');
    }

    function filtersEl() {
        return $('#' + SHEETS.filters).find('[data-send-filters]');
    }

    function picker() {
        var $sheet = $('#' + SHEETS.picker);

        // A new send draws its own list and its filters; Back to the
        // picker keeps the list and the ticks as they were.
        if (!flow.drawn || !$sheet.find('[data-send-picker]').length) {
            show('picker', flow.data.picker, flow.title);
            window.TSSGSheet.fill(SHEETS.filters, flow.data.filters || '');
            flow.drawn = true;

            var $switch = $sheet.find('[data-send-marketing]');

            flow.marketing = $switch.length ? $switch.is(':checked') : null;
            watch();
            reload();
        } else {
            window.TSSGSheet.open(SHEETS.picker);
        }

        counted();
    }

    // The list from its first page: the filters changed, or the
    // marketing switch did.
    function reload() {
        flow.page = 1;
        flow.more = false;
        load(true);
    }

    function load(fresh) {
        var $picker = pickerEl();
        var $rows   = $picker.find('[data-send-rows]');
        var seq     = ++flow.seq;

        flow.loading = true;
        $rows.attr('aria-busy', 'true');
        $picker.find('[data-send-loading]').prop('hidden', fresh);

        ask('tssg_send_people', {
            filters:   flow.filters,
            page:      flow.page,
            marketing: flow.marketing ? 1 : '',
        }).done(function (data) {
            // An answer a later request overtook is dropped
            if (!flow || seq !== flow.seq) return;

            flow.loading      = false;
            flow.more         = !!data.more;
            flow.picked.total = Number(data.total) || 0;

            if (fresh) {
                $rows.html(data.html);
                $picker.find('[data-send-scroll]').scrollTop(0);
                flow.picked.firstMatch = (data.ids || [])[0] || 0;
            } else {
                $rows.append(data.html);
            }

            $rows.removeAttr('aria-busy');
            $picker.find('[data-send-loading]').prop('hidden', true);
            $picker.find('[data-send-total]').text(flow.picked.total);

            ticks();
            counted();

            // The observer speaks only when the end moves into view, so
            // a page that leaves it in view asks for the next here
            if (flow.more && endInView()) more();
        }).fail(function (res) {
            if (!flow || seq !== flow.seq) return;

            flow.loading = false;
            if (!fresh) flow.page -= 1;
            $rows.removeAttr('aria-busy');
            $picker.find('[data-send-loading]').prop('hidden', true);
            say($picker, messageOf(res, 'The list could not be read. Try again.'));
        });
    }

    function more() {
        if (!flow || !flow.more || flow.loading) return;

        flow.page += 1;
        load(false);
    }

    // The list fills as its end comes near: the mark under the rows is
    // watched inside the list's own scroll, which is what moves.
    function watch() {
        var $picker = pickerEl();
        var root    = $picker.find('[data-send-scroll]')[0];
        var mark    = $picker.find('[data-send-sentinel]')[0];

        unwatch();

        if (!root || !mark || !('IntersectionObserver' in window)) return;

        observer = new window.IntersectionObserver(function (entries) {
            if (entries[0] && entries[0].isIntersecting) more();
        }, { root: root, rootMargin: '0px 0px ' + AHEAD_PX + 'px 0px' });

        observer.observe(mark);
    }

    function unwatch() {
        if (observer) observer.disconnect();
        observer = null;
    }

    function endInView() {
        var $picker = pickerEl();
        var root    = $picker.find('[data-send-scroll]')[0];
        var mark    = $picker.find('[data-send-sentinel]')[0];

        if (!root || !mark || !root.clientHeight) return false;

        return mark.getBoundingClientRect().top <= root.getBoundingClientRect().bottom + AHEAD_PX;
    }

    // -- What is picked

    function isPicked(id) {
        var picked = flow.picked;

        return picked.all ? picked.except.indexOf(id) === -1 : picked.ids.indexOf(id) !== -1;
    }

    function pickedCount() {
        var picked = flow.picked;

        return picked.all ? Math.max(0, picked.total - picked.except.length) : picked.ids.length;
    }

    // Each drawn row's check as the picks stand.
    function ticks() {
        pickerEl().find('[data-send-tick]').each(function () {
            $(this).prop('checked', isPicked(Number(this.value)));
        });
    }

    // The bar, Select all and the press say how many are picked; the
    // steps after say who the send is to.
    function counted() {
        var $picker = pickerEl();
        var picked  = flow.picked;
        var count   = pickedCount();
        var whole   = picked.all && picked.except.length === 0 && count > 0;
        var some    = count + ' ' + (count === 1
            ? ($picker.attr('data-send-one') || 'person')
            : ($picker.attr('data-send-plural') || 'people'));

        $picker.find('[data-send-count]').text(
            count === 0 ? 'None picked' : (whole ? 'All ' + count + ' picked' : count + ' picked')
        );
        $picker.find('[data-send-all]').prop('checked', whole).prop('indeterminate', count > 0 && !whole);
        $picker.find('[data-send-next]').text(count === 0
            ? ($picker.attr('data-send-none') || 'Next')
            : String($picker.attr('data-send-some') || '%s').replace('%s', some));

        flow.toLine = some;
    }

    // -- Filters

    // One control's value into a set of filters: a word, or a date
    // range's from or to.
    function setFilter(into, $input) {
        var name = $input.attr('data-send-filter');
        var part = $input.attr('data-send-part');
        var val  = String($input.val() || '').trim();

        if (part) {
            var range = $.extend({}, into[name] || {});

            if (val) range[part] = val; else delete range[part];
            if ($.isEmptyObject(range)) delete into[name]; else into[name] = range;
            return;
        }

        if (val) into[name] = val; else delete into[name];
    }

    function searchName() {
        return pickerEl().find('[data-send-filter]').first().attr('data-send-filter') || '';
    }

    // What the sheet's controls say, with the search as typed.
    function sheetFilters() {
        var draft = {};

        pickerEl().find('[data-send-filter]').each(function () { setFilter(draft, $(this)); });
        filtersEl().find('[data-send-filter]').each(function () { setFilter(draft, $(this)); });

        return draft;
    }

    // The sheet opens on the filters as they apply, never on what an
    // earlier visit left unapplied: nothing applies until Show.
    function filtersOpen() {
        filtersEl().find('[data-send-filter]').each(function () {
            var $input = $(this);
            var part   = $input.attr('data-send-part');
            var value  = flow.filters[$input.attr('data-send-filter')];

            $input.val(part ? ((value || {})[part] || '') : (typeof value === 'string' ? value : ''));
        });

        window.TSSGSheet.open(SHEETS.filters);
        filtersCount();
    }

    // Show 38 clients: how many the sheet's filters would show, asked
    // again as they change.
    function filtersCount() {
        var seq = ++countSeq;

        window.clearTimeout(countTimer);
        countTimer = window.setTimeout(function () {
            if (!flow) return;

            ask('tssg_send_people', {
                filters:   sheetFilters(),
                count:     1,
                marketing: flow.marketing ? 1 : '',
            }).done(function (data) {
                if (!flow || seq !== countSeq) return;

                var $picker = pickerEl();
                var total   = Number(data.total) || 0;
                var words   = total === 1
                    ? ($picker.attr('data-send-one') || 'person')
                    : ($picker.attr('data-send-plural') || 'people');

                filtersEl().find('[data-send-filters-apply]').text('Show ' + total + ' ' + words);
            });
        }, COUNT_MS);
    }

    function filtersApply() {
        var draft  = {};
        var search = searchName();

        filtersEl().find('[data-send-filter]').each(function () { setFilter(draft, $(this)); });

        if (search && flow.filters[search]) draft[search] = flow.filters[search];

        flow.filters       = draft;
        flow.picked.except = [];
        window.TSSGSheet.close(SHEETS.filters);
        chips();
        reload();
    }

    // The filters that apply past the search, as chips under it, each
    // with its X, and how many on Filters.
    function chips() {
        var $picker = pickerEl();
        var $chips  = $picker.find('[data-send-chips]').empty();
        var search  = searchName();
        var set     = 0;

        $.each(flow.filters, function (name, value) {
            if (name === search) return;

            var $control = filtersEl().find('[data-send-filter]').filter(function () {
                return $(this).attr('data-send-filter') === name;
            });

            if (!$control.length) return;

            var label = $control.first().attr('data-send-label') || name;
            var words = typeof value === 'string'
                ? String($control.find('option').filter(function () { return this.value === value; }).first().text() || value).trim()
                : (value.from && value.to ? value.from + ' to ' + value.to : (value.from ? 'from ' + value.from : 'to ' + value.to));

            $('<li class="tssg-send-chip"></li>').append(
                $('<button type="button" class="tssg-send-chip__press"></button>')
                    .attr('data-send-chip', name)
                    .attr('aria-label', 'Remove the filter ' + label + ': ' + words)
                    .append($('<span class="tssg-send-chip__words"></span>').text(label + ': ' + words))
                    .append('<span class="tssg-send-chip__x" aria-hidden="true"></span>')
            ).appendTo($chips);

            set++;
        });

        $chips.prop('hidden', set === 0);
        $picker.find('[data-send-filters-count]').text(set).prop('hidden', set === 0);
    }

    // -- The email and text steps

    function email() {
        var $sheet = window.TSSGMail && window.TSSGMail.lend
            ? window.TSSGMail.lend(flow.data.email, flow.label + ': email')
            : $();
        var $form  = $sheet.find('[data-send-step="email"]');

        if (!$form.length) {
            alertOf('The email could not be opened here. Reload the page and try again.');
            end(false);
            return;
        }

        $form.data('editorParams', $.extend({}, $form.data('editorParams') || {}, { first: firstPerson() }));
        stepReady($form);
    }

    function text() {
        show('text', flow.data.text, flow.label + ': text');
        stepReady($('#' + SHEETS.text).find('[data-send-step="text"]'));
        $(document).trigger('tssg:components-loaded');
    }

    function stepReady($form) {
        $form.find('[data-send-over]').prop('hidden', !flow.kept);

        if (flow.list) $form.find('[data-send-to]').text(flow.toLine || '');
    }

    function firstPerson() {
        if (!flow.list) return 0;

        return flow.picked.all ? (flow.picked.firstMatch || 0) : (flow.picked.ids[0] || 0);
    }

    // What the step's fields hold now, into what Send will post.
    function read($form) {
        $form.find('[data-field]').each(function () {
            flow.content[$(this).data('field')] = window.TSSGSave.getFieldValue($(this));
        });
    }

    function saved($field) {
        var $saved = $field.closest(STEP).find('[data-send-saved]');

        window.clearTimeout(savedTimer);
        $saved.addClass('is-visible');
        savedTimer = window.setTimeout(function () { $saved.removeClass('is-visible'); }, SAVED_MS);
    }

    function keepNow(field, value) {
        flow.content[field] = value;
        flow.kept           = true;

        return ask('tssg_send_keep', { field: field, value: value });
    }

    function startOver($button) {
        window.TSSGAjax.confirmThen({
            title:        'Start over',
            message:      'What was changed goes, and the send opens as it began.',
            confirmLabel: 'Start over',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            window.TSSGSave.whenIdle().always(function () {
                ask('tssg_send_forget').done(function (data) {
                    if (!flow) return;

                    flow.content    = data.content;
                    flow.kept       = false;
                    flow.data.email = data.email;
                    flow.data.text  = data.text;

                    if (flow.step === 'email') email();
                    if (flow.step === 'text') text();
                }).fail(function (res) {
                    say($button.closest(STEP), messageOf(res, 'It could not start over. Try again.'));
                });
            });
        });
    }

    function leaveStep($button, step) {
        var $form = $button.closest(STEP);

        window.TSSGAjax.withBusy($button, 'Saving...', function () {
            return window.TSSGSave.whenIdle();
        }).always(function () {
            if (!flow) return;
            read($form);
            next(step);
        });
    }

    // -- The confirm

    function confirm() {
        var payload = { channels: flow.channels };

        if (flow.list) {
            payload.filters   = flow.filters;
            payload.all       = flow.picked.all ? 1 : 0;
            payload.ids       = flow.picked.all ? [] : flow.picked.ids;
            payload.except    = flow.picked.all ? flow.picked.except : [];
            payload.marketing = flow.marketing ? 1 : '';
        }

        ask('tssg_send_confirm', payload).done(function (data) {
            if (!flow) return;

            flow.token = data.token;
            show('confirm', data.html, TITLES.confirm);
        }).fail(function (res) {
            alertOf(messageOf(res, 'The send could not be looked over. Try again.'));
            if (flow && !back('confirm')) end(false);
        });
    }

    function sendIt($button, day, time) {
        var $confirm = $button.closest('[data-send-confirm]');
        var payload  = {
            token:          flow.token,
            subject:        flow.content.subject || '',
            body_html:      flow.content.body_html || '',
            body_text:      flow.content.body_text || '',
            media_file_ids: flow.content.media_file_ids || [],
            mailbox_id:     flow.content.mailbox_id || 0,
            day:            day || '',
            time:           time || '',
        };

        say($confirm, '');

        window.TSSGAjax.withBusy($button, day ? 'Scheduling...' : 'Sending...', function () {
            return post('tssg_send_go', payload);
        }).done(function (result) {
            var kind = flow ? flow.kind : '';

            end(true, result);

            if (window.TSSGToast) window.TSSGToast.show({ message: result.message || 'Sent.', wrap: true });

            $(document).trigger('tssg:send:done', [{ kind: kind, result: result }]);
        }).fail(function (res) {
            say($confirm, messageOf(res, 'The send failed. Try again.'));
        });
    }

    // -- Wiring

    function bind() {
        window.TSSGSave.bindSaveListeners({
            selector:   STEP + ' [data-field]',
            ajaxAction: 'tssg_send_keep',
            serial:     'send-keep',

            buildPayload: function ($field) {
                if (flow) flow.kept = true;

                return $.extend(flow ? target() : {}, {
                    field: $field.data('field'),
                    value: window.TSSGSave.getFieldValue($field),
                });
            },

            getFieldKey: function ($field) {
                return 'send_' + $field.data('field');
            },
        });

        $(document).on('tssg:field-saved', function (e, data) {
            if (data && data.$field && data.$field.closest(STEP).length) saved(data.$field);
        });

        // A step closed by the person ends the send.
        $(document).on('tssg:sheet:close', '[data-send-sheet], [data-mail-compose-sheet]', function () {
            if (moving || !flow || !flow.step || this.id !== SHEETS[flow.step]) return;
            end(false);
        });

        var $doc = $(document);

        // The box
        $doc.on('click', '[data-send-box] [data-send-next]', function () {
            var value = $(this).closest('[data-send-box]').find('[data-send-channel]:checked').val() || 'email';

            flow.channels = value === 'both' ? ['email', 'text'] : [value];
            next('box');
        });

        // The picker
        $doc.on('input', '[data-send-picker] [data-send-filter]', function () {
            var $input = $(this);

            window.clearTimeout(filterTimer);
            filterTimer = window.setTimeout(function () {
                if (!flow) return;
                setFilter(flow.filters, $input);
                flow.picked.except = [];
                reload();
            }, TYPE_MS);
        });

        $doc.on('change', '[data-send-picker] [data-send-marketing]', function () {
            if (!flow) return;
            flow.marketing     = this.checked;
            flow.picked.except = [];
            reload();
        });

        // Select all picks every match, or, with every match picked,
        // nobody; from some picked it picks them all
        $doc.on('change', '[data-send-picker] [data-send-all]', function () {
            var picked = flow.picked;
            var whole  = picked.all && picked.except.length === 0;

            picked.all    = !whole;
            picked.ids    = [];
            picked.except = [];

            say(pickerEl(), '');
            ticks();
            counted();
        });

        $doc.on('change', '[data-send-picker] [data-send-tick]', function () {
            var picked = flow.picked;
            var id     = Number(this.value);
            var list   = picked.all ? picked.except : picked.ids;
            var at     = list.indexOf(id);
            var keep   = picked.all ? !this.checked : this.checked;

            if (keep && at === -1) list.push(id);
            if (!keep && at !== -1) list.splice(at, 1);

            // Every match unticked one by one is nobody picked
            if (picked.all && picked.except.length >= picked.total) {
                picked.all    = false;
                picked.except = [];
            }

            say(pickerEl(), '');
            counted();
        });

        $doc.on('click', '[data-send-picker] [data-send-filters-open]', function () {
            if (flow) filtersOpen();
        });

        $doc.on('click', '[data-send-picker] [data-send-chip]', function () {
            if (!flow) return;
            delete flow.filters[$(this).attr('data-send-chip')];
            flow.picked.except = [];
            chips();
            reload();
        });

        // The filters sheet: nothing applies until Show
        $doc.on('change', '[data-send-filters] [data-send-filter]', function () {
            if (flow) filtersCount();
        });

        $doc.on('click', '[data-send-filters] [data-filter-clear]', function () {
            if (!flow) return;
            filtersEl().find('[data-send-filter]').val('');
            filtersCount();
        });

        $doc.on('click', '[data-send-filters] [data-send-filters-apply]', function () {
            if (flow) filtersApply();
        });

        $doc.on('click', '[data-send-picker] [data-send-next]', function () {
            var $picker = $(this).closest('[data-send-picker]');
            var count   = pickedCount();

            if (!count) {
                say($picker, flow.picked.all
                    ? 'Nobody matches these filters.'
                    : 'Pick at least one ' + ($picker.attr('data-send-one') || 'person') + '.');
                return;
            }

            say($picker, '');

            // Picked for the caller, the picks go back to it
            if (flow.mode === 'pick') {
                end(true, {
                    ids:       flow.picked.all ? [] : flow.picked.ids.slice(),
                    all:       flow.picked.all,
                    except:    flow.picked.all ? flow.picked.except.slice() : [],
                    filters:   $.extend(true, {}, flow.filters),
                    total:     count,
                    marketing: flow.marketing,
                });
                return;
            }

            next('picker');
        });

        // The two steps
        $doc.on('click', STEP + ' [data-send-next]', function () {
            leaveStep($(this), $(this).closest(STEP).attr('data-send-step'));
        });

        $doc.on('click', STEP + ' [data-send-over]', function () {
            startOver($(this));
        });

        $doc.on('click', STEP + ' [data-send-change]', function () {
            var $list = $(this).closest(STEP).find('[data-send-mailboxes]');
            var open  = $list.prop('hidden');

            $list.prop('hidden', !open);
            $(this).attr('aria-expanded', open ? 'true' : 'false');
        });

        $doc.on('change', STEP + ' [data-send-from]', function () {
            var $form  = $(this).closest(STEP);
            var id     = Number($(this).val()) || 0;
            var $pick  = $(this).closest('.tssg-choice');
            var label  = String($pick.find('.tssg-choice__label').first().text() || '').trim();
            var note   = String($pick.find('.tssg-choice__note').first().text() || '').trim();

            // A mailbox with a name has its address as its note; one
            // without is named by its address already. The business
            // leaves from the address the page was drawn with.
            var $address = $form.find('[data-send-from-address]');
            var address  = id
                ? (note.indexOf('@') > 0 && note !== label ? note : '')
                : String($address.attr('data-business') || '');

            // The server words both notes, since where a reply to the
            // business goes is a setting (EmailService::replyAddress()).
            var $note = $form.find('[data-send-from-note]');

            $form.find('[data-send-from-who]').text(id ? label : 'The business');
            $address.text(address).prop('hidden', address === '');
            $note.text(String($note.attr(id ? 'data-mailbox-note' : 'data-business-note') || ''));

            keepNow('mailbox_id', id).done(function () { saved($form.find('[data-field]').first()); });
        });

        $doc.on('click', STEP + ' [data-text-picture-remove]', function () {
            var $form = $(this).closest(STEP);

            $(this).closest('[data-text-picture]').remove();

            var ids = $form.find('[data-text-picture]').map(function () {
                return Number($(this).attr('data-text-picture'));
            }).get();

            keepNow('media_file_ids', ids).done(function () { saved($form.find('[data-field]').first()); });
        });

        // The confirm
        $doc.on('click', '[data-send-confirm] [data-send-switch]', function () {
            var $button = $(this);

            window.TSSGAjax.withBusy($button, 'Switching...', function () {
                return post('tssg_send_switch', { token: flow.token });
            }).done(function (data) {
                if (!flow) return;
                flow.token = data.token;
                window.TSSGSheet.fill(SHEETS.confirm, data.html);
            }).fail(function (res) {
                say($button.closest('[data-send-confirm]'), messageOf(res, 'It could not be switched. Try again.'));
            });
        });

        $doc.on('click', '[data-send-confirm] [data-send-go]', function () {
            sendIt($(this), '', '');
        });

        // Schedule opens the day and the time, and the foot's presses
        // become Schedule and Cancel until it is closed again
        // (MAIL.md, decision 163: an overlay's presses are its footer).
        function scheduling($confirm, on) {
            $confirm.find('[data-send-schedule]').prop('hidden', !on);
            $confirm.find('[data-send-go], [data-send-schedule-open]').prop('hidden', on);
            $confirm.find('[data-send-schedule-go], [data-send-schedule-cancel]').prop('hidden', !on);
            if (on) $confirm.find('[data-send-day]').trigger('focus');
        }

        $doc.on('click', '[data-send-confirm] [data-send-schedule-open]', function () {
            scheduling($(this).closest('[data-send-confirm]'), true);
        });

        $doc.on('click', '[data-send-confirm] [data-send-schedule-cancel]', function () {
            scheduling($(this).closest('[data-send-confirm]'), false);
        });

        $doc.on('click', '[data-send-confirm] [data-send-schedule-go]', function () {
            var $confirm = $(this).closest('[data-send-confirm]');
            var day      = String($confirm.find('[data-send-day]').val() || '');
            var time     = String($confirm.find('[data-send-time]').val() || '');

            if (!day || !time) {
                say($confirm, 'Pick a day and a time.');
                return;
            }

            sendIt($(this), day, time);
        });
    }

    $(function () {
        if (!document.getElementById(SHEETS.confirm) || !window.TSSGSave || !window.TSSGSheet) return;

        // The picker's list scrolls inside the sheet, so a swipe on it
        // scrolls and never closes the sheet: the sheet's first bind
        // says so, before anything opens it
        var pickerSheet = document.getElementById(SHEETS.picker);

        if (pickerSheet) window.TSSGSheet.bind(pickerSheet, { touchExclude: '[data-send-scroll]' });

        bind();
    });

    window.TSSGSend = { start: start, pick: pick };

})(window, jQuery);

// assets/js/admin/calendar.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGCalendar - the Calendar page and the dashboard widget.
 *
 * Each root (.tssg-calendar[data-calendar-root]) is wired by
 * delegation from itself: it stays put while its region, day panel
 * and sheet body are replaced underneath it.
 *
 *   [data-calendar-step]          load the day the step leads to
 *   [data-calendar-day]           widget: load that day; month, and
 *                                 the week's phone strip: load its
 *                                 agenda into the day panel
 *   [data-calendar-more]          append the agenda's next 14 days
 *   [data-calendar-group-option]  By time / By servicer, then reload
 *   [data-calendar-entry]         open the detail sheet
 *   [data-calendar-chip]          the day grid's "+N" list (native
 *                                 <details>): filled on first open
 *                                 from copies of the rows it stands
 *                                 for, one open at a time, closed by
 *                                 a tap elsewhere or Escape
 *   [data-calendar-sheet-body] a  a link out of the sheet replaces
 *                                 the sheet's history entry
 *   [data-calendar-menu-toggle]   show or hide the Show menu
 *   [data-calendar-pref]          view, scope, layers and the bell,
 *                                 saved through TSSGSave, one at a
 *                                 time
 *   [data-calendar-scope-pick]    the widget's "2 unassigned today":
 *                                 turn the scope pill to that scope,
 *                                 whose own save reloads the day
 *   [data-calendar-add]           a day's '+': open the add menu for
 *                                 that day, or close it
 *   [data-calendar-add-option]    Schedule visit and New meeting open
 *                                 their modals in place; New service
 *                                 is a link to the service page
 *
 * Ranges come from the tssg_calendar range route and are kept in
 * memory for 60 seconds, keyed view|date|part|group. A saved view,
 * scope or layer clears them, and so does a booking made from the
 * calendar: a visit scheduled or moved (calendar-visit.js), or a
 * meeting sent from a day. A range that answers after a clear is
 * not kept. A page handed back by the back/forward cache (Back from
 * a visit whose time was changed there) clears them and reads every
 * root again. Nothing is fetched ahead: on shared hosting every
 * request boots WordPress. Details are never cached.
 *
 * On the page the day rides the URL as &date=, rewritten with
 * replaceState so Back leaves the page rather than stepping days;
 * the current history.state is passed through, so an open overlay
 * keeps its entry. View and scope are prefs, never in the URL.
 *
 * The detail sheet is a TSSGModalSwipe overlay ('calendar-sheet'),
 * so Back, Escape, the scrim and a swipe down close it. Leaving the
 * page from inside it (its title, the client, a log) takes over the
 * sheet's history entry rather than stacking on it, so Back from the
 * record lands on the calendar and the next Back leaves it.
 *
 * The add menu is one per root, drawn only for a viewer who may add
 * something, and is not an overlay: it takes no history entry, a tap
 * outside or Escape closes it, and picking an option closes it
 * before the option's modal opens. New service carries the day as
 * its start date and the calendar day as its way back, so Done on
 * the service page lands on that day.
 *
 * Public API (window.TSSGCalendar):
 *   reload(rootEl)      fetch the root's current range again
 *   clearCache()        forget every cached range
 *   closeSheet(rootEl)  close the root's detail sheet if it is open;
 *                       returns a promise, resolved once the step back
 *                       over its history entry has landed
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModalSwipe, TSSGSave;
 *           TSSGVisitBooking and TSSGMeeting for the add menu's
 *           modals, when present
 */

(function (window, $) {
    'use strict';

    var ACTION    = 'tssg_calendar';
    var ROOT_SEL  = '.tssg-calendar[data-calendar-root]';
    var CACHE_MS  = 60000;
    var MINUTE_MS = 60000;

    // How long closeSheet() waits for its popstate before resolving
    // anyway, as TSSGFormModal's close() does.
    var BACK_WAIT_MS = 500;

    // Where the add menu stops being a bottom panel and hangs under
    // its '+'. WordPress's own breakpoint, as in calendar.css.
    var DESKTOP_MQ = '(min-width: 783px)';

    // Prefs that change what a range holds. 'remind' only saves.
    var RANGE_PREF = /^(view|scope|layer_[a-z]+)$/;

    var cache = {};

    // Bumped by clearCache(), so a range asked for before a clear is
    // not kept when it answers after it.
    var cacheGen = 0;

    // -- Cache

    function cacheKey(payload) {
        return [payload.view, payload.date, payload.part, payload.group].join('|');
    }

    function cached(key) {
        var hit = cache[key];
        if (!hit) return null;

        if (Date.now() - hit.at > CACHE_MS) {
            delete cache[key];
            return null;
        }
        return hit;
    }

    function clearCache() {
        cache = {};
        cacheGen++;
    }

    // -- Range loads

    // Only the newest load on a root lands: a second step while the
    // first is in flight supersedes it, whichever answers first.
    function nextSeq($root) {
        var seq = ($root.data('calendarSeq') || 0) + 1;
        $root.data('calendarSeq', seq);
        return seq;
    }

    function setBusy($root, busy) {
        $root.toggleClass('is-loading', busy);
        if (busy) {
            $root.attr('aria-busy', 'true');
        } else {
            $root.removeAttr('aria-busy');
        }
    }

    /**
     * params:
     *   view   overrides the root's view (the month's day panel)
     *   date   Y-m-d, default the root's
     *   part   '' | 'more' | 'day'
     *   fresh  skip the cache read
     *   focus  selector to refocus inside the root when the
     *          replaced markup took the focused element with it
     *   $more  the agenda button a 'more' load replaces
     *   reveal bring the month's day panel into view and focus its
     *          heading (a tapped day, not a regrouping)
     */
    function load($root, params) {
        params = params || {};

        var payload = {
            action_type: 'range',
            view:        params.view || $root.attr('data-calendar-view'),
            date:        params.date || $root.attr('data-calendar-date'),
            part:        params.part || '',
            group:       $root.attr('data-calendar-group') || 'time',
        };
        var key = cacheKey(payload);
        var seq = nextSeq($root);
        var gen = cacheGen;
        var hit = params.fresh ? null : cached(key);

        if (hit) {
            setBusy($root, false);
            apply($root, payload, hit.data, hit.at, params);
            return;
        }

        setBusy($root, true);

        window.TSSGAjax.post(ACTION, payload, { errorFallback: 'Could not load the calendar.' })
            .done(function (data) {
                var at = Date.now();

                // A range from before a booking cleared the cache can
                // still land if it is the newest load, but is never
                // kept, or a later step would show it again.
                if (gen === cacheGen) cache[key] = { at: at, data: data };

                if (seq === $root.data('calendarSeq')) {
                    apply($root, payload, data, at, params);
                }
            })
            .fail(function () {
                if (params.$more) params.$more.prop('disabled', false);
            })
            .always(function () {
                if (seq === $root.data('calendarSeq')) setBusy($root, false);
            });
    }

    function apply($root, payload, data, fetchedAt, params) {
        if (payload.part === 'more') {
            var $more = params.$more && $.contains(document.documentElement, params.$more[0])
                ? params.$more
                : $root.find('[data-calendar-more]').first();

            $more.replaceWith(data.html);
            anchorNowLines($root, fetchedAt);
            return;
        }

        if (payload.part === 'day') {
            $root.find('[data-calendar-day-panel]').html(data.html);
        } else {
            $root.find('[data-calendar-region]').html(data.html);
        }

        $root.attr('data-calendar-date', data.date);
        updateNav($root, data);
        anchorNowLines($root, fetchedAt);
        restoreFocus($root, params.focus);

        if (params.reveal) revealDayPanel($root);
    }

    /**
     * A tapped month day's agenda lands in the panel under the grid,
     * below the fold on a phone, where the panel is the only way from
     * the month to an item. Bring its heading into view when it is
     * not, and move focus to it so a screen reader announces the day.
     * The panel's scroll-margin-top clears the sticky header.
     */
    function revealDayPanel($root) {
        var $panel = $root.find('[data-calendar-day-panel]').first();
        var $label = $panel.find('.tssg-calendar-agenda__label').first();
        if (!$label.length) return;

        if ($label[0].getBoundingClientRect().top > window.innerHeight) {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            $panel[0].scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
        }

        $label.attr('tabindex', '-1');
        $label[0].focus({ preventScroll: true });
    }

    /**
     * The label and the prev / today / next steps. Page steps are
     * links (the no-script path), so their href follows the date;
     * the widget's are buttons inside its body, which the range html
     * has already redrawn.
     */
    function updateNav($root, data) {
        var url     = $root.attr('data-calendar-url') || '';
        var targets = { prev: data.prev, today: data.today, next: data.next };

        $root.find('[data-calendar-label]').text(data.label);

        $root.find('[data-calendar-step]').each(function () {
            var $step  = $(this);
            var target = targets[$step.attr('data-calendar-step')];
            if (!target) return;

            $step.attr('data-calendar-date', target);
            if (url && $step.is('a')) $step.attr('href', url + '&date=' + target);
        });

        if (url && window.history.replaceState) {
            window.history.replaceState(window.history.state, '', url + '&date=' + data.date);
        }
    }

    // A control inside the replaced markup loses focus with it; put
    // the keyboard back on its counterpart in the new markup.
    function restoreFocus($root, selector) {
        if (!selector) return;

        var active = document.activeElement;
        if (active && active !== document.body && $.contains(document.documentElement, active)) {
            return;
        }

        $root.find(selector).first().trigger('focus');
    }

    // The month reloads whole: its grid counts and its day panel
    // both follow the root's date.
    function reload(rootEl) {
        var $root = $(rootEl).closest(ROOT_SEL);
        if ($root.length) load($root, { fresh: true });
    }

    // -- Detail sheet

    function sheetFor($root) {
        var swipe = $root.data('calendarSheet');
        if (swipe) return swipe;

        var $sheet = $root.find('[data-calendar-sheet]').first();
        var $panel = $sheet.find('[data-calendar-sheet-panel]');
        var $body  = $sheet.find('[data-calendar-sheet-body]');

        swipe = window.TSSGModalSwipe.bind({
            id:           'calendar-sheet',
            modal:        $sheet,
            scrollable:   $panel,
            swipeTarget:  $panel,
            swipeClass:   'swipe-closing',
            // A signature drawn in the field actions panel is a long
            // vertical stroke; it must never swipe the sheet closed.
            touchExclude: '[data-signature-pad]',
            onClose: function () {
                var opener = $root.data('calendarOpener');

                $body.empty();
                $root.removeData('calendarOpener');

                // A day can carry the same row twice (the phone's hour
                // fold beside the grid), so the stand-in is the one
                // on screen.
                if (opener && $.contains(document.documentElement, opener.el)) {
                    opener.el.focus();
                } else if (opener) {
                    $root.find('[data-calendar-entry="' + opener.id + '"]')
                        .filter(':visible').first().trigger('focus');
                }
            },
        });

        $root.data('calendarSheet', swipe);
        return swipe;
    }

    // A move closes the sheet it was opened from before the range
    // reloads under it. The close steps back over the sheet's entry;
    // the promise waits for that popstate (or BACK_WAIT_MS), so an
    // overlay opened next does not push an entry the step would take.
    function closeSheet(rootEl) {
        var swipe = $(rootEl).closest(ROOT_SEL).data('calendarSheet');
        var step  = $.Deferred();

        if (!swipe || !swipe.isOpen()) return step.resolve().promise();

        var timer = 0;

        function landed() {
            window.removeEventListener('popstate', landed);
            window.clearTimeout(timer);
            step.resolve();
        }

        window.addEventListener('popstate', landed);
        timer = window.setTimeout(landed, BACK_WAIT_MS);
        swipe.close();

        return step.promise();
    }

    function openDetail($root, entryId, opener) {
        var swipe = sheetFor($root);
        var $body = $root.find('[data-calendar-sheet-body]').first();
        var seq   = ($root.data('calendarDetailSeq') || 0) + 1;

        $root.data('calendarDetailSeq', seq);
        $root.data('calendarOpener', { el: opener, id: entryId });

        $body.html('<p class="tssg-calendar-sheet__loading">Loading…</p>');
        swipe.open();

        window.TSSGAjax.post(ACTION, {
            action_type: 'detail',
            entry_id:    entryId,
        }, { silentFail: true })
            .done(function (data) {
                if (!current()) return;

                $body.html(data.html);
                $body.find('#tssg-calendar-sheet-title').trigger('focus');
            })
            .fail(function (res) {
                if (!current()) return;

                $body.empty().append(
                    $('<p class="tssg-calendar-sheet__error" role="alert"></p>')
                        .text(window.TSSGAjax.message(res, 'Could not open that item.'))
                );
                $root.find('[data-calendar-sheet] .tssg-calendar-sheet__close').trigger('focus');
            });

        // Answers for an item the viewer has since closed or swapped
        // for another are dropped.
        function current() {
            return swipe.isOpen() && seq === $root.data('calendarDetailSeq');
        }
    }

    /**
     * A plain click on a link in the sheet that leaves for another
     * admin page. The sheet pushed a history entry when it opened;
     * replacing it means the record page takes its place, and the
     * calendar under it is one Back away. A new tab, a call, a mail
     * or the map keep their own behaviour.
     */
    function leavesSheet(e, link) {
        if (!isPlainClick(e) || link.target === '_blank') return false;

        return !/^(tel|mailto|sms):/i.test(link.getAttribute('href') || '');
    }

    // -- Day grid chips

    // One chip's list open at a time. A click inside the sheet a
    // listed row opened leaves the list as it is, so closing the
    // sheet puts focus back on that row.
    function closeChips($root, keep) {
        $root.find('[data-calendar-chip][open]').each(function () {
            if (this !== keep) this.open = false;
        });
    }

    // A chip ships an empty list. On its first open it is filled with
    // copies (never the rows themselves, which the phone list still
    // shows) of the grid items it stands for: those carrying its index.
    function fillChip(chip) {
        var $list = $(chip).children('[data-calendar-chip-list]');
        if (!$list.length || $list.children().length) return;

        var index = chip.getAttribute('data-calendar-chip');

        $(chip).closest('[data-calendar-grid]')
            .find('.tssg-calendar-day__item.is-chipped')
            .filter(function () { return this.getAttribute('data-chip') === index; })
            .each(function () {
                $('<li>').append($(this).children().clone()).appendTo($list);
            });
    }

    // -- Show menu

    function bindMenu($root) {
        var $toggle = $root.find('[data-calendar-menu-toggle]').first();
        var $menu   = $root.find('[data-calendar-menu]').first();
        if (!$toggle.length || !$menu.length) return;

        function isOpen() {
            return !$menu.prop('hidden');
        }

        function setOpen(open) {
            $menu.prop('hidden', !open);
            $toggle.attr('aria-expanded', open ? 'true' : 'false');
        }

        $root.on('click', '[data-calendar-menu-toggle]', function (e) {
            e.preventDefault();
            setOpen(!isOpen());
        });

        window.TSSGDom.dismissOnOutside({
            within: [$menu[0], $toggle[0]],
            isOpen: isOpen,
            close: function () {
                var hadFocus = $.contains($menu[0], document.activeElement);

                setOpen(false);
                if (hadFocus) $toggle.trigger('focus');
            },
        });
    }

    /**
     * Redraw the Show button after a layer switch, as CalendarNav
     * draws it: 'Show · N off' and an aria-label naming the hidden
     * layers, or plain 'Show'. Only content layers count; Skipped and
     * completed carries no data-calendar-layer-label.
     */
    function updateShow($root) {
        var $toggle = $root.find('[data-calendar-menu-toggle]').first();
        if (!$toggle.length) return;

        var hidden = [];
        $root.find('[data-calendar-layer-label]').each(function () {
            var $item = $(this);
            if (!$item.find('input[type="checkbox"]').prop('checked')) {
                hidden.push($item.attr('data-calendar-layer-label'));
            }
        });

        $toggle.text(hidden.length ? 'Show · ' + hidden.length + ' off' : 'Show');
        $toggle.toggleClass('has-hidden', hidden.length > 0);

        if (hidden.length) {
            $toggle.attr('aria-label', 'Show. Hidden: ' + hidden.join(', '));
        } else {
            $toggle.removeAttr('aria-label');
        }
    }

    // -- Add to a day

    /**
     * The '+' on a day and the root's add menu. One menu serves every
     * '+' in the root: opening it for a day writes that day into the
     * menu's day line and into the New service link, as the service's
     * start date and as the &date= of the page it returns to.
     *
     * From 783px the menu hangs under its '+', right edges lined up,
     * placed through two custom properties the stylesheet reads only
     * there; below that it is docked to the foot of the screen.
     */
    function bindAdd($root) {
        var $menu = $root.find('[data-calendar-add-menu]').first();
        if (!$menu.length) return;

        var opener = null;
        var date   = '';

        function isOpen() {
            return !$menu.prop('hidden');
        }

        function items() {
            return $menu.find('[role="menuitem"]');
        }

        function open(btn) {
            var $btn = $(btn);
            var page = String($menu.attr('data-calendar-add-page') || '');

            if (opener && opener !== btn) $(opener).attr('aria-expanded', 'false');

            opener = btn;
            date   = String($btn.attr('data-calendar-add'));

            $menu.find('[data-calendar-add-day]')
                .text(String($btn.attr('aria-label') || '').replace(/^Add on\s+/, ''));

            $menu.find('[data-calendar-add-option="service"]').each(function () {
                this.href = $(this).attr('data-calendar-add-base')
                    + '&start_date=' + date
                    + '&return_to=' + encodeURIComponent(page + '&date=' + date);
            });

            $menu.prop('hidden', false);
            place($btn);
            $btn.attr('aria-expanded', 'true');
            items().first().trigger('focus');
        }

        function close(refocus) {
            if (!isOpen()) return;

            var btn = opener;

            $menu.prop('hidden', true);
            opener = null;
            if (!btn) return;

            $(btn).attr('aria-expanded', 'false');
            if (refocus && $.contains(document.documentElement, btn)) btn.focus();
        }

        // Measured from the root's padding edge, which the menu is
        // positioned against from 783px.
        function place($btn) {
            if (!window.matchMedia || !window.matchMedia(DESKTOP_MQ).matches) return;

            var root   = $root[0];
            var rootAt = $root.offset();
            var btnAt  = $btn.offset();
            var top    = btnAt.top - rootAt.top - root.clientTop + $btn.outerHeight() + 6;
            var left   = btnAt.left - rootAt.left - root.clientLeft + $btn.outerWidth() - $menu.outerWidth();

            $menu[0].style.setProperty('--cal-add-top', Math.round(top) + 'px');
            $menu[0].style.setProperty('--cal-add-left', Math.round(Math.max(0, left)) + 'px');
        }

        $root.on('click', '[data-calendar-add]', function (e) {
            e.preventDefault();

            if (isOpen() && opener === this) {
                close(true);
                return;
            }
            open(this);
        });

        // The service link navigates on its own; the two modals open
        // once the menu has handed focus back to the '+', so closing
        // them returns there.
        $root.on('click', '[data-calendar-add-option]', function (e) {
            var option = $(this).attr('data-calendar-add-option');
            var day    = date;

            if (option === 'service') {
                close(false);
                return;
            }

            e.preventDefault();
            close(true);

            if (option === 'visit' && window.TSSGVisitBooking) {
                window.TSSGVisitBooking.openSchedule({ date: day, root: $root[0] });
                return;
            }

            if (option === 'meeting' && window.TSSGMeeting) {
                window.TSSGMeeting.open({
                    date: day,
                    onSent: function () {
                        clearCache();
                        load($root, { fresh: true });
                    },
                });
            }
        });

        // Escape closes the menu and nothing beneath it; the arrows,
        // Home and End move between its items.
        $root.on('keydown', function (e) {
            if (!isOpen()) return;

            if (e.key === 'Escape') {
                var stack = window.TSSGOverlayStack;
                if (stack && typeof stack.markEscapeHandled === 'function') stack.markEscapeHandled(e);

                e.preventDefault();
                close(true);
                return;
            }

            if (!$.contains($menu[0], e.target)) return;

            var $items = items();
            var index  = $items.index(e.target);
            var moves  = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: $items.length - 1 };

            if (!(e.key in moves)) return;

            e.preventDefault();
            $items.eq((moves[e.key] + $items.length) % $items.length).trigger('focus');
        });

        // Every '+' counts as inside: its own click opens the menu
        // for its day, or closes it.
        window.TSSGDom.dismissOnOutside({
            within: [$menu[0], '[data-calendar-add]'],
            isOpen: isOpen,
            close: function () {
                close($.contains($menu[0], document.activeElement));
            },
        });
    }

    // -- Now line

    /**
     * The server places the line in site time; from then on the
     * page's own clock moves it, counted from when that markup was
     * fetched, so a browser in another time zone never shifts it.
     */
    function anchorNowLines($root, fetchedAt) {
        $root.find('[data-calendar-now]').each(function () {
            var $grid  = $(this).closest('[data-calendar-grid]');
            var start  = parseInt($grid.attr('data-calendar-grid-start'), 10);
            var offset = parseFloat(this.style.getPropertyValue('--cal-now'));

            if (isNaN(start) || isNaN(offset)) return;

            $(this).data('calendarNow', { minutes: start + offset, at: fetchedAt });
        });
    }

    function tickNowLines() {
        $(ROOT_SEL).find('[data-calendar-now]').each(function () {
            var anchor = $(this).data('calendarNow');
            if (!anchor) return;

            var $grid   = $(this).closest('[data-calendar-grid]');
            var start   = parseInt($grid.attr('data-calendar-grid-start'), 10);
            var end     = parseInt($grid.attr('data-calendar-grid-end'), 10);
            var minutes = anchor.minutes + Math.floor((Date.now() - anchor.at) / MINUTE_MS);

            if (isNaN(start) || isNaN(end) || minutes < start || minutes > end) return;

            this.style.setProperty('--cal-now', String(minutes - start));
        });
    }

    // -- Binding

    // A modified click on a link (new tab, new window) keeps its
    // native behaviour.
    function isPlainClick(e) {
        return !(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) && (e.button || 0) === 0;
    }

    function bindRoot($root) {
        $root.on('click', '[data-calendar-step]', function (e) {
            if (!isPlainClick(e)) return;

            var $step = $(this);
            var date  = $step.attr('data-calendar-date');
            if (!date) return;

            e.preventDefault();
            load($root, {
                date:  date,
                focus: '[data-calendar-step="' + $step.attr('data-calendar-step') + '"]',
            });
        });

        $root.on('click', '[data-calendar-day]', function (e) {
            if (!isPlainClick(e)) return;

            var $day = $(this);
            var date = $day.attr('data-calendar-day');
            var view = $root.attr('data-calendar-view');

            if (view === 'widget') {
                e.preventDefault();
                load($root, { date: date, focus: '[data-calendar-day="' + date + '"]' });
                return;
            }

            // The week's phone strip: the pill is a link to its day of
            // the same week, so with script only the panel under the
            // strip changes, and the steps keep the picked weekday.
            if (view === 'week') {
                e.preventDefault();

                $root.find('.tssg-calendar-week__day[data-calendar-day]').each(function () {
                    var picked = this === $day[0];

                    $(this).toggleClass('is-selected', picked);
                    if (this.getAttribute('aria-current') !== 'date') {
                        if (picked) {
                            this.setAttribute('aria-current', 'true');
                        } else {
                            this.removeAttribute('aria-current');
                        }
                    }
                });
                $root.attr('data-calendar-date', date);
                load($root, { part: 'day', date: date, reveal: true });
                return;
            }

            if (view !== 'month') return;

            e.preventDefault();

            // A day from the next or last month leads to that month.
            if (date.slice(0, 7) !== String($root.attr('data-calendar-date')).slice(0, 7)) {
                load($root, { date: date });
                return;
            }

            $root.find('[data-calendar-day]').removeClass('is-selected');
            $day.addClass('is-selected');
            $root.attr('data-calendar-date', date);
            load($root, { view: 'month', part: 'day', date: date, reveal: true });
        });

        $root.on('click', '[data-calendar-more]', function (e) {
            e.preventDefault();

            var $more = $(this);
            if ($more.prop('disabled')) return;

            $more.prop('disabled', true);
            load($root, {
                view:  'agenda',
                part:  'more',
                date:  $more.attr('data-calendar-date'),
                $more: $more,
            });
        });

        $root.on('click', '[data-calendar-group-option]', function (e) {
            e.preventDefault();

            var $option = $(this);
            var group   = $option.attr('data-calendar-group-option');
            if (group === ($root.attr('data-calendar-group') || 'time')) return;

            $root.attr('data-calendar-group', group);
            $option.siblings('[data-calendar-group-option]').addBack()
                .each(function () {
                    $(this).attr('aria-pressed', this === $option[0] ? 'true' : 'false');
                });

            var focus = '[data-calendar-group-option="' + group + '"]';

            // In the month the grouping belongs to the day panel's
            // agenda, so only the panel reloads. (The week's panel
            // draws no pair: the week's own regroups the whole week.)
            if ($option.closest('[data-calendar-day-panel]').length) {
                load($root, { part: 'day', focus: focus });
                return;
            }

            load($root, { focus: focus });
        });

        // A shortcut to a scope sets the pill and lets the pill's own
        // save and reload do the rest, so the two never disagree.
        $root.on('click', '[data-calendar-scope-pick]', function (e) {
            e.preventDefault();

            var pick    = String($(this).attr('data-calendar-scope-pick') || '');
            var $select = $root.find('[data-calendar-pref="scope"]').first();
            if (!pick || !$select.length || $select.val() === pick) return;
            if (!$select.find('option').filter(function () { return this.value === pick; }).length) return;

            $select.val(pick).trigger('change');
        });

        $root.on('click', '[data-calendar-entry]', function (e) {
            e.preventDefault();

            var entryId = parseInt($(this).attr('data-calendar-entry'), 10);
            if (!entryId) return;

            openDetail($root, entryId, this);
        });

        $root.on('click', '[data-calendar-sheet-close]', function (e) {
            e.preventDefault();
            sheetFor($root).close();
        });

        $root.on('click', '[data-calendar-sheet-body] a[href]', function (e) {
            if (!leavesSheet(e, this)) return;

            e.preventDefault();
            window.location.replace(this.href);
        });

        $root.on('click', function (e) {
            var $target = $(e.target);
            if ($target.closest('[data-calendar-sheet]').length) return;

            closeChips($root, $target.closest('[data-calendar-chip]')[0] || null);
        });

        // Before the summary's default action opens it, so the list is
        // never seen empty; a keyboard Enter or Space is a click too.
        $root.on('click', '[data-calendar-chip] > summary', function () {
            fillChip(this.parentNode);
        });

        $root.on('keydown', '[data-calendar-chip][open]', function (e) {
            if (e.key !== 'Escape') return;

            this.open = false;
            $(this).children('summary').trigger('focus');
        });

        bindMenu($root);
        bindAdd($root);
        anchorNowLines($root, Date.now());
    }

    // -- Prefs

    // Serial: the prefs are one stored array, so two switches
    // flipped in quick succession must not race each other.
    function bindPrefs() {
        window.TSSGSave.bindSaveListeners({
            selector:   '[data-calendar-pref]',
            ajaxAction: ACTION,
            serial:     true,
            buildPayload: function ($f) {
                return {
                    action_type: 'prefs',
                    key:         $f.attr('data-calendar-pref'),
                    value:       window.TSSGSave.getFieldValue($f),
                };
            },
            getFieldKey: function ($f) {
                return 'calendar_' + $f.attr('data-calendar-pref');
            },
        });

        $(document).on('tssg:field-saved', function (e, saved) {
            if (!saved || !saved.$field || !saved.$field.jquery) return;

            var key   = String(saved.field || '');
            var $root = saved.$field.closest(ROOT_SEL);
            if (!$root.length || !RANGE_PREF.test(key)) return;

            if (key.indexOf('layer_') === 0) updateShow($root);

            clearCache();

            if (key === 'view') {
                var prefs = saved.responseData && saved.responseData.prefs;
                $root.attr('data-calendar-view', String((prefs && prefs.view) || saved.value));
            }

            var id = saved.$field.attr('id');
            load($root, { fresh: true, focus: id ? '#' + id : '' });
        });
    }

    // -- Sticky week headings

    // The Week view's day headings stick under the admin header, whose
    // height changes with the width; it is published on the page root
    // as --tssg-sticky-top, as tabs.js measures it. Without script the
    // headings stick at the very top, under the header.
    function publishStickyTop() {
        var $page = $('.tssg-calendar--page');
        if (!$page.length) return;

        var $header = $('#tssg-admin-header');
        var top     = $header.length
            ? $header.outerHeight() + (parseInt($header.css('top'), 10) || 0)
            : 0;

        $page[0].style.setProperty('--tssg-sticky-top', top + 'px');
    }

    /**
     * Back from a page the calendar led to (a visit, a log) can hand
     * this page back from the browser's back/forward cache: the old
     * ranges on screen and in memory, and the sheet as it was left.
     * Whatever changed out there, the calendar reads again. A sheet
     * whose entry is still current steps back over it, as any close
     * does; one whose entry its link replaced is only hidden.
     */
    function restored($roots) {
        clearCache();

        $roots.each(function () {
            var $root = $(this);
            var swipe = $root.data('calendarSheet');

            if (swipe && swipe.isOpen()) {
                var state = window.history.state;

                if (state && state.tssgOverlay === 'calendar-sheet') {
                    swipe.close();
                } else {
                    swipe.drop();
                }
            }

            load($root, { fresh: true });
        });
    }

    // -- Boot

    $(function () {
        var $roots = $(ROOT_SEL);
        if (!$roots.length) return;

        $roots.each(function () {
            bindRoot($(this));
        });

        $(window).on('pageshow', function (e) {
            if (e.originalEvent && e.originalEvent.persisted) restored($roots);
        });

        bindPrefs();
        window.setInterval(tickNowLines, MINUTE_MS);

        publishStickyTop();

        var resizing = null;
        $(window).on('resize', function () {
            window.clearTimeout(resizing);
            resizing = window.setTimeout(publishStickyTop, 150);
        });
    });

    window.TSSGCalendar = {
        reload:     reload,
        clearCache: clearCache,
        closeSheet: closeSheet,
    };

}(window, jQuery));

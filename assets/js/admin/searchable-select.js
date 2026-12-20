// assets/js/admin/searchable-select.js
// Copyright © 2026 The Solo Software Group

/**
 * TSSGSearchable -- lightweight text-filter combobox for native <select> elements.
 *
 * The native <select> stays hidden in the DOM so any save module picks up its
 * blur and change events with no special handling needed.
 *
 * Auto-inits on page load for any <select data-searchable="true">.
 * Call TSSGSearchable.init($select) for dynamically injected selects.
 * Calling init() on an already-enhanced select tears down the previous instance
 * first -- this is how the cascade rebuilds the state select after country changes.
 *
 * Search behavior:
 *   The term is split on whitespace and commas, and every part must appear
 *   in either the option display text or the option value (code). Order does
 *   not matter, so "bob ross" and "ross bob" both find "Ross, Bob", and a
 *   label's own punctuation never has to be typed. A single part behaves as
 *   before: "sc" matches "South Carolina" by value as well as any name
 *   containing "sc". Match is case-insensitive.
 *
 * Focus behavior:
 *   On focus, the text input clears so the user can type immediately without
 *   having to manually select-all. The dropdown opens with the full option list.
 *   On blur without a selection, the previous value is restored. The arrow
 *   keys move focus into the list, which stays open while focus is on a row
 *   and closes when it leaves the combobox.
 *
 * Clearing:
 *   A select carrying an empty option is clearable. Once a value is set, that
 *   option surfaces as a leading Clear row, since the list otherwise skips
 *   valueless options and a chosen link could never be undone. Disabled
 *   selects render no Clear row, which is how a locked record keeps its link.
 *
 * Groups:
 *   Options under an <optgroup> are listed under its label as a heading
 *   row. A group with no match for the term shows no heading. The heading
 *   is a label: pointer and keyboard pass over it, as they do the empty row.
 *
 * Empty state:
 *   A list with nothing to offer says so rather than opening blank. The
 *   message comes from data-empty-text when the caller knows the reason (a
 *   client with no proposals to link, say), otherwise it is a plain no-match.
 *
 * Add New:
 *   data-add-new carries [{label, url}, ...] or [{label, event}, ...] and
 *   adds create rows to the list, for picking something that does not exist
 *   yet. A url row navigates to a create page; an event row closes the list
 *   and triggers tssg:searchable-add-new on the select with {key, select},
 *   for a picker that creates in a modal on the same page and answers with
 *   TSSGSearchable.addOption(). Both survive the search filter, since a term
 *   that matches nothing is exactly when creating is the answer.
 *
 *   A row marked typed creates from the words in the box: it is offered
 *   only while a term is typed (one its pattern accepts, where it carries
 *   one), %s in its label reads as the term, and the event carries the
 *   term beside the key, so the page makes the record from it.
 *
 * Order:
 *   An open list with nothing typed leads with the create rows and Clear,
 *   so each is in reach before any scrolling. Once a term is typed the
 *   matches lead and those rows follow them: the first match is lit, Enter
 *   in the box takes it, and the arrow keys walk on from it. A person who
 *   types a name and presses Enter gets that name, never a create row.
 *
 * Remote source:
 *   data-remote-action names an admin AJAX action the combobox posts {term}
 *   to as the user types (data-remote-min letters, two by default), answered
 *   with options: [{value, label}]. The answer replaces every option but the
 *   blank header and the chosen one, so a saved value survives a new search,
 *   and the list shows the answer whole, since the server already filtered:
 *   a chosen option the answer does not hold stays in the select and out of
 *   the list. A reply to a term the box no longer holds is discarded: one
 *   that arrives after more was typed, or after refresh().
 *
 *   A quiet remote list (data-remote-quiet) offers nothing until there is
 *   something to offer: focus and the chevron open no list and no hint,
 *   the list opens once the term is long enough to ask about, and a term
 *   cut back below that closes it and forgets the answer, so a field
 *   that is only clicked into stays out of the way (x-tssg.recipients,
 *   the email modal's To, Cc and Bcc).
 *
 *   Each answered option is kept whole on its <option> (data 'remote'), so
 *   a page reads more of a pick than its label. An action that answers in
 *   a shape of its own is mapped by the page: tssg:searchable-answer fires
 *   on the select with {data, options} before the list is drawn, and a
 *   listener sets options to the [{value, label}] the answer means.
 *
 * Set from outside:
 *   A script that sets the select's value or disables it (a modal's form
 *   being reset or filled) calls TSSGSearchable.refresh($select), which
 *   shows what the select holds now. init() again rebuilds the whole
 *   combobox, for a select whose options were replaced.
 *
 * In a modal:
 *   The modal's body scrolls (header.css), so a list that opens past its
 *   edge is scrolled into view.
 *
 * Public API (window.TSSGSearchable):
 *   init($select)                     Enhance a native select element with a searchable combobox
 *   addOption($select, value, label)  Append an option and select it, firing change
 *   refresh($select)                  Show the select's current value and disabled state
 */

(function (window, $) {
    'use strict';

    // The rows a person can choose: an option, a create link, a create
    // event. A group heading and the empty row carry none of these.
    var ROWS = 'li[data-value], li[data-url], li[data-event]';

    /**
     * Coerce the data-add-new payload into a usable list. jQuery parses
     * the attribute as JSON when it can, so this accepts either the
     * parsed array or the raw string, and drops anything without a
     * label and either a url or an event.
     *
     * @param  {*} raw
     * @returns {Array<{label: string, url?: string, event?: string, typed?: boolean, pattern?: string}>}
     */
    function normalizeAddNew(raw) {
        var list = raw;

        if (typeof list === 'string') {
            try {
                list = JSON.parse(list);
            } catch (e) {
                return [];
            }
        }

        if (!Array.isArray(list)) return [];

        return list.filter(function (item) {
            return item && item.label && (item.url || item.event);
        });
    }

    /**
     * Enhance a native <select> with a text-filter combobox.
     *
     * @param {jQuery} $select  The native select element to enhance
     */
    function init($select) {
        if (!$select || !$select.length) return;

        // Tear down any previous enhancement so re-init is clean
        var $existing = $select.closest('.searchable-wrap');
        if ($existing.length) {
            var previous = $select.data('tssgSearchable');
            if (previous) previous.destroy();
            $existing.replaceWith($select.show().removeAttr('aria-hidden'));
        }

        var selectId    = $select.attr('id') || ('searchable-' + Math.random().toString(36).slice(2));
        var listId      = selectId + '-list';
        var label       = ($select[0].labels || [])[0] || null;
        var $blank      = $select.find('option[value=""]').first();
        var placeholder = $blank.text().trim() || 'Search...';
        var emptyText   = $select.data('empty-text') || 'No results';
        var hasBlank    = $blank.length > 0;
        var addNew      = normalizeAddNew($select.data('add-new'));

        // A remote list asks the server for the term and shows its answer
        // whole; the status row says what the list is waiting for.
        var remoteAction = $select.data('remote-action') || '';
        var remoteQuiet  = remoteAction !== '' && $select.data('remote-quiet') === true;
        var remoteMin    = parseInt($select.data('remote-min'), 10) || 2;
        var remoteHint   = $select.data('empty-text') || ('Type ' + remoteMin + ' or more letters to search');
        var remoteSeq    = 0;
        var remoteTimer  = null;
        var remoteStatus = '';
        var remoteAnswer = null;

        $select.hide().attr('aria-hidden', 'true');

        var $wrap  = $('<div class="searchable-wrap" role="combobox" aria-expanded="false" aria-haspopup="listbox"></div>');
        var $input = $('<input type="text" autocomplete="off" role="searchbox" aria-autocomplete="list">')
            .addClass('widefat searchable-input')
            .attr({ placeholder: placeholder, 'aria-controls': listId });
        var $chevron = $('<button type="button" class="searchable-chevron" tabindex="-1" aria-label="Show options">')
            .html('<span class="dashicons dashicons-arrow-down-alt2"></span>');
        var $list  = $('<ul role="listbox"></ul>')
            .attr('id', listId)
            .addClass('searchable-list')
            .hide();

        $select.after($wrap);
        $wrap.append($input).append($chevron).append($list).append($select);

        // The select is hidden from a reader now, so its label would
        // name nothing: the combobox, its box and its list take the
        // label's words, or the select's own aria-label, or the blank
        // option's words where there is neither.
        var $named = $wrap.add($input).add($list);
        if (label) {
            if (!label.id) label.id = selectId + '-label';
            $named.attr('aria-labelledby', label.id);
        } else {
            $named.attr('aria-label', $select.attr('aria-label') || placeholder);
        }

        // Respect disabled state
        var isDisabled = $select.prop('disabled');
        if (isDisabled) {
            $input.prop('disabled', true).addClass('is-disabled');
            $chevron.prop('disabled', true);
            $wrap.addClass('is-disabled');
        }

        // Show current value in the text input
        var $cur = $select.find('option:selected');
        if ($cur.val()) $input.val($cur.text().trim());

        // Track the last confirmed value so blur can restore it if user abandons
        var lastConfirmedText = $input.val();

        /**
         * Split a search term into comparable parts. Commas are separators
         * rather than characters to match, so a "Last, First" label is found
         * by typing the name in either order.
         *
         * @param  {string} filter
         * @returns {string[]}
         */
        function searchParts(filter) {
            return (filter || '').toLowerCase().split(/[\s,]+/).filter(Boolean);
        }

        /**
         * True when every part of the term appears in the option's display
         * text or its value.
         *
         * @param  {string[]} parts
         * @param  {string}   text
         * @param  {string}   val
         * @returns {boolean}
         */
        function matchesParts(parts, text, val) {
            var haystackText = text.toLowerCase();
            var haystackVal  = val.toLowerCase();

            return parts.every(function (part) {
                return haystackText.indexOf(part) !== -1
                    || haystackVal.indexOf(part) !== -1;
            });
        }

        /**
         * True when the list answers a typed term: a local list with
         * parts to match, a remote one whose term is long enough to
         * have been sent.
         *
         * @param  {string[]} parts
         * @returns {boolean}
         */
        function isSearching(parts) {
            return remoteAction
                ? String($input.val() || '').trim().length >= remoteMin
                : parts.length > 0;
        }

        /**
         * True when a typed create row has a term to create from: any
         * words where the row asks no shape of them, otherwise words
         * its pattern accepts. A pattern that does not compile accepts
         * nothing, so a mistake in one offers no row rather than a
         * row for everything.
         *
         * @param  {{pattern?: string}} item
         * @param  {string}             term
         * @returns {boolean}
         */
        function typedFits(item, term) {
            if (term === '') return false;
            if (!item.pattern) return true;

            try {
                return new RegExp(item.pattern).test(term);
            } catch (e) {
                return false;
            }
        }

        function appendAddNew() {
            var term = String($input.val() || '').trim();

            addNew.forEach(function (item) {
                var label = item.label;

                if (item.typed) {
                    if (!typedFits(item, term)) return;

                    label = label.replace('%s', function () { return term; });
                }

                var $row = $('<li role="option" tabindex="-1" class="searchable-add-new"></li>').text(label);

                if (item.url) {
                    $row.attr('data-url', item.url);
                } else {
                    $row.attr('data-event', item.event);
                }

                $list.append($row);
            });
        }

        function appendClear() {
            if (!hasBlank || $select.prop('disabled') || !$select.val()) return;

            $list.append(
                $('<li role="option" tabindex="-1" class="searchable-clear"></li>')
                    .attr('data-value', '')
                    .text('Clear selection')
            );
        }

        /**
         * Rebuild the option list for the current search term.
         *
         * With nothing typed the order is the create rows, Clear (when
         * there is something to clear), then every option, each group's
         * under its heading. With a term the matches lead, the first of
         * them lit as the one Enter takes, and Clear and the create rows
         * follow. The empty-state row stands where the options would.
         * Only rows carrying data-value are selectable; a heading and
         * the empty row are labels and stay out of pointer and keyboard
         * reach.
         */
        function buildList(filter) {
            $list.empty();

            // A remote list is already the answer to the term: the server
            // filtered, so every option it sent is shown.
            var parts     = remoteAction ? [] : searchParts(filter);
            var searching = isSearching(parts);
            var matched   = 0;

            $list.toggleClass('is-searching', searching);

            if (!searching) {
                appendAddNew();
                appendClear();
            }

            var group = null;

            $select.find('option').each(function () {
                var val  = $(this).val();
                var text = $(this).text().trim();
                if (!val) return;

                if (parts.length && !matchesParts(parts, text, val)) return;
                if (searching && remoteAnswer && !remoteAnswer[val]) return;

                var parent = this.parentNode;
                var label  = parent && parent.nodeName === 'OPTGROUP' ? parent.label : '';

                if (label && parent !== group) {
                    $list.append(
                        $('<li class="searchable-group" role="presentation"></li>').text(label)
                    );
                }
                group = label ? parent : null;

                var $li = $('<li role="option" tabindex="-1"></li>')
                    .attr('data-value', val)
                    .text(text);

                if (val === $select.val()) {
                    $li.addClass('is-selected').attr('aria-selected', 'true');
                }
                $list.append($li);
                matched++;
            });

            if (remoteStatus) {
                $list.append(
                    $('<li class="searchable-empty" aria-disabled="true"></li>')
                        .text(remoteStatus)
                );
            } else if (!matched) {
                $list.append(
                    $('<li class="searchable-empty" aria-disabled="true"></li>')
                        .text(parts.length ? 'No results' : emptyText)
                );
            }

            if (searching) {
                appendClear();
                appendAddNew();
            }

            lightFirstMatch();
        }

        /**
         * Light the first match of a settled search, the one Enter
         * takes from the box. A list with nothing typed has none, nor
         * does a remote list still waiting for its answer.
         */
        function lightFirstMatch() {
            $input.removeAttr('aria-activedescendant');

            if (!$list.hasClass('is-searching') || remoteStatus) return;

            var $first = $list.find('li[data-value]').not('.searchable-clear').first();
            if (!$first.length) return;

            $first.addClass('is-active').attr('id', listId + '-lit');
            $input.attr('aria-activedescendant', listId + '-lit');
        }

        /**
         * Leave for a create page. mousedown fires before blur, so the
         * handler runs while the row is still in the DOM.
         */
        function goToAddNew(url) {
            closeList();
            window.location.href = url;
        }

        /**
         * Hand an in-place create to the page. The row closes the list
         * and announces its key on the select; whoever opens the modal
         * answers with TSSGSearchable.addOption() once the record exists.
         * The words in the box go with it, for a typed row's page.
         */
        function fireAddNew(key) {
            var term = String($input.val() || '').trim();

            closeList();
            $input.val(lastConfirmedText);
            $select.trigger('tssg:searchable-add-new', [{ key: key, select: $select[0], term: term }]);
        }

        // A modal's body scrolls, so a list that opens past its edge
        // is brought into view there.
        function openList(filter) {
            buildList(filter);
            $list.show();
            $wrap.attr('aria-expanded', 'true');

            if ($wrap.closest('.tssg-modal-body').length && $list[0].scrollIntoView) {
                $list[0].scrollIntoView({ block: 'nearest' });
            }
        }

        function closeList() {
            $list.hide();
            $wrap.attr('aria-expanded', 'false');
            $input.removeAttr('aria-activedescendant');
        }

        // Pick an option -- fires change on the native select so save modules
        // and the country/state cascade receive the event normally. An empty
        // value is the Clear row, which returns the input to its placeholder.
        function pickOption(val, text) {
            var label = val ? text : '';

            $select.val(val).trigger('change');
            $input.val(label);
            lastConfirmedText = label;
            closeList();
            $select.trigger('blur');
        }

        // Append an option the page just created and select it, through
        // pickOption so a save module sees one change and one blur.
        function addOption(value, label) {
            var val = String(value);

            if (!$select.find('option').filter(function () { return this.value === val; }).length) {
                $select.append($('<option></option>').attr('value', val).text(label));
            }

            pickOption(val, label);
        }

        /**
         * Ask the server for the term, debounced, and swap the option
         * list for its answer. The blank header and the chosen option
         * survive every answer so a saved value is never lost to a new
         * search; a reply that arrives after a newer request is dropped.
         */
        function remoteSearch(term) {
            term = String(term || '').trim();
            window.clearTimeout(remoteTimer);

            // Whatever was asked before answers a term the box no
            // longer holds, sent or not.
            var seq = ++remoteSeq;

            if (term.length < remoteMin && remoteQuiet) {
                remoteStatus = '';
                replaceOptions([]);
                closeList();
                return;
            }

            if (term.length < remoteMin) {
                remoteStatus = remoteHint;
                openList('');
                return;
            }

            remoteStatus = 'Finding...';
            openList('');

            remoteTimer = window.setTimeout(function () {
                window.TSSGAjax.post(remoteAction, { term: term }, { silentFail: true })
                    .done(function (d) {
                        if (seq !== remoteSeq) return;

                        // An action with a shape of its own is mapped
                        // by the page before the list is drawn.
                        var answer = { data: d, options: (d && d.options) || [] };
                        $select.trigger('tssg:searchable-answer', [answer]);

                        var options = Array.isArray(answer.options) ? answer.options : [];
                        replaceOptions(options);
                        remoteStatus = options.length ? '' : 'No results';
                        openList('');
                    })
                    .fail(function (res) {
                        if (seq !== remoteSeq) return;
                        remoteStatus = window.TSSGAjax.message(res, 'The search did not answer.');
                        openList('');
                    });
            }, 250);
        }

        function replaceOptions(options) {
            var current = $select.val();

            remoteAnswer = {};

            $select.find('option').filter(function () {
                return this.value !== '' && this.value !== current;
            }).remove();

            options.forEach(function (option) {
                var val = String(option.value);
                if (val === '') return;

                remoteAnswer[val] = true;

                if (val === current) return;
                $select.append($('<option></option>').attr('value', val).text(option.label).data('remote', option));
            });
        }

        // A re-init during a search must not rewrite the live select.
        function destroy() {
            window.clearTimeout(remoteTimer);
            remoteSeq++;
            $(document).off('click.searchable-' + selectId);
        }

        // Focus that comes back from a row is not a fresh visit: the box
        // keeps its text and the list its state, so a term survives a
        // walk down the list and back, and a pick or an Escape made on
        // a row leaves the list closed.
        var returning = false;

        function returnToInput() {
            returning = true;
            $input.trigger('focus');
            window.setTimeout(function () { returning = false; }, 0);
        }

        // On focus: clear the input so the user can type immediately.
        // Open with the full list so they can also scroll without typing,
        // unless the list is quiet and waits for a term.
        $input.on('focus', function () {
            if (returning) return;

            $input.val('');
            if (remoteQuiet) return;
            if (remoteAction) remoteStatus = remoteHint;
            openList('');
        });

        // On input: filter the list as the user types, or ask the server
        $input.on('input', function () {
            if (remoteAction) {
                remoteSearch($(this).val());
                return;
            }
            openList($(this).val());
        });

        // On blur: if no new selection was made, restore the last
        // confirmed text. Focus that only moved into the list (the
        // arrow keys) leaves it open; it closes once focus is out of
        // the combobox, from the input or from a row, and a search
        // still under way is dropped with it, or its answer would
        // open the list again over whatever has the focus now.
        function settleBlur() {
            setTimeout(function () {
                if ($wrap.has(document.activeElement).length) return;

                window.clearTimeout(remoteTimer);
                remoteSeq++;

                $input.val(lastConfirmedText);
                closeList();
            }, 200);
        }

        $input.on('blur', settleBlur);
        $list.on('focusout', 'li', settleBlur);

        // Chevron toggles the dropdown open/closed
        $chevron.on('mousedown', function (e) {
            e.preventDefault(); // prevent input blur
            if ($list.is(':visible')) {
                closeList();
            } else if (remoteQuiet) {
                $input.trigger('focus');
            } else {
                $input.val('');
                if (remoteAction) remoteStatus = remoteHint;
                openList('');
                $input.trigger('focus');
            }
        });

        // Keyboard nav from the text input
        $input.on('keydown', function (e) {
            var $items  = $list.find(ROWS);
            var $active = $list.find('li.is-active');

            // The lit match is the first stop, so the arrow and Enter
            // agree on it; a list with none starts at its first row.
            if (e.key === 'ArrowDown') {
                e.preventDefault();

                if (remoteQuiet && !$list.is(':visible')) return;

                $input.removeAttr('aria-activedescendant');
                ($active.length ? $active : $items.first()).addClass('is-active').trigger('focus');
            }
            // A typed term owns Enter: it takes the lit match and never
            // reaches a form the field sits in. An IME's own Enter, which
            // settles the letters being composed, is left to it.
            if (e.key === 'Enter' && $list.is(':visible') && String($input.val() || '').trim() !== '') {
                if (e.originalEvent && e.originalEvent.isComposing) return;

                e.preventDefault();

                if ($active.is('li[data-value]')) {
                    pickOption($active.attr('data-value'), $active.text().trim());
                }
            }
            if (e.key === 'Escape') {
                $input.val(lastConfirmedText);
                closeList();
            }
        });

        // Keyboard nav within the list
        $list.on('keydown', ROWS, function (e) {
            var $item = $(this);

            if (e.key === 'ArrowDown') {
                e.preventDefault();

                var $next = $item.nextAll(ROWS).first();

                $item.removeClass('is-active');
                if ($next.length) {
                    $next.addClass('is-active').trigger('focus');
                } else {
                    returnToInput();
                    lightFirstMatch();
                }
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();

                var $prev = $item.prevAll(ROWS).first();

                $item.removeClass('is-active');
                if ($prev.length) {
                    $prev.addClass('is-active').trigger('focus');
                } else {
                    returnToInput();
                    lightFirstMatch();
                }
            }
            if (e.key === 'Enter') {
                e.preventDefault();

                // Create rows carry a url instead of a value: they
                // leave the page rather than resolving the field.
                var url = $item.attr('data-url');
                if (url) {
                    goToAddNew(url);
                    return;
                }

                var eventKey = $item.attr('data-event');
                if (eventKey) {
                    fireAddNew(eventKey);
                    return;
                }

                pickOption($item.attr('data-value'), $item.text().trim());
                returnToInput();
            }
            if (e.key === 'Escape') {
                $input.val(lastConfirmedText);
                closeList();
                returnToInput();
            }
        });

        // Click to pick
        $list.on('mousedown', 'li[data-value]', function (e) {
            e.preventDefault(); // prevent blur firing before click registers
            pickOption($(this).attr('data-value'), $(this).text().trim());
        });

        // Click to create
        $list.on('mousedown', 'li[data-url]', function (e) {
            e.preventDefault();
            goToAddNew($(this).attr('data-url'));
        });

        // Click to create in place
        $list.on('mousedown', 'li[data-event]', function (e) {
            e.preventDefault();
            fireAddNew($(this).attr('data-event'));
        });

        // Close on outside click -- namespaced so teardown on re-init removes it
        $(document).on('click.searchable-' + selectId, function (e) {
            if (!$wrap.is(e.target) && !$wrap.has(e.target).length) {
                closeList();
            }
        });

        // Show what the select holds now, after a script set its value
        // or its disabled state from outside (a modal's form being
        // reset or filled).
        function refresh() {
            var $now  = $select.find('option:selected');
            var label = $now.val() ? $now.text().trim() : '';
            var off   = $select.prop('disabled');

            // A search under way answers a term the box no longer holds.
            window.clearTimeout(remoteTimer);
            remoteSeq++;

            $input.val(label).prop('disabled', off).toggleClass('is-disabled', off);
            $chevron.prop('disabled', off);
            $wrap.toggleClass('is-disabled', off);
            lastConfirmedText = label;
            closeList();
        }

        $select.data('tssgSearchable', { addOption: addOption, refresh: refresh, destroy: destroy });
    }

    /**
     * Show an enhanced select's current value and disabled state, for
     * a script that set either without a pick. Does nothing on a
     * plain select, which shows its own.
     */
    function refresh($select) {
        var instance = $select && $select.data('tssgSearchable');

        if (instance) instance.refresh();
    }

    /**
     * Append an option and select it on an enhanced select, or on a
     * plain one when the enhancement has not run.
     */
    function addOption($select, value, label) {
        var instance = $select.data('tssgSearchable');

        if (instance) {
            instance.addOption(value, label);
            return;
        }

        $select.append($('<option></option>').attr('value', String(value)).text(label))
            .val(String(value)).trigger('change');
    }

    // Auto-init all searchable selects present on page load
    jQuery(function ($) {
        $('select[data-searchable="true"]').each(function () {
            init($(this));
        });
    });

    window.TSSGSearchable = { init: init, addOption: addOption, refresh: refresh };

}(window, jQuery));

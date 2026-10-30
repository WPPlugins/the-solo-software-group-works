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
 *   On blur without a selection, the previous value is restored.
 *
 * Clearing:
 *   A select carrying an empty option is clearable. Once a value is set, that
 *   option surfaces as a leading Clear row, since the list otherwise skips
 *   valueless options and a chosen link could never be undone. Disabled
 *   selects render no Clear row, which is how a locked record keeps its link.
 *
 * Empty state:
 *   A list with nothing to offer says so rather than opening blank. The
 *   message comes from data-empty-text when the caller knows the reason (a
 *   client with no proposals to link, say), otherwise it is a plain no-match.
 *
 * Add New:
 *   data-add-new carries [{label, url}, ...] and puts create links at the
 *   head of the list, for picking something that does not exist yet. They
 *   navigate rather than select, and survive the search filter, since a
 *   term that matches nothing is exactly when creating is the answer.
 *
 * Public API (window.TSSGSearchable):
 *   init($select)   Enhance a native select element with a searchable combobox
 */

(function (window, $) {
    'use strict';

    /**
     * Coerce the data-add-new payload into a usable list. jQuery parses
     * the attribute as JSON when it can, so this accepts either the
     * parsed array or the raw string, and drops anything without both
     * a label and a url.
     *
     * @param  {*} raw
     * @returns {Array<{label: string, url: string}>}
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
            return item && item.label && item.url;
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
            $existing.replaceWith($select.show().removeAttr('aria-hidden'));
        }

        var selectId    = $select.attr('id') || ('searchable-' + Math.random().toString(36).slice(2));
        var listId      = selectId + '-list';
        var $blank      = $select.find('option[value=""]').first();
        var placeholder = $blank.text().trim() || 'Search...';
        var emptyText   = $select.data('empty-text') || 'No results';
        var clearable   = $blank.length > 0 && !$select.prop('disabled');
        var addNew      = normalizeAddNew($select.data('add-new'));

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
         * Rebuild the option list for the current search term.
         *
         * Order is Clear (when there is something to clear), then every
         * matching option, then the empty-state row when nothing matched.
         * Only rows carrying data-value are selectable; the empty row is
         * a label and stays out of pointer and keyboard reach.
         */
        function buildList(filter) {
            $list.empty();

            var parts   = searchParts(filter);
            var matched = 0;

            addNew.forEach(function (item) {
                $list.append(
                    $('<li role="option" tabindex="-1" class="searchable-add-new"></li>')
                        .attr('data-url', item.url)
                        .text(item.label)
                );
            });

            if (clearable && $select.val()) {
                $list.append(
                    $('<li role="option" tabindex="-1" class="searchable-clear"></li>')
                        .attr('data-value', '')
                        .text('Clear selection')
                );
            }

            $select.find('option').each(function () {
                var val  = $(this).val();
                var text = $(this).text().trim();
                if (!val) return;

                if (parts.length && !matchesParts(parts, text, val)) return;

                var $li = $('<li role="option" tabindex="-1"></li>')
                    .attr('data-value', val)
                    .text(text);

                if (val === $select.val()) {
                    $li.addClass('is-selected').attr('aria-selected', 'true');
                }
                $list.append($li);
                matched++;
            });

            if (!matched) {
                $list.append(
                    $('<li class="searchable-empty" aria-disabled="true"></li>')
                        .text(parts.length ? 'No results' : emptyText)
                );
            }
        }

        /**
         * Leave for a create page. mousedown fires before blur, so the
         * handler runs while the row is still in the DOM.
         */
        function goToAddNew(url) {
            closeList();
            window.location.href = url;
        }

        function openList(filter) {
            buildList(filter);
            $list.show();
            $wrap.attr('aria-expanded', 'true');
        }

        function closeList() {
            $list.hide();
            $wrap.attr('aria-expanded', 'false');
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

        // On focus: clear the input so the user can type immediately.
        // Open with the full list so they can also scroll without typing.
        $input.on('focus', function () {
            $input.val('');
            openList('');
        });

        // On input: filter the list as the user types
        $input.on('input', function () {
            openList($(this).val());
        });

        // On blur: if no new selection was made, restore the last confirmed text
        $input.on('blur', function () {
            setTimeout(function () {
                $input.val(lastConfirmedText);
                closeList();
            }, 200);
        });

        // Chevron toggles the dropdown open/closed
        $chevron.on('mousedown', function (e) {
            e.preventDefault(); // prevent input blur
            if ($list.is(':visible')) {
                closeList();
            } else {
                $input.val('');
                openList('');
                $input.trigger('focus');
            }
        });

        // Keyboard nav from the text input
        $input.on('keydown', function (e) {
            var $items  = $list.find('li[data-value], li[data-url]');
            var $active = $list.find('li.is-active');

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if ($active.length) {
                    $active.removeClass('is-active');
                    ($active.next().length ? $active.next() : $items.first()).addClass('is-active').trigger('focus');
                } else {
                    $items.first().addClass('is-active').trigger('focus');
                }
            }
            if (e.key === 'Escape') {
                $input.val(lastConfirmedText);
                closeList();
            }
        });

        // Keyboard nav within the list
        $list.on('keydown', 'li[data-value], li[data-url]', function (e) {
            var $item = $(this);

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                $item.removeClass('is-active');
                ($item.next().length ? $item.next() : $input).addClass('is-active').trigger('focus');
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                $item.removeClass('is-active');
                $item.prev().length
                    ? $item.prev().addClass('is-active').trigger('focus')
                    : $input.trigger('focus');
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

                pickOption($item.attr('data-value'), $item.text().trim());
                $input.trigger('focus');
            }
            if (e.key === 'Escape') {
                $input.val(lastConfirmedText);
                closeList();
                $input.trigger('focus');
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

        // Close on outside click -- namespaced so teardown on re-init removes it
        $(document).on('click.searchable-' + selectId, function (e) {
            if (!$wrap.is(e.target) && !$wrap.has(e.target).length) {
                closeList();
            }
        });
    }

    // Auto-init all searchable selects present on page load
    jQuery(function ($) {
        $('select[data-searchable="true"]').each(function () {
            init($(this));
        });
    });

    window.TSSGSearchable = { init: init };

}(window, jQuery));

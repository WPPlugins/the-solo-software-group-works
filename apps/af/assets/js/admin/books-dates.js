// assets/js/admin/books-dates.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The date rules a Books document shares with the journal editor
 * (modules/expenses.md 4): the note under a date field, and the
 * question a date after today asks before an autosaved field sends it.
 *
 * Handles:
 *   input[type=date][data-books-date]: the note under the field (its
 *     aria-describedby), as JournalService holds a manual entry: before
 *     the Books start date, after the end of next fiscal year, or after
 *     today, which is allowed and said
 *   the same field with data-books-opening, a bill's date: a date
 *     before the Books start date is allowed and says what the bill
 *     then is (modules/setup.md 5); with data-books-opening-refusal
 *     it is refused in that sentence, the day before the start date
 *     being locked
 *   the same field with data-field: a date after today asks first, in
 *     a capture listener that ends the change before save-core's
 *     delegated handler sees it; Keep the date lets the save through,
 *     Cancel puts the last date back
 *   confirmFuture(), the same question for a date a handler is about
 *     to be sent (the journal's Post, a payment, a credit), which the
 *     server also asks for with 409 and confirm: future_date
 *
 * The field carries data-today, data-books-start, data-books-start-label
 * and data-latest-label, with min and max as the first open day and the
 * end of next fiscal year. A bill's date carries no min while a date
 * before the start is allowed, and data-books-opening-day, the day
 * before the start date as the screens print it.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom
 */

(function ($, window) {
    'use strict';

    // A Y-m-d date as the screens print it (Mar 1, 2027), read as a
    // local date: new Date('2027-03-01') is UTC midnight, which is the
    // day before anywhere west of Greenwich.
    function dayLabel(iso) {
        var parts = String(iso || '').split('-');
        if (parts.length !== 3) return String(iso || '');
        var d = new Date(+parts[0], +parts[1] - 1, +parts[2]);
        return window.TSSGDom && window.TSSGDom.formatDateShort ? window.TSSGDom.formatDateShort(d) : String(iso);
    }

    // The note for a date field, and the fault that holds a post.
    function noteFor(el) {
        var value  = el.value || '';
        var start  = String(el.getAttribute('data-books-start') || '');
        var latest = String(el.getAttribute('max') || '');
        var today  = String(el.getAttribute('data-today') || '');
        var noun   = String(el.getAttribute('data-books-date') || 'record');
        var fault  = '';
        var note   = '';

        if (!value) {
            fault = 'Choose the ' + noun + ' date';
        } else if (window.TSSGDom.unfinishedYear(value)) {
            // A year still being typed ("0202-03-12" on the way to
            // 2026) is no date to speak of yet, and core's autosave
            // does not send it.
            fault = 'Enter the year in four digits';
        } else if (start && value < start && el.hasAttribute('data-books-opening')) {
            var refusal = String(el.getAttribute('data-books-opening-refusal') || '');

            if (refusal) {
                fault = 'The date is before the Books start date';
                note  = refusal;
            } else {
                note = 'Before the Books start date, ' + (el.getAttribute('data-books-start-label') || dayLabel(start))
                     + '. Enter what was still owed on ' + String(el.getAttribute('data-books-opening-day') || 'the day before it')
                     + '. Books counts it as owed from before the start.';
            }
        } else if (start && value < start) {
            fault = 'The date is before the Books start date';
            note  = 'Before the Books start date, ' + (el.getAttribute('data-books-start-label') || dayLabel(start)) + '. What came before it belongs in the opening balances.';
        } else if (latest && value > latest) {
            fault = 'The date is after the end of next fiscal year';
            note  = 'After ' + (el.getAttribute('data-latest-label') || dayLabel(latest)) + ', the end of next fiscal year. Check the year.';
        } else if (today && value > today) {
            note = 'After today. The ' + noun + ' counts from ' + dayLabel(value) + '.';
        }

        return { fault: fault, note: note };
    }

    function paint(el) {
        var id = el.getAttribute('aria-describedby');
        if (!id) return;
        var $hint = $('#' + id.split(' ')[0]);
        if (!$hint.length) return;

        var r = noteFor(el);
        $hint.text(r.note).prop('hidden', r.note === '').toggleClass('is-error', r.fault !== '');
    }

    // The question a date after today asks. opts: title, confirmLabel
    // and verb (the question's last sentence) for a caller whose
    // button is not Keep the date, such as the journal's Post.
    function confirmFuture(noun, date, fn, opts) {
        opts = opts || {};
        window.TSSGAjax.confirmThen({
            title:        opts.title || 'A date after today',
            message:      'This ' + noun + ' is dated ' + dayLabel(date) + ', after today. It counts from that day. ' + (opts.verb || 'Keep the date?'),
            confirmLabel: opts.confirmLabel || 'Keep the date',
            confirmClass: 'tssg-modal-btn-primary',
        }, fn, opts.onCancel);
    }

    $(document).on('input change', 'input[type="date"][data-books-date]', function () {
        paint(this);
    });

    $(function () {
        $('input[type="date"][data-books-date]').each(function () {
            this.setAttribute('data-books-last', this.value || '');
            paint(this);
        });
    });

    // A date after today on an autosaved field asks first. The capture
    // listener runs ahead of jQuery's delegated handlers on document
    // and ends the event when it holds it; Keep the date marks the
    // value as allowed and fires change again through jQuery, which
    // reaches save-core alone.
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!(el instanceof HTMLInputElement) || el.type !== 'date') return;
        if (!el.hasAttribute('data-books-date') || !el.hasAttribute('data-field')) return;

        var today = el.getAttribute('data-today') || '';
        var value = el.value || '';

        // A year still being typed is not the last date the field held.
        if (window.TSSGDom.unfinishedYear(value)) return;

        if (!today || !value || value <= today || el.getAttribute('data-books-ok') === value) {
            el.setAttribute('data-books-last', value);
            return;
        }

        e.stopImmediatePropagation();
        e.stopPropagation();

        var $el  = $(el);
        var noun = el.getAttribute('data-books-date') || 'record';

        confirmFuture(noun, value, function () {
            el.setAttribute('data-books-ok', value);
            el.setAttribute('data-books-last', value);
            $el.trigger('change');
        }, {
            onCancel: function () {
                el.value = el.getAttribute('data-books-last') || String($el.data('original-value') || '');
                paint(el);
            },
        });
    }, true);

    window.TSSGBooksDates = { dayLabel: dayLabel, noteFor: noteFor, paint: paint, confirmFuture: confirmFuture };
})(jQuery, window);

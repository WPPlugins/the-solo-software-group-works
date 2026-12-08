// assets/js/admin/opening-grid.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The opening balances grid (x-tssg.opening-grid), on the two pages
 * that draw it: the Periods tab, which posts the balances, and the
 * setup wizard's Balances step, which keeps them until Finish.
 *
 * A row takes its balance on the side its account normally carries
 * (the input's data-normal), as the chart reads it: a positive
 * figure is that side, a negative one the other. The equity figure
 * is the other side of everything typed, shown on its own normal
 * side, so 8,800.00 of net assets reads as 8,800.00 of Opening
 * Balance Equity. An archived row's input is read-only and counts
 * and posts like the rest; the server keeps its figure whatever
 * arrives.
 *
 * A bank, cash or card row may carry uncleared items, each a note,
 * a direction and an amount; they split the row's figure in the
 * entry and change no sum here.
 *
 * Everything is read under the nearest [data-opening-root], so a
 * page may draw several grids and one equity figure. collect() is
 * the rows as PeriodHandler and SetupHandler read them (OpeningRows):
 * each amount positive with its side.
 *
 * Requires: jQuery, TSSGAjax; TSSGFormat (optional)
 */

(function (window, $) {
    'use strict';

    function amountOf($input) {
        var parsed = window.TSSGFormat ? window.TSSGFormat.parseMoney($input.val()) : parseFloat($input.val());

        return parsed === null || isNaN(parsed) ? 0 : Math.round(parsed * 100) / 100;
    }

    function fmt(amount) {
        return window.TSSGFormat ? window.TSSGFormat.fmtCurrency(amount) : amount.toFixed(2);
    }

    /** What the rows put on Opening Balance Equity: the net debit of everything typed, which is its credit. */
    function equity($root) {
        var net = 0;

        $root.find('.tssg-ledger-opening-input').each(function () {
            var $input = $(this);
            var amount = amountOf($input);

            net += $input.data('normal') === 'credit' ? -amount : amount;
        });

        return Math.round(net * 100) / 100;
    }

    function paint($root) {
        $root.find('[data-opening-equity]').text(fmt(equity($root)));
    }

    /** The uncleared items typed in the row under an account's; one with neither a note nor an amount is an empty row. */
    function itemsOf($row) {
        var items = [];

        $row.next('[data-opening-uncleared]').find('[data-opening-item]').each(function () {
            var $item  = $(this);
            var note   = String($item.find('[data-opening-item-note]').val() || '').trim();
            var amount = Math.abs(amountOf($item.find('[data-opening-item-amount]')));

            if (note === '' && amount === 0) return;

            items.push({
                note:      note,
                direction: String($item.find('[data-opening-item-direction]').val() || 'out'),
                amount:    amount.toFixed(2)
            });
        });

        return items;
    }

    function collect($root) {
        var rows = [];

        $root.find('.tssg-ledger-opening-input').each(function () {
            var $input = $(this);
            var amount = amountOf($input);
            var items  = itemsOf($input.closest('[data-opening-row]'));

            if (amount === 0 && !items.length) return;

            var normal = $input.data('normal') === 'credit' ? 'credit' : 'debit';
            var other  = normal === 'debit' ? 'credit' : 'debit';
            var row    = {
                account_id: $input.data('account-id'),
                side:       amount >= 0 ? normal : other,
                amount:     Math.abs(amount).toFixed(2)
            };

            if (items.length) row.uncleared = items;
            rows.push(row);
        });

        return rows;
    }

    $(document).on('input change', '.tssg-ledger-opening-input', function () {
        paint($(this).closest('[data-opening-root]'));
    });

    // -- Uncleared items

    $(document).on('click', '[data-opening-item-add]', function () {
        var $box      = $(this).closest('[data-opening-uncleared]');
        var $template = $(this).closest('[data-opening-root]').find('[data-opening-item-template]').first();
        var $item     = $(String($template.html() || '').trim());

        if (!$item.length) return;

        $box.addClass('has-items').find('[data-opening-items]').append($item);
        $item.find('[data-opening-item-note]').trigger('focus');
    });

    $(document).on('click', '[data-opening-item-remove]', function () {
        var $box = $(this).closest('[data-opening-uncleared]');

        $(this).closest('[data-opening-item]').remove();
        $box.toggleClass('has-items', $box.find('[data-opening-item]').length > 0);
    });

    // -- The Periods tab's Post

    $(document).on('click', '.tssg-ledger-opening-btn', function () {
        var $btn      = $(this);
        var $root     = $btn.closest('[data-opening-root]');
        var $feedback = $root.find('.tssg-ledger-opening-feedback');
        var opening   = collect($root);

        if (!opening.length) {
            $feedback.text('Type at least one balance.');
            return;
        }

        $btn.prop('disabled', true);
        $feedback.text('Posting...');
        window.TSSGAjax.post('tssg_af_opening_balances', { opening: opening }, { silentFail: true })
            .done(function (d) {
                $feedback.text(d.message || 'Posted.');
                window.setTimeout(function () { window.location.reload(); }, 900);
            })
            .fail(function (res, textStatus) {
                $feedback.text(textStatus === 'error' ? window.TSSGAjax.message(res, 'The balances did not post.') : 'Network error. Try again.');
                $btn.prop('disabled', false);
            });
    });

    window.TSSGOpeningGrid = {
        collect: collect,
        equity:  equity,
        paint:   paint
    };

    $(function () {
        $('[data-opening-root]').each(function () { paint($(this)); });
    });

}(window, jQuery));

// assets/js/admin/report-chart.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The hover layer of the report charts (x-tssg.chart-bars, -lines,
 * -stacked, -donut), on the Reports page and the dashboard.
 *
 * Handles:
 *   - One tooltip for a position: the band behind a bar or a point,
 *     or a donut's slice, is the target, larger than the mark, and
 *     the tooltip lists every series there, value first.
 *   - On a line chart the crosshair moves to the position's centre.
 *   - A tap shows the tooltip on touch; a tap elsewhere closes it.
 *
 * A chart is complete without this file: every value is in the table
 * beside it. The tooltip's text is data, so it is written with
 * textContent, never as markup.
 *
 * Requires: jQuery, TSSGDom
 */

(function ($) {
    'use strict';

    $(function () {
        var TARGETS = '.tssg-chart__hit, .tssg-chart__slice';

        var $charts = $('[data-report-chart]');
        if (!$charts.length) {
            return;
        }

        var $tip    = null;
        var $active = null;

        // -- The tooltip

        function tip() {
            if (!$tip) {
                $tip = $('<div class="tssg-chart-tip" role="status" style="display:none"></div>').appendTo(document.body);
            }

            return $tip;
        }

        function isOpen() {
            return $tip !== null && $tip.is(':visible');
        }

        function rowsOf($target) {
            try {
                var rows = JSON.parse($target.attr('data-chart-tip') || '[]');

                return Array.isArray(rows) ? rows : [];
            } catch (e) {
                return [];
            }
        }

        // The key's class comes from the server; only the characters a
        // colour class is written in are kept.
        function fill($target) {
            var box  = tip().empty().get(0);
            var head = document.createElement('div');

            head.className   = 'tssg-chart-tip__label';
            head.textContent = $target.attr('data-chart-label') || '';
            box.appendChild(head);

            rowsOf($target).forEach(function (row) {
                var line   = document.createElement('div');
                var key    = document.createElement('span');
                var value  = document.createElement('strong');
                var series = document.createElement('span');

                line.className     = 'tssg-chart-tip__row';
                key.className      = 'tssg-chart-tip__key ' + String(row['class'] || '').replace(/[^a-z0-9-]/gi, '');
                value.textContent  = String(row.value || '');
                series.className   = 'tssg-chart-tip__series';
                series.textContent = String(row.series || '');

                line.appendChild(key);
                line.appendChild(value);
                line.appendChild(series);
                box.appendChild(line);
            });
        }

        // Beside the pointer, kept inside the window.
        function place(x, y) {
            var $box   = tip();
            var width  = $box.outerWidth();
            var height = $box.outerHeight();
            var left   = x + 14;
            var top    = y + 14;

            if (left + width > window.innerWidth - 8) {
                left = Math.max(8, x - width - 14);
            }
            if (top + height > window.innerHeight - 8) {
                top = Math.max(8, y - height - 14);
            }

            $box.css({ left: left + 'px', top: top + 'px' });
        }

        function crosshair($target, on) {
            var $line = $target.closest('svg').children('.tssg-chart__crosshair');
            var x     = $target.attr('data-chart-x');

            if (!$line.length) {
                return;
            }
            if (on && x) {
                $line.attr({ x1: x, x2: x }).show();
            } else {
                $line.hide();
            }
        }

        function close() {
            if ($active) {
                $active.removeClass('is-active');
                crosshair($active, false);
                $active = null;
            }
            if ($tip) {
                $tip.hide();
            }
        }

        function show($target, x, y) {
            if (!$active || $active.get(0) !== $target.get(0)) {
                close();
                $active = $target.addClass('is-active');
                crosshair($target, true);
                fill($target);
            }

            tip().show();
            place(x, y);
        }

        // -- Pointer and touch

        $charts.on('pointermove pointerdown', TARGETS, function (e) {
            show($(this), e.clientX, e.clientY);
        });

        $charts.on('pointerleave', function (e) {
            if (e.pointerType !== 'touch') {
                close();
            }
        });

        TSSGDom.dismissOnOutside({
            within: ['[data-report-chart]'],
            isOpen: isOpen,
            close:  close,
        });

        $(window).on('scroll resize', close);
    });
})(jQuery);

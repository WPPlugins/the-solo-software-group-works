// assets/js/admin/char-counter.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Live character counter for textareas.
 *
 * Finds all .tssg-char-counter elements and binds to their target
 * textarea (matched by data-target -> textarea's data-field attribute,
 * or by data-selector for a field that is not a model field).
 *
 * Status classes applied to the counter based on length thresholds:
 *   (none)   under warn limit
 *   is-warn  at or over warn, under max
 *   is-over  at or over max
 *   is-near  at or over data-near (warn when absent); a counter that
 *            carries is-quiet stays hidden until then
 *
 * Segment count is shown for SMS (160 chars per segment) once length
 * exceeds the warn threshold, unless data-segments is "0", the shape
 * for a field with one hard limit.
 *
 * Requires: jQuery
 */

(function (window, $) {
    'use strict';

    function initCounter($counter) {
        var target    = $counter.data('target');
        var selector  = $counter.data('selector');
        var warn      = parseInt($counter.data('warn'), 10) || 160;
        var max       = parseInt($counter.data('max'),  10) || 1600;
        var near      = parseInt($counter.data('near'), 10) || warn;
        var segments  = String($counter.data('segments')) !== '0';
        var $textarea = selector ? $(selector) : $('[data-field="' + target + '"]');
        if (!$textarea.length) return;

        var $current = $counter.find('.tssg-char-current');

        function update() {
            var len = $textarea.val().length;
            $current.text(len);

            $counter.removeClass('is-warn is-over');
            if (len >= max) {
                $counter.addClass('is-over');
            } else if (len >= warn) {
                $counter.addClass('is-warn');
            }
            $counter.toggleClass('is-near', len >= near);

            if (segments) updateSegments(len);
        }

        function updateSegments(len) {
            var $segments = $counter.find('.tssg-char-segments');

            if (len > warn) {
                var segs = Math.ceil(len / warn);
                var text = '(' + segs + ' segments)';

                if ($segments.length) {
                    $segments.text(text);
                } else {
                    $counter.append(
                        $('<span class="tssg-char-segments"></span>').text(' ' + text)
                    );
                }
            } else if ($segments.length) {
                $segments.remove();
            }
        }

        $textarea.on('input', update);
        update();
    }

    function initAll() {
        $('.tssg-char-counter').each(function () {
            var $c = $(this);
            if ($c.data('tssg-counter-init')) return;
            $c.data('tssg-counter-init', true);
            initCounter($c);
        });
    }

    $(initAll);
    $(document).on('tssg:components-loaded', initAll);

})(window, jQuery);

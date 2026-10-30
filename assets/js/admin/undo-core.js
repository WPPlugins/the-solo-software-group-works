// assets/js/admin/undo-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGUndo - undoable removal orchestrator.
 *
 * Runs a reversible (soft) delete, animates the element(s) out, and
 * shows a single undo toast. On undo inside the window the restore
 * runs and the element(s) return to their exact original spot;
 * otherwise the deletion stands.
 *
 * remove and restore are caller-supplied and each return a jQuery
 * thenable, so this module carries no AJAX action or payload detail.
 * For bulk operations whose server confirms only a subset, resolveNodes
 * maps the remove() result to the elements actually removed; everything
 * else stays put.
 *
 * Position is held by one comment-node marker per element, valid in
 * any container (including tbody), so order survives even when several
 * adjacent rows are removed together.
 *
 * run(opts):
 *   $nodes        jQuery               candidate element(s) (required)
 *   remove        fn -> thenable       server delete, resolves with data (required)
 *   restore       fn -> thenable       server restore (required)
 *   resolveNodes  fn(data) -> jQuery   element(s) to remove from the remove()
 *                                      result (default: $nodes)
 *   message       string | fn(data)    toast text (default 'Removed')
 *   duration      number               undo window in ms (default 5000)
 *   onRemoved     fn($set)             after element(s) leave the DOM
 *   onRestored    fn($set)             after element(s) return
 *   onRemoveFail  fn(res)              delete failed, nothing removed
 *   onRestoreFail fn(res)              restore failed, element(s) stay gone
 *
 * Requires: jQuery, TSSGToast
 */

(function (window, $) {
    'use strict';

    var FADE_MS        = 250;
    var DEFAULT_WINDOW = 5000;
    var FOLLOWING      = 4; // Node.DOCUMENT_POSITION_FOLLOWING

    function noop() {}

    // Stable document order so markers re-insert in sequence even when
    // the resolved set is out of order (e.g. checkbox selection).
    function docOrder($set) {
        return $set.toArray().sort(function (a, b) {
            if (a === b) return 0;
            return (a.compareDocumentPosition(b) & FOLLOWING) ? -1 : 1;
        });
    }

    function dropMarkers(slots) {
        slots.forEach(function (s) {
            if (s.marker.parentNode) s.marker.parentNode.removeChild(s.marker);
        });
    }

    function run(opts) {
        opts = opts || {};

        var $nodes = opts.$nodes;
        if (!$nodes || !$nodes.length
            || typeof opts.remove !== 'function'
            || typeof opts.restore !== 'function') {
            return;
        }

        var onRemoved     = opts.onRemoved     || noop;
        var onRestored    = opts.onRestored    || noop;
        var onRemoveFail  = opts.onRemoveFail  || noop;
        var onRestoreFail = opts.onRestoreFail || noop;
        var duration      = opts.duration || DEFAULT_WINDOW;

        opts.remove()
            .done(function (data) { detachAndToast(data); })
            .fail(function (res) { onRemoveFail(res); });

        function detachAndToast(data) {
            var $set = opts.resolveNodes ? opts.resolveNodes(data) : $nodes;
            if (!$set || !$set.length) {
                return;
            }

            var els = docOrder($set);

            // Drop a marker in front of each element before any detach,
            // so the original positions stay intact.
            var slots = els.map(function (el) {
                var marker = document.createComment('tssg-undo');
                el.parentNode.insertBefore(marker, el);
                return { el: el, marker: marker };
            });

            var settled      = false;
            var cleanupTimer = null;
            var label        = typeof opts.message === 'function'
                ? opts.message(data)
                : (opts.message || 'Removed');

            $(els).fadeOut(FADE_MS).promise().done(function () {
                els.forEach(function (el) {
                    if (el.parentNode) el.parentNode.removeChild(el);
                });
                onRemoved($set);

                window.TSSGToast.undo({
                    message:  label,
                    duration: duration,
                    onUndo:   doRestore,
                });

                cleanupTimer = window.setTimeout(function () {
                    if (settled) return;
                    settled = true;
                    dropMarkers(slots);
                }, duration + 500);
            });

            function doRestore($toast) {
                if (settled) return;
                settled = true;
                window.clearTimeout(cleanupTimer);

                opts.restore()
                    .done(function () {
                        slots.forEach(function (s) {
                            if (s.marker.parentNode) {
                                s.marker.parentNode.insertBefore(s.el, s.marker);
                                s.marker.parentNode.removeChild(s.marker);
                            }
                            $(s.el).css({ display: '', opacity: '' });
                        });
                        window.TSSGToast.dismiss($toast);
                        onRestored($set);
                    })
                    .fail(function (res) {
                        dropMarkers(slots);
                        window.TSSGToast.dismiss($toast);
                        onRestoreFail(res);
                    });
            }
        }
    }

    window.TSSGUndo = { run: run };

}(window, jQuery));

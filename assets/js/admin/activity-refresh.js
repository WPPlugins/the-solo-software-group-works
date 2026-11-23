// assets/js/admin/activity-refresh.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Sidebar panels that redraw in place after the page changes them.
 *
 * Handles:
 *   - The activity timeline. TSSGActivity.refresh() reads model-class
 *     and model-id from #tssg-activity-panel and swaps in the panel the
 *     server renders again; the tssg:activity-refresh event calls it.
 *   - App panels (REFRESH.md, App panel pattern). Every sidebar panel
 *     carrying data-panel-refresh dims (is-stale) the moment the page
 *     changes what it shows, is asked for again through its own action
 *     150 ms after the last save, line delete or its undo, region
 *     refresh, promo change, send or back-forward return, and is
 *     swapped whole. Only the newest answer for a panel paints. A panel
 *     nothing saved for settles once the page has been quiet, and a
 *     redraw that fails says so in the panel.
 *
 * Optional for consumer scripts: both are no-ops when the panels aren't
 * on the page.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps; TSSGSave where the page
 * autosaves
 */

(function ($) {
    'use strict';

    var PANEL_SEL = '.tssg-sidebar-panel[data-panel-refresh]';
    var DELAY     = 150;
    var QUIET     = 4000;
    var RECHECK   = 1000;
    var FAILED    = "Couldn't update this panel. Reload the page to see the latest.";
    var timer     = null;
    var settler   = null;
    var fetching  = 0;
    var editing   = null;
    var asked     = {};

    // -- App panels

    /** The page has changed what the panels show: dim them until they redraw. */
    function markStale() {
        $(PANEL_SEL).addClass('is-stale').attr('aria-busy', 'true');
    }

    /** The panel for an action as it is on the page now; a redraw replaced the one asked about. */
    function panelFor(action) {
        return $(PANEL_SEL).filter(function () {
            return String($(this).data('panel-refresh')) === action;
        }).first();
    }

    /**
     * A redraw that failed lifts the dim and says so at the top of the
     * panel, once, so a broken redraw never passes for a slow one.
     */
    function markFailed($panel) {
        $panel.removeClass('is-stale').removeAttr('aria-busy');
        if ($panel.find('[data-panel-refresh-failed]').length) return;

        var $notice = $('<div class="tssg-notice tssg-notice-warning" data-panel-refresh-failed></div>')
            .append($('<p></p>').text(FAILED));
        var $body  = $panel.children('.tssg-sidebar-panel-body').first();
        var $title = $body.children('.tssg-sidebar-panel-title').first();

        if ($title.length) {
            $notice.insertAfter($title);
        } else {
            $notice.prependTo($body.length ? $body : $panel);
        }
    }

    /**
     * Ask each marked panel's owner to draw it again. The answer replaces
     * the whole panel, marker included, so the next redraw finds it; an
     * empty answer takes the panel away (the person may no longer see it).
     */
    function redrawPanels() {
        timer = null;

        $(PANEL_SEL).each(function () {
            var $panel  = $(this);
            var action  = String($panel.data('panel-refresh') || '');
            var modelId = $panel.data('model-id');

            if (!action || !modelId) {
                $panel.removeClass('is-stale').removeAttr('aria-busy');
                return;
            }

            var seq = (asked[action] || 0) + 1;
            asked[action] = seq;
            fetching++;

            window.TSSGAjax.post(action, { model_id: modelId }, { silentFail: true })
                .done(function (data) {
                    if (asked[action] !== seq) return;

                    var $current = panelFor(action);
                    if (!data || typeof data.html !== 'string') {
                        markFailed($current);
                        return;
                    }

                    if (data.html === '') {
                        $current.remove();
                        return;
                    }

                    $current.replaceWith(data.html);
                })
                .fail(function () {
                    if (asked[action] === seq) markFailed(panelFor(action));
                })
                .always(function () {
                    fetching--;
                });
        });
    }

    /**
     * Redraw the app panels once the page settles: one request per burst.
     * Every caller follows a write the server has finished, so the panels
     * dim now and the request goes right after the burst.
     */
    function refreshPanels() {
        if (!$(PANEL_SEL).length) return;

        markStale();
        clearTimeout(timer);
        timer = setTimeout(redrawPanels, DELAY);
    }

    /**
     * A figure a panel shows is changing on the page, before any save. A
     * line saves when the person leaves the field, and that save redraws
     * the panel; until then the panel stays dimmed. When no save comes (a
     * value typed back to what it was), the panel is asked for once the
     * person has left the field, the page has been quiet past the
     * autosave's own wait and every save is done, so it never stays
     * dimmed.
     */
    function panelsChanging() {
        if (!$(PANEL_SEL).length) return;

        var focused = document.activeElement;
        editing = focused && $(focused).is('input, textarea, select') ? focused : null;

        markStale();
        clearTimeout(settler);
        settler = setTimeout(settle, QUIET);
    }

    function settle() {
        settler = null;
        if (!$(PANEL_SEL).filter('.is-stale').length) return;

        // A redraw already on its way settles the panel, and a field still
        // being edited has not saved yet; look again after either.
        if (timer || fetching > 0 || (editing && document.activeElement === editing)) {
            settler = setTimeout(settle, RECHECK);
            return;
        }

        editing = null;

        var save = window.TSSGSave;
        if (save && typeof save.whenIdle === 'function') {
            save.whenIdle().done(function () {
                if ($(PANEL_SEL).filter('.is-stale').length) refreshPanels();
            });
            return;
        }

        refreshPanels();
    }

    // -- Activity timeline

    window.TSSGActivity = {

        /**
         * Fetch and replace the activity panel. An action that logs
         * activity may have changed an app panel too (an invoice sent),
         * so those redraw as well.
         * @param {function} callback  Optional, fires after replace
         */
        refresh: function (callback) {
            refreshPanels();

            const $panel     = $('#tssg-activity-panel');
            const modelClass = $panel.data('model-class');
            const modelId    = $panel.data('model-id');

            if (!modelClass || !modelId) return;

            TSSGListOps.activityRefresh(modelClass, modelId)
                .done(function (data) {
                    if (!data || !data.html) return;

                    $('#tssg-activity-panel').replaceWith(data.html);

                    if (typeof callback === 'function') callback();
                });
        },

        refreshPanels: refreshPanels
    };

    // Bridge the documented `tssg:activity-refresh` event to refresh().
    $(document)
        .off('tssg:activity-refresh.tssgActivity')
        .on('tssg:activity-refresh.tssgActivity', function () {
            window.TSSGActivity.refresh();
        });

    // The page changed what a panel shows: a field or a line saved, a
    // line deleted or its delete undone, a region redrawn after a money
    // action, a promo applied or removed. A line or discount edited and
    // not yet saved only dims the panels: those events fire on every
    // keystroke. tssg:totals-recomputed is left out, since it also fires
    // on page load, and the redraw never goes through TSSGViewRefresh,
    // whose tssg:view-refreshed would start it again.
    $(document)
        .off('.tssgPanels')
        .on([
            'tssg:field-saved.tssgPanels',
            'tssg:li-deleted.tssgPanels',
            'tssg:li-restored.tssgPanels',
            'tssg:view-refreshed.tssgPanels',
            'tssg:promo-applied.tssgPanels',
            'tssg:promo-removed.tssgPanels',
        ].join(' '), refreshPanels)
        .on('tssg:line-item-changed.tssgPanels tssg:discount-changed.tssgPanels', panelsChanging);

    // A page restored from the back-forward cache shows what it showed
    // when it was left, and the panels may have changed since.
    $(window)
        .off('pageshow.tssgPanels')
        .on('pageshow.tssgPanels', function (e) {
            if (e.originalEvent && e.originalEvent.persisted) refreshPanels();
        });

})(jQuery);

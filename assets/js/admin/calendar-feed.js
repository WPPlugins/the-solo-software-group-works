// assets/js/admin/calendar-feed.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Calendar Feed panel on My Profile. Everything posts
 * tssg_calendar's feed_token route (CalendarHandler):
 *
 *   Turn on         -> op regenerate, then shows the new link
 *   Get a new link  -> op regenerate, confirmed first (the old link
 *                      stops working at once), then shows the link
 *   Turn off        -> op off, confirmed first
 *   [data-calendar-feed]
 *                   -> op detail (the switch) and op scope (a
 *                      manager's picker), autosaved through TSSGSave
 *                      with the house green check
 *
 * The root's data-feed-state is 'off', 'on' or 'link', and
 * settings.css shows each [data-feed-show] block in the states it
 * lists. Only the link's hash is stored, so the link itself is on
 * the page only as the answer that made it: 'link' is a state this
 * script reaches, never one the page renders.
 *
 * Nonces and the AJAX URL come from the global tssgNonces /
 * tssgHeaderData maps, so no per-page localization is needed.
 *
 * Requires: jQuery, TSSGAjax, TSSGSave
 */

jQuery(function ($) {
    'use strict';

    var $root = $('#tssg-calendar-feed');
    if (!$root.length) return;

    var ACTION = 'tssg_calendar';

    var $url    = $('#tssg-calendar-feed-url');
    var $status = $('#tssg-calendar-feed-status');

    function setState(state) {
        $root.attr('data-feed-state', state);
    }

    function flash(message) {
        $status.text(message || '');
    }

    function showLink(data) {
        $url.val(data.url || '');
        setState('link');
        flash(data.message);
    }

    // Turn on
    $root.on('click', '#tssg-calendar-feed-on', function (e) {
        e.preventDefault();
        var $btn = $(this);

        TSSGAjax.withBusy($btn, 'Turning on...', function () {
            return TSSGAjax.post(ACTION, { action_type: 'feed_token', op: 'regenerate' })
                .done(showLink);
        });
    });

    // Get a new link (confirm first -- the current link stops working)
    $root.on('click', '#tssg-calendar-feed-regenerate', function (e) {
        e.preventDefault();

        TSSGAjax.confirmPost(
            {
                title: 'Get a new feed link?',
                message: 'The current link stops working right away. Calendars subscribed to it stop updating until you add the new one.',
                confirmLabel: 'Get new link',
                confirmClass: 'tssg-modal-btn-warning'
            },
            ACTION,
            { action_type: 'feed_token', op: 'regenerate' }
        ).done(showLink);
    });

    // Turn off (confirm first)
    $root.on('click', '#tssg-calendar-feed-off', function (e) {
        e.preventDefault();

        TSSGAjax.confirmPost(
            {
                title: 'Turn off the calendar feed?',
                message: 'Its link stops working right away, and subscribed calendars stop updating.',
                confirmLabel: 'Turn off',
                confirmClass: 'tssg-modal-btn-warning'
            },
            ACTION,
            { action_type: 'feed_token', op: 'off' }
        ).done(function (data) {
            $url.val('');
            setState('off');
            flash(data.message);
        });
    });

    // The detail switch and a manager's scope picker. Serial, as the
    // calendar page's prefs are: the scope is written into the same
    // stored prefs array, so its saves go one at a time, in order.
    window.TSSGSave.bindSaveListeners({
        selector:   '[data-calendar-feed]',
        ajaxAction: ACTION,
        serial:     true,
        buildPayload: function ($f) {
            return {
                action_type: 'feed_token',
                op:          $f.attr('data-calendar-feed'),
                value:       window.TSSGSave.getFieldValue($f),
            };
        },
        getFieldKey: function ($f) {
            return 'calendar_feed_' + $f.attr('data-calendar-feed');
        },
    });
});

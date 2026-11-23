// assets/js/shared/tabs.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Tab group activation.
 *
 * Click a .tssg-tab-button to switch panels. Active panel gets the
 * .is-active class; others are hidden via the hidden attribute.
 *
 * Mobile (<=782px): the pill strip is sticky under the admin
 * header. --tssg-sticky-top carries the live header height so the
 * strip pins just below it. Tapping a pill centers it in the strip
 * and scrolls the page to the top of the tab content. The strip's
 * right-edge fade clears when scrolled to the end (is-scroll-end),
 * and its left edge fades once it is scrolled from its start
 * (is-scrolled).
 *
 * Deep linking: ?tab=<key> opens that tab on load; a #hash pointing
 * into a panel opens that panel's tab and scrolls to the element,
 * landing it just below the sticky chrome (header plus, on mobile,
 * the pill strip).
 *
 * URL sync (opt in with sync-url on x-tssg.tabs): the open tab is
 * written back into ?tab= so a refresh returns to it. Without it,
 * tab state lives only in the DOM and every reload falls back to
 * the default tab.
 *
 * Syncing also clears the hash, and that is the load-bearing half.
 * A hash is resolved ahead of ?tab= below, so a deep link like
 * #tssg-license stays in the address bar and re-opens System on
 * every later refresh no matter which pill was clicked since.
 *
 * Requires: jQuery
 */

(function ($) {
    'use strict';

    var mobileQuery = window.matchMedia('(max-width: 782px)');

    function isMobile() {
        return mobileQuery.matches;
    }

    /**
     * Height of any sticky chrome pinned to the top of the viewport,
     * so a scroll target lands just below it rather than behind it.
     * The tssg admin header sticks at top:0 on mobile and top:32px
     * (under the WP admin bar) on desktop, so its own top offset
     * already accounts for the admin bar.
     */
    function stickyOffset() {
        const $hdr = $('#tssg-admin-header');
        if ($hdr.length) {
            return $hdr.outerHeight() + (parseInt($hdr.css('top'), 10) || 0);
        }
        const $bar = $('#wpadminbar');
        return $bar.length ? $bar.outerHeight() : 0;
    }

    /**
     * Sticky chrome for scroll targets inside a tab group: the
     * header plus, on mobile, the pinned pill strip.
     */
    function chromeOffset($container) {
        var offset = stickyOffset();

        if (isMobile() && $container && $container.length) {
            var $nav = $container.find('.tssg-tabs-nav');
            if ($nav.length) {
                offset += $nav.outerHeight();
            }
        }

        return offset;
    }

    /**
     * Publish the header height as --tssg-sticky-top so the mobile
     * pill strip pins just under it. The header height is dynamic
     * (it can wrap), so re-set on resize.
     */
    function setStickyTop() {
        document.documentElement.style.setProperty(
            '--tssg-sticky-top',
            stickyOffset() + 'px'
        );
    }

    /**
     * The strip's right-edge fade signals more pills off-screen;
     * at the end of the scroll range there is nothing to hint at,
     * so the fade clears. Scrolled away from its start the strip
     * cuts a pill at its left edge as well, and that edge fades
     * the same way.
     */
    function updateNavFade($nav) {
        var el = $nav.get(0);
        if (!el) {
            return;
        }

        var atEnd = el.scrollLeft + el.clientWidth >= el.scrollWidth - 1;
        $nav.toggleClass('is-scroll-end', atEnd)
            .toggleClass('is-scrolled', el.scrollLeft > 1);
    }

    function updateAllNavFades() {
        $('.tssg-tabs-nav').each(function () {
            updateNavFade($(this));
        });
    }

    /**
     * Write the open tab into the query string, replacing the
     * current entry so tab switching does not fill the back
     * button. The hash goes with it: it points into the panel
     * being left behind.
     */
    function writeTabToUrl($container, key) {
        if ($container.attr('data-url-sync') !== '1') {
            return;
        }
        if (!window.history || !window.history.replaceState || !key) {
            return;
        }

        var url = new URL(window.location.href);

        if (url.searchParams.get('tab') === key && url.hash === '') {
            return;
        }

        url.searchParams.set('tab', key);
        url.hash = '';

        window.history.replaceState(null, '', url.toString());
    }

    function scrollToContent($container) {
        var $content = $container.find('.tssg-tabs-content');
        if (!$content.length) {
            return;
        }

        var top = $content.offset().top - chromeOffset($container) - 8;
        $('html, body').animate({ scrollTop: top }, 250);
    }

    function initTabs() {
        $('.tssg-tabs').each(function () {
            const $container = $(this);
            const $buttons   = $container.find('.tssg-tab-button');
            const $panels    = $container.find('.tssg-tab-panel');
            const $nav       = $container.find('.tssg-tabs-nav');

            $nav.on('scroll', function () {
                updateNavFade($nav);
            });
            updateNavFade($nav);

            $buttons.on('click', function () {
                const targetTab = $(this).data('tab');

                $buttons
                    .removeClass('is-active active')
                    .attr('aria-selected', 'false');
                $(this)
                    .addClass('is-active active')
                    .attr('aria-selected', 'true');

                $panels.each(function () {
                    const isMatch = $(this).data('panel') === targetTab;
                    $(this)
                        .toggleClass('is-active active', isMatch)
                        .prop('hidden', !isMatch);
                });

                writeTabToUrl($container, targetTab);

                if (isMobile()) {
                    this.scrollIntoView({
                        behavior: 'smooth',
                        inline: 'center',
                        block: 'nearest'
                    });
                    scrollToContent($container);
                }
            });
        });
    }

    function activateFromUrl() {
        const hash = window.location.hash || '';
        let $target = $();
        let key     = '';

        // Only treat a simple #id as a scroll target. Anything else
        // is not a usable selector and is ignored.
        if (/^#[\w-]+$/.test(hash)) {
            $target = $(hash);
            if ($target.length) {
                key = $target.closest('.tssg-tab-panel').data('panel') || '';
            }
        }

        if (!key) {
            const m = window.location.search.match(/[?&]tab=([^&#]+)/);
            if (m) {
                key = decodeURIComponent(m[1]);
            }
        }

        if (!key) {
            return;
        }

        const $container = $target.length
            ? $target.closest('.tssg-tabs')
            : $('.tssg-tabs').first();
        if (!$container.length) {
            return;
        }

        const $buttons = $container.find('.tssg-tab-button');
        const $panels  = $container.find('.tssg-tab-panel');
        const $btn     = $buttons.filter('[data-tab="' + key + '"]');
        if (!$btn.length) {
            return;
        }

        $buttons.removeClass('is-active active').attr('aria-selected', 'false');
        $btn.addClass('is-active active').attr('aria-selected', 'true');
        $panels.each(function () {
            const isMatch = $(this).data('panel') === key;
            $(this).toggleClass('is-active active', isMatch).prop('hidden', !isMatch);
        });

        if (isMobile()) {
            $btn.get(0).scrollIntoView({ inline: 'center', block: 'nearest' });
        }

        if ($target.length) {
            window.setTimeout(function () {
                const top = $target.offset().top - chromeOffset($container) - 20;
                $('html, body').animate({ scrollTop: top }, 300);

                // Only once the scroll is under way, because
                // writeTabToUrl drops the hash and the target is
                // read from it above. Doing it here means the
                // deep link works and the next refresh still
                // lands on the tab rather than back on this one.
                writeTabToUrl($container, key);
            }, 80);
            return;
        }

        writeTabToUrl($container, key);
    }

    $(document).ready(function () {
        setStickyTop();
        initTabs();
        activateFromUrl();

        var resizeTimer = null;
        $(window).on('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                setStickyTop();
                updateAllNavFades();
            }, 150);
        });
    });

})(jQuery);

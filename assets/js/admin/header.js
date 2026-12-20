// assets/js/admin/header.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Solo Software Group Works Pro - Admin header.
 *
 * Responsibilities:
 *   1. Add New dropdown      open/close, outside-click dismiss
 *   2. Mobile "More" nav     overflow items collapse into a More dropdown
 *   3. App grid, nav and account menus: dismissal and open-state reset
 *   4. Last Saved indicator  listens to tssg:field-saved, formats timestamps
 *   5. window.TSSGModal      global confirm/alert API replacing native confirm()
 *   6. Header trash / restore + resend actions
 *
 * Dependencies:
 *   jQuery (WP bundled)
 *   TSSGDom                  scroll lock and outside-click dismissal
 *   tssgHeaderData           ajaxurl, localized by GlobalAssets
 *   TSSGAjax                 posts with the per-action nonce from tssgNonces
 *   TSSGSave                 optional; Done and the back link wait on
 *                            its whenIdle() where the page autosaves
 *   TSSGOverlayStack         optional; an Escape that closes the modal
 *                            is marked so the overlay beneath stays open,
 *                            and a confirm opened with history: true
 *                            joins the stack
 *
 * Events consumed:
 *   tssg:field-saved         emitted by model-save.js after each successful field save
 *
 * Events emitted:
 *   tssg:modal-opened        after modal becomes visible
 *   tssg:modal-confirmed     after user clicks confirm
 *   tssg:modal-cancelled     after user dismisses / cancels
 */

(function ($) {
    'use strict';

    // ---------------------------------------------------------------
    // 1. Add New dropdown
    // ---------------------------------------------------------------

    const $addNewBtn      = $('#tssg-add-new-btn');
    const $addNewDropdown = $('#tssg-add-new-dropdown');
    const $addNewWrap     = $('#tssg-add-new-wrap');

    function openAddNew() {
        $addNewDropdown.prop('hidden', false);
        $addNewBtn.attr('aria-expanded', 'true');
    }

    function closeAddNew() {
        $addNewDropdown.prop('hidden', true);
        $addNewBtn.attr('aria-expanded', 'false');
    }

    function toggleAddNew() {
        $addNewDropdown.prop('hidden') ? openAddNew() : closeAddNew();
    }

    if ($addNewBtn.length) {
        $addNewBtn.on('click', toggleAddNew);

        TSSGDom.dismissOnOutside({
            within: $addNewWrap,
            isOpen: function () { return !$addNewDropdown.prop('hidden'); },
            close:  closeAddNew,
        });
    }

    // ---------------------------------------------------------------
    // 2. Mobile "More" nav overflow
    //
    // Center-nav items that don't fit collapse into a More dropdown.
    // Recomputed on load, resize, and orientation change. Separators
    // are never moved into the dropdown; trailing ones are trimmed so
    // the bar never ends on a dangling divider.
    // ---------------------------------------------------------------

    $(function () {
        const nav      = document.querySelector('.tssg-nav-center');
        const wrap     = document.getElementById('tssg-nav-more-wrap');
        const btn      = document.getElementById('tssg-nav-more-btn');
        const dropdown = document.getElementById('tssg-nav-more-dropdown');

        if (!nav || !wrap || !btn || !dropdown) {
            return;
        }

        // Original order of every nav child (links + separators),
        // captured once so each pass starts from a clean slate.
        const originalChildren = Array.prototype.slice.call(nav.children);

        function navItems() {
            return originalChildren.filter(function (el) {
                return el.classList.contains('tssg-nav-item');
            });
        }

        // Right edge of the element's content box (excludes right padding).
        function contentRight(el) {
            const pad = parseFloat(window.getComputedStyle(el).paddingRight) || 0;
            return el.getBoundingClientRect().right - pad;
        }

        function closeMore() {
            dropdown.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
        }

        function resetToNav() {
            originalChildren.forEach(function (el) {
                nav.appendChild(el);
            });
            wrap.classList.remove('is-visible');
        }

        function trimTrailingSeparators() {
            let last = nav.lastElementChild;
            while (last && last.classList.contains('tssg-nav-sep')) {
                nav.removeChild(last);
                last = nav.lastElementChild;
            }
        }

        function layout() {
            closeMore();
            resetToNav();

            const items = navItems();
            if (!items.length) {
                return;
            }

            // Fits without a More button: nothing to collapse.
            if (items[items.length - 1].getBoundingClientRect().right
                <= contentRight(nav) + 1) {
                return;
            }

            // Reveal the button, then measure against the reduced width.
            wrap.classList.add('is-visible');
            const limit = contentRight(nav);

            let cut = -1;
            for (let i = 0; i < items.length; i++) {
                if (items[i].getBoundingClientRect().right > limit + 1) {
                    cut = i;
                    break;
                }
            }

            if (cut === -1) {
                wrap.classList.remove('is-visible');
                return;
            }

            for (let j = cut; j < items.length; j++) {
                dropdown.appendChild(items[j]);
            }

            trimTrailingSeparators();
        }

        $(btn).on('click', function () {
            const isHidden = dropdown.hidden;
            dropdown.hidden = !isHidden;
            btn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
        });

        TSSGDom.dismissOnOutside({
            within: wrap,
            isOpen: function () { return !dropdown.hidden; },
            close:  closeMore,
        });

        let resizeTimer = null;
        $(window).on('resize orientationchange', function () {
            if (resizeTimer) {
                clearTimeout(resizeTimer);
            }
            resizeTimer = setTimeout(layout, 150);
        });

        // A ready handler can run after the page has loaded, and a load
        // binding made then never runs.
        if (document.readyState !== 'complete') {
            $(window).on('load', layout);
        }

        layout();
    });

    // ---------------------------------------------------------------
    // 3. App grid, nav and account menus
    //
    // All are <details>. Browsers restore their open state on reload
    // and on a back-forward restore, so a menu left open before a
    // redirect reopens on the page it lands on. Every entry to the
    // page starts them closed instead.
    //
    // The nav menu holds one of the two account panels and one of
    // the two app grids, so a panel opened inside it closes with the
    // menu that carried it. On phones the grid is a sheet behind a
    // backdrop, and a tap on the backdrop closes it as well.
    // ---------------------------------------------------------------

    const NAV_MENU_SEL = '#tssg-nav-menu-wrap';
    const ACCOUNT_SEL  = '.tssg-account-wrap';
    const APP_GRID_SEL = '.tssg-app-grid-wrap';

    function closeDisclosure(selector) {
        $(selector).removeAttr('open');
    }

    function resetDisclosures() {
        closeDisclosure(NAV_MENU_SEL);
        closeDisclosure(ACCOUNT_SEL);
        closeDisclosure(APP_GRID_SEL);
    }

    // The room the open menu has: from where it hangs to the foot of
    // the screen, less a margin. The menu scrolls inside that height
    // (header.css), so its last rows are in reach on any phone.
    function fitNavMenu() {
        const menu = document.querySelector(NAV_MENU_SEL + ' .tssg-nav-menu-dropdown');
        if (!menu) return;

        const room = Math.max(160, window.innerHeight - menu.getBoundingClientRect().top - 8);
        menu.style.setProperty('--tssg-menu-room', room + 'px');
    }

    $(function () {
        resetDisclosures();

        $(NAV_MENU_SEL).on('toggle', function () {
            if (!this.open) {
                closeDisclosure(ACCOUNT_SEL);
                closeDisclosure(APP_GRID_SEL);
                return;
            }

            fitNavMenu();
        });

        // The account row opens in place at the foot of the menu:
        // bring what it opened into view inside the menu's scroll.
        // A details' toggle does not bubble, so it is bound on the
        // row itself.
        $(NAV_MENU_SEL).find(ACCOUNT_SEL).on('toggle', function () {
            if (this.open && this.scrollIntoView) {
                this.scrollIntoView({ block: 'nearest' });
            }
        });

        $(window).on('resize orientationchange', function () {
            if ($(NAV_MENU_SEL).is('[open]')) fitNavMenu();
        });

        $('#tssg-admin-header').on('click', '[data-app-grid-close]', function () {
            closeDisclosure(APP_GRID_SEL);
        });

        TSSGDom.dismissOnOutside({
            within: NAV_MENU_SEL,
            isOpen: function () { return $(NAV_MENU_SEL).is('[open]'); },
            close:  function () { closeDisclosure(NAV_MENU_SEL); },
        });

        TSSGDom.dismissOnOutside({
            within: ACCOUNT_SEL,
            isOpen: function () { return $(ACCOUNT_SEL).is('[open]'); },
            close:  function () { closeDisclosure(ACCOUNT_SEL); },
        });

        TSSGDom.dismissOnOutside({
            within: APP_GRID_SEL,
            isOpen: function () { return $(APP_GRID_SEL).is('[open]'); },
            close:  function () { closeDisclosure(APP_GRID_SEL); },
        });
    });

    $(window).on('pageshow', resetDisclosures);

    // -- Navigation feedback
    //
    // Add New, the entries in its dropdown, Done and the back link all
    // load another page. Between the tap and the new page painting
    // there is nothing to tell the user the tap landed, which on a slow
    // connection reads as a dead control and invites a second tap.
    // Marking the control holds its pressed colour for that gap.
    //
    // The class goes with the page. On a back-navigation the bfcache
    // hands back the old DOM, so pageshow clears it.

    const PENDING_SEL = '.tssg-add-new-btn--direct, '
        + '.tssg-add-new-option';

    // The back link and Done are real links, so a modified or middle
    // click keeps its native new-tab behaviour. A plain click asks the
    // page first (tssg:before-leave, which a page cancels to hold the
    // person, as the account page does while an account has no name),
    // then waits for the page's saves and marks the control while it
    // leaves this tab.
    const LEAVE_SEL = '.tssg-context-back, #tssg-header-done-btn';

    $(document).on('click', PENDING_SEL, function () {
        $(this).addClass('is-pending');
    });

    // Leaving an autosave page waits for its saves: a typed value is
    // still in its debounce, or a request is still out. beforeLeave()
    // sends the first, waits for both, then sends the page's parting
    // request if it has one. A page without save-core has nothing to
    // wait for and leaves at once.
    function afterSaves(go) {
        const save = window.TSSGSave;

        if (save && typeof save.beforeLeave === 'function') {
            save.beforeLeave().always(go);
            return;
        }

        go();
    }

    $(document).on('click', LEAVE_SEL, function (e) {
        const href = $(this).attr('href');

        if (!href) return;
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        e.preventDefault();

        const leave = $.Event('tssg:before-leave', { href: href });
        $(this).trigger(leave);
        if (leave.isDefaultPrevented()) return;

        $(this).addClass('is-pending');

        afterSaves(function () { window.location.href = href; });
    });

    $(window).on('pageshow', function () {
        $(PENDING_SEL + ', ' + LEAVE_SEL).removeClass('is-pending');
    });

    // ---------------------------------------------------------------
    // 4. Last Saved indicator
    // ---------------------------------------------------------------

    const $lastSaved     = $('#tssg-last-saved');
    const $lastSavedText = $lastSaved.find('.tssg-last-saved-text');

    let lastSavedTimestamp = null;
    let lastSavedInterval  = null;

    function formatRelativeTime(ts) {
        if (!ts) return '';

        const diff = Math.floor(Date.now() / 1000) - ts;

        if (diff < 10)    return 'just now';
        if (diff < 60)    return diff + 's ago';
        if (diff < 3600)  return Math.floor(diff / 60)   + 'm ago';
        if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';

        return new Date(ts * 1000).toLocaleDateString(undefined, {
            month: 'short', day: 'numeric',
        });
    }

    function renderLastSaved() {
        if (!lastSavedTimestamp) return;
        $lastSavedText.text('Last saved ' + formatRelativeTime(lastSavedTimestamp));
        $lastSaved.addClass('has-timestamp');
    }

    function recordSave() {
        lastSavedTimestamp = Math.floor(Date.now() / 1000);
        $lastSavedText.text('Last saved just now');
        $lastSaved.addClass('has-timestamp just-saved');
        setTimeout(function () { $lastSaved.removeClass('just-saved'); }, 1800);
    }

    if ($lastSaved.length) {
        const $tsEl = $lastSaved.find('[data-timestamp]');
        if ($tsEl.length) {
            const ts = parseInt($tsEl.data('timestamp'), 10);
            if (ts) {
                lastSavedTimestamp = ts;
                renderLastSaved();
            }
        }

        lastSavedInterval = setInterval(renderLastSaved, 30000);
        $(document).on('tssg:field-saved', recordSave);
    }

    // ---------------------------------------------------------------
    // 5. window.TSSGModal - global confirm / alert API
    // ---------------------------------------------------------------

    const $modal         = $('#tssg-confirm-modal');
    const $modalTitle    = $('#tssg-modal-title');
    const $modalMessage  = $('#tssg-modal-message');
    const $modalConfirm  = $('#tssg-modal-confirm');
    const $modalCancel   = $('#tssg-modal-cancel');
    const $modalClose    = $('#tssg-modal-close');
    const $modalBackdrop = $('#tssg-modal-backdrop');

    let _onConfirm = null;
    let _onCancel  = null;

    // An opt-in history entry (opts.history): the open's place in
    // TSSGOverlayStack, whether its entry is pushed yet, and a close's
    // step back over it until that lands.
    const OVERLAY_ID   = 'tssg-confirm-modal';
    const BACK_WAIT_MS = 500;

    let _stacked  = false;
    let _pushed   = false;
    let _depth    = 0;
    let _stepping = null;

    /**
     * Open the modal.
     *
     * @param {Object}   opts
     * @param {string}   opts.title          Header text
     * @param {string}   opts.message        Body copy
     * @param {string}  [opts.messageClass]  Extra class on the body copy,
     *                                       e.g. 'tssg-modal-notes'
     * @param {string}  [opts.confirmLabel]  Confirm button (default 'Confirm')
     * @param {string}  [opts.confirmClass]  'tssg-modal-btn-danger' (default)
     *                                       | 'tssg-modal-btn-warning'
     *                                       | 'tssg-modal-btn-primary'
     * @param {Function}[opts.onConfirm]
     * @param {Function}[opts.onCancel]
     * @param {boolean} [opts.history]       Join the overlay stack, so
     *                                       Back cancels the modal like
     *                                       its X. The callback then runs
     *                                       once the step back over its
     *                                       entry has landed, never
     *                                       before. Off by default: the
     *                                       callbacks run at once.
     * @param {boolean} [opts._alertMode]    Internal: hides Cancel
     */
    function openModal(opts) {
        // Graceful fallback when the modal component isn't on the page
        if (!$modal.length) {
            if (opts._alertMode) {
                window.alert(opts.message || '');
                if (typeof opts.onConfirm === 'function') opts.onConfirm();
            } else if (window.confirm(opts.message || 'Confirm?')) {
                if (typeof opts.onConfirm === 'function') opts.onConfirm();
            } else if (typeof opts.onCancel === 'function') {
                opts.onCancel();
            }
            return;
        }

        $modalTitle.text(opts.title || 'Confirm');

        $modalMessage
            .removeClass()
            .addClass('tssg-modal-message')
            .addClass(opts.messageClass || '')
            .text(opts.message || '');

        $modalConfirm
            .text(opts.confirmLabel || 'Confirm')
            .removeClass('tssg-modal-btn-danger tssg-modal-btn-warning tssg-modal-btn-primary')
            .addClass(opts.confirmClass || 'tssg-modal-btn-danger');

        $modalCancel
            .text(opts.cancelLabel || 'Cancel')
            .toggle(opts._alertMode !== true);

        _onConfirm = opts.onConfirm || null;
        _onCancel  = opts.onCancel  || null;

        $modal.prop('hidden', false);
        if (opts.history === true) enterStack();
        TSSGDom.lockBodyScroll(true);
        setTimeout(function () { $modalConfirm.focus(); }, 50);

        $(document).trigger('tssg:modal-opened');
    }

    // One entry per open. Reopened before the last close's step back
    // has landed, the new entry waits for it, or that step would take
    // the new one.
    function enterStack() {
        const stack = window.TSSGOverlayStack;
        if (!stack || _stacked) return;

        _stacked = true;
        _depth   = stack.push(OVERLAY_ID);

        if (_stepping) {
            _stepping.done(pushEntry);
        } else {
            pushEntry();
        }
    }

    function pushEntry() {
        if (!_stacked || _pushed) return;
        history.pushState({ tssgOverlay: OVERLAY_ID, depth: _depth }, '');
        _pushed = true;
    }

    // Step back over the entry. Resolves on the popstate that follows,
    // or after BACK_WAIT_MS, whichever comes first.
    function stepBack() {
        const step = $.Deferred();
        let timer  = 0;

        function landed() {
            window.removeEventListener('popstate', landed);
            window.clearTimeout(timer);
            if (_stepping === step) _stepping = null;
            step.resolve();
        }

        _stepping = step;
        window.addEventListener('popstate', landed);
        timer = window.setTimeout(landed, BACK_WAIT_MS);
        history.back();

        return step.promise();
    }

    // Returns the step back over the modal's history entry, or null
    // when it holds none (the default) or Back already took it.
    function closeModal(confirmed, fromPopstate) {
        if (!$modal.length) return null;

        $modal.prop('hidden', true);

        // A sheet or form modal still open beneath keeps the body
        // locked; only the last overlay out releases it.
        const stack = window.TSSGOverlayStack;
        let step    = null;

        if (_stacked) {
            stack.remove(OVERLAY_ID);
            if (_pushed && fromPopstate !== true) step = stepBack();
            _stacked = false;
            _pushed  = false;
        }

        TSSGDom.lockBodyScroll(!!stack && stack.depth() > 0);

        $(document).trigger(confirmed ? 'tssg:modal-confirmed' : 'tssg:modal-cancelled');

        _onConfirm = null;
        _onCancel  = null;

        return step;
    }

    // A callback runs at once, or after the close's step back lands.
    function after(step, cb) {
        if (typeof cb !== 'function') return;
        if (step) {
            step.done(cb);
        } else {
            cb();
        }
    }

    if ($modal.length) {
        $modalConfirm.on('click', function () {
            const cb = _onConfirm;
            after(closeModal(true), cb);
        });

        $modalCancel.on('click', cancelModalClick);
        $modalClose.on('click', cancelModalClick);
        $modalBackdrop.on('click', cancelModalClick);

        // The modal sits above every overlay, so its Escape is the
        // one that counts: marking the event keeps a sheet or form
        // modal beneath it from closing on the same press.
        $(document).on('keydown', function (e) {
            if ($modal.prop('hidden') || e.key !== 'Escape') return;

            const stack = window.TSSGOverlayStack;
            if (stack && typeof stack.markEscapeHandled === 'function') {
                stack.markEscapeHandled(e);
            }

            cancelModalClick();
        });

        // Back cancels a confirm on the stack, as its X would, when the
        // state popped to sits below its entry. Its own step back finds
        // it closed.
        window.addEventListener('popstate', function (e) {
            if (!_pushed || $modal.prop('hidden')) return;

            const popped = (e.state && typeof e.state.depth === 'number') ? e.state.depth : 0;
            if (popped >= _depth) return;

            const cb = _onCancel;
            closeModal(false, true);
            if (typeof cb === 'function') cb();
        });
    }

    function cancelModalClick() {
        const cb = _onCancel;
        after(closeModal(false), cb);
    }

    window.TSSGModal = {
        confirm: function (opts) {
            openModal(opts);
        },

        /**
         * Informational alert with no Cancel button.
         */
        alert: function (opts) {
            openModal({
                title:        opts.title        || 'Notice',
                message:      opts.message      || '',
                confirmLabel: opts.confirmLabel || 'OK',
                confirmClass: opts.confirmClass || 'tssg-modal-btn-primary',
                onConfirm:    opts.onClose      || null,
                _alertMode:   true,
            });
        },

        close: function () { closeModal(false); },
    };

    // ---------------------------------------------------------------
    // 6. Header trash / restore + resend
    //
    // All AJAX routes through TSSGListOps. TSSGListOps may load AFTER
    // header.js, so we defer the lookup to the click handler rather
    // than capturing at module load.
    // ---------------------------------------------------------------

    function listOps() {
        return window.TSSGListOps;
    }

    // -- Soft delete from edit-page header

    $(document).on('click', '#tssg-header-trash-btn', function () {
        const $btn       = $(this);
        const id         = $btn.data('id');
        const modelClass = $btn.data('model-class');
        const listUrl    = $btn.data('list-url') || 'admin.php';
        const title      = $btn.data('title') || 'this record';

        if (!listOps()) return;

        TSSGModal.confirm({
            title:        'Move to Trash',
            message:      'Move "' + title + '" to Trash? You can restore it later from the list page.',
            confirmLabel: 'Move to Trash',
            confirmClass: 'tssg-modal-btn-warning',
            onConfirm: function () {
                $btn.prop('disabled', true);
                listOps().softDeleteOne(modelClass, id)
                    .done(function () { window.location.href = listUrl; })
                    .fail(function () { $btn.prop('disabled', false); });
            },
        });
    });

    // -- Restore from edit-page header (record is in trash)
    //
    // No confirm: restore is reversible and the page returning to its
    // editable state is the feedback. The reload discards any toast,
    // so the flash flag leaves the result waiting on the other side.

    $(document).on('click', '#tssg-header-restore-btn', function () {
        const $btn       = $(this);
        const id         = $btn.data('id');
        const modelClass = $btn.data('model-class');

        if (!listOps()) return;

        $btn.prop('disabled', true);

        listOps().restore(modelClass, [id], { flash: true })
            .done(function () { location.reload(); })
            .fail(function () { $btn.prop('disabled', false); });
    });

    // -- Resend (sent log view page)

    $(document).on('click', '.tssg-resend-btn', function () {
        const $btn  = $(this);
        const id    = $btn.data('id');
        if (!id) return;

        TSSGModal.confirm({
            title:        'Resend Message',
            message:      'Resend this message to the original recipient?',
            confirmLabel: 'Resend',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () {
                const $label = $btn.find('.tssg-context-action-label');
                $btn.prop('disabled', true);
                window.TSSGAjax.busyLabel($label, 'Sending...');

                TSSGAjax.post('tssg_bulk_resend', { ids: [id] }, { silentFail: true })
                    .done(function (d) {
                        // One message, so it was sent or it was not,
                        // and the server's reason says why not.
                        if (!d.sent) {
                            TSSGModal.alert({ title: 'Not sent', message: (d.reasons && d.reasons[0]) || d.message });
                            return;
                        }

                        TSSGModal.alert({ title: 'Resend Complete', message: d.message });
                    })
                    .fail(function () {
                        TSSGModal.alert({
                            title:   'Resend Failed',
                            message: 'Could not resend the message. Please try again.',
                        });
                    })
                    .always(function () {
                        $label.text('Resend');
                        $btn.prop('disabled', false);
                    });
            },
        });
    });

}(jQuery));

// assets/js/admin/reauth.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGReauth - asking for the WordPress password again before
 * something sensitive (Utils\Reauth, x-tssg.password-again).
 *
 * A handler that needs the password fresh refuses with reauth in
 * its answer. guard() makes the request, and on that refusal opens
 * the prompt, has ReauthHandler check what was typed and makes the
 * request again, so the caller hears only the answer that counts. A
 * right password holds ten minutes in this session: a second
 * guarded request inside that time is not asked.
 *
 * Handles:
 *   - the prompt, a TSSGFormModal on the overlay stack, so Escape
 *     and Back close it and nothing beneath it
 *   - Cancel, the X, the backdrop, Escape and Back, all of which
 *     hand the caller the refusal with 'cancelled' as its status
 *   - several guarded requests refused at once, which share one
 *     prompt
 *   - focus, back to where it was once the prompt is gone
 *
 * The password is read from its field at the press, sent as hex
 * (TSSGAjax.hexOf) and cleared from the field whenever the prompt
 * closes or a try fails.
 *
 * Public API (window.TSSGReauth):
 *   guard(fn)  fn makes the request and returns it, a TSSGAjax
 *              thenable or a jqXHR. Returns a promise that settles
 *              as the request does, with the request's own
 *              arguments: done(data, res) and
 *              fail(res, textStatus, jqXHR) for a TSSGAjax one
 *   ask()      open the prompt on its own; a promise, resolved once
 *              the password is confirmed and rejected when the
 *              prompt is closed without one
 *
 * Requires: jQuery, TSSGAjax, TSSGFormModal
 */

(function (window, $) {
    'use strict';

    var ACTION = 'tssg_reauth';

    // How long a prompt closed by hand waits for the step back over
    // its own history entry before the callers hear of it, as
    // TSSGFormModal's close() waits; and how recent a popstate makes
    // the close the browser's Back itself, whose entry is gone.
    var BACK_WAIT_MS = 500;
    var POPPED_MS    = 100;

    var modal     = null;   // the prompt's TSSGFormModal, bound on first use
    var $input    = $();
    var $submit   = $();
    var pending   = null;   // the Deferred every waiting guard shares
    var confirmed = false;  // the prompt is closing on a right password
    var opener    = null;   // where focus was as the prompt opened
    var poppedAt  = 0;      // when history last stepped

    window.addEventListener('popstate', function () { poppedAt = Date.now(); });

    // -- The prompt

    function prompt() {
        if (modal) return modal;

        var $modal = $('#tssg-password-again');
        if (!$modal.length) return null;

        $input  = $modal.find('[data-password-again-input]');
        $submit = $modal.find('[data-password-again-submit]');

        modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $modal.find('[data-password-again-backdrop]'),
            closeBtn:    $modal.find('[data-password-again-close]'),
            cancelBtn:   $modal.find('[data-password-again-cancel]'),
            submitBtn:   $submit,
            feedback:    $('#tssg-password-again-feedback'),
            focusOnOpen: $input,
            resetForm:   function () { $input.val(''); },
            onSubmit:    submit,
            history:     true,
            id:          'tssg-password-again',
        });

        $input.on('keydown', function (e) {
            if (e.key !== 'Enter' || $submit.prop('disabled')) return;

            e.preventDefault();
            submit(modal);
        });

        // Every way out (Cancel, the X, the backdrop, Escape, Back)
        // ends in the modal hiding, so that is what is watched.
        new window.MutationObserver(function () {
            if ($modal.prop('hidden')) closed();
        }).observe($modal[0], { attributes: true, attributeFilter: ['hidden'] });

        return modal;
    }

    function submit(api) {
        var password = String($input.val() || '');

        if (password === '') {
            api.feedback('Type your password.', 'error');
            $input.trigger('focus');
            return;
        }

        api.busy('Checking...');

        window.TSSGAjax.post(ACTION, { password_hex: window.TSSGAjax.hexOf(password) }, { silentFail: true })
            .done(function () {
                confirmed = true;
                api.close().always(settle);
            })
            .fail(function (res) {
                api.busy(false);
                api.feedback(window.TSSGAjax.message(res, 'Could not check your password. Try again.'), 'error');
                $input.val('').trigger('focus');
            });
    }

    // The prompt hid. With a right password, settle() follows from
    // the close itself. Without one that is a refusal to answer, said
    // once the step back over the prompt's history entry has landed,
    // so an overlay a caller opens next does not push an entry that
    // step would take.
    function closed() {
        $input.val('');

        if (confirmed) return;

        if (Date.now() - poppedAt < POPPED_MS) {
            settle();
            return;
        }

        var timer = 0;

        function landed() {
            window.removeEventListener('popstate', landed);
            window.clearTimeout(timer);
            settle();
        }

        window.addEventListener('popstate', landed);
        timer = window.setTimeout(landed, BACK_WAIT_MS);
    }

    function settle() {
        var waiting = pending;
        var right   = confirmed;
        var back    = opener;

        pending   = null;
        confirmed = false;
        opener    = null;

        if (back && back !== document.body && $.contains(document.documentElement, back)) back.focus();
        if (!waiting) return;

        if (right) {
            waiting.resolve();
        } else {
            waiting.reject();
        }
    }

    function ask() {
        if (pending) return pending.promise();

        var api = prompt();
        if (!api) return $.Deferred().reject('unavailable').promise();

        pending   = $.Deferred();
        confirmed = false;
        opener    = document.activeElement;

        api.open();

        return pending.promise();
    }

    // -- The guard

    // A TSSGAjax refusal is its envelope; a jqXHR's own fail hands
    // over the request, which carries the envelope.
    function asksAgain(answer) {
        var res = answer && answer.responseJSON ? answer.responseJSON : answer;

        return window.TSSGAjax.asksAgain(res);
    }

    function guard(fn) {
        var out = $.Deferred();

        function attempt() {
            var request = window.TSSGAjax.underGuard(fn);

            if (!request || typeof request.done !== 'function' || typeof request.fail !== 'function') {
                out.reject(null, 'error');
                return;
            }

            // A jqXHR's done can carry a refusal too, sent with a
            // plain 200.
            request.done(function (first) {
                if (asksAgain(first)) {
                    askThen($.makeArray(arguments));
                    return;
                }

                out.resolveWith(null, arguments);
            }).fail(function (first) {
                if (asksAgain(first)) {
                    askThen($.makeArray(arguments));
                    return;
                }

                out.rejectWith(null, arguments);
            });
        }

        function askThen(refusal) {
            ask().done(attempt).fail(function (why) {
                // A page without the prompt says the refusal plainly.
                if (why === 'unavailable' && window.TSSGModal && window.TSSGModal.alert) {
                    var res = refusal[0] && refusal[0].responseJSON ? refusal[0].responseJSON : refusal[0];

                    window.TSSGModal.alert({ title: 'Error', message: window.TSSGAjax.message(res) });
                }

                refusal[1] = 'cancelled';
                out.rejectWith(null, refusal);
            });
        }

        attempt();

        return out.promise();
    }

    window.TSSGReauth = { guard: guard, ask: ask };

}(window, jQuery));

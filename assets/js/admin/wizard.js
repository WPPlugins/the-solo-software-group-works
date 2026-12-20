// assets/js/admin/wizard.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Wizard flow: core's install wizard, and an app's own setup
 * wizard drawn on the same shell (INSTALL_WIZARD.md, The shell).
 *
 * Owns only the flow: panel switching, the tappable progress
 * rail (a scroll strip on phones, a grid on wider screens)
 * and its completion track, prefill commits, the
 * collapsible disclosures, the environment repaint, and the
 * finish summary. Field
 * persistence stays with settings-save.js and
 * user-settings-save.js; this file never posts a field value.
 *
 * Prefill contract: inputs rendered with data-prefill="1"
 * hold a suggested value that is not yet stored. Next fires a
 * change on each non-empty one so it persists through the
 * normal autosave path, then clears the flag. Skip advances
 * without committing.
 *
 * The audience toggle is not a setting; it persists into the
 * WIZARD_PROGRESS payload the moment it changes so a refresh
 * never reverts it.
 *
 * The open step is mirrored into ?step= so a refresh returns to
 * it. WIZARD_PROGRESS records the last step completed, which is
 * not the same thing, and a re-run resolves to the first step
 * regardless, so any reload used to land back on Welcome. That
 * includes the reload after activating a licence here.
 *
 * The root says which wizard it is. data-action-progress,
 * data-action-skip and data-action-finish name the three flow
 * actions, core's when absent. data-app is sent as `app` with the
 * skip, for a handler that serves every app. data-finish="auto"
 * stamps completion on reaching the last step, which is core's
 * wizard; a wizard whose last step asks before it finishes leaves
 * it off and posts its own request.
 *
 * window.TSSGWizard is for a step whose Next is its own request:
 * the step's script posts, and on success calls next(), which
 * records the step and opens the one after it. show(key) opens a
 * step, current() names the open one, and tssg:wizard-step fires
 * on document with the key each time a step opens.
 *
 * Requires: jQuery, TSSGAjax, tssgWizard (dashboardUrl).
 * Nonces come from the global tssgNonces map.
 */

(function (window, $) {
    'use strict';

    var $root = $('[data-wizard]');
    if (!$root.length) return;

    var stepKeys = $root.find('.tssg-wizard-step').map(function () {
        return $(this).data('step-key');
    }).get();

    var currentKey = String($root.data('resume-step') || stepKeys[0]);
    var audience   = String($root.data('audience') || 'self');

    var actions = {
        progress: String($root.data('action-progress') || 'tssg_wizard_progress'),
        skip:     String($root.data('action-skip')     || 'tssg_wizard_skip'),
        finish:   String($root.data('action-finish')   || 'tssg_wizard_finish')
    };
    var appSlug    = String($root.data('app') || '');
    var autoFinish = String($root.data('finish') || '') === 'auto';
    var lastKey    = stepKeys[stepKeys.length - 1];

    var $rail      = $root.find('.tssg-wizard-progress');
    var mobileRail = window.matchMedia('(max-width: 782px)');

    function panelFor(key) {
        return $root.find('.tssg-wizard-step[data-step-key="' + key + '"]');
    }

    /**
     * The strip's right-edge fade signals more chips off-screen;
     * at the end of the scroll range there is nothing to hint
     * at, so the fade clears. Scrolled away from its start the
     * strip cuts a chip at its left edge as well, and that edge
     * fades the same way, so a label cut short reads as more that
     * way and not as a label that does not fit.
     */
    function updateRailFade() {
        var el = $rail.get(0);
        if (!el) return;

        var atEnd = el.scrollLeft + el.clientWidth >= el.scrollWidth - 1;
        $rail.toggleClass('is-scroll-end', atEnd)
             .toggleClass('is-scrolled', el.scrollLeft > 1);
    }

    $rail.on('scroll', updateRailFade);
    $(window).on('resize', updateRailFade);

    function paintProgress() {
        var reached = stepKeys.indexOf(currentKey);

        $root.find('.tssg-wizard-progress-item').each(function () {
            var $item = $(this);
            var index = stepKeys.indexOf(String($item.data('progress-step')));

            $item.toggleClass('is-current', index === reached)
                 .toggleClass('is-complete', index > -1 && index < reached);
        });

        var span = stepKeys.length - 1;
        var pct  = span > 0 ? (Math.max(reached, 0) / span) * 100 : 0;

        $root.find('.tssg-wizard-progress-track-fill').css('width', pct + '%');

        if (mobileRail.matches) {
            var chip = $rail
                .find('.tssg-wizard-progress-item.is-current .tssg-wizard-progress-chip')
                .get(0);

            if (chip) {
                chip.scrollIntoView({ inline: 'center', block: 'nearest' });
            }
        }
    }

    /**
     * Mirror the open step into the query string, replacing the
     * current history entry so stepping does not fill the back
     * button.
     */
    function writeStepToUrl(key) {
        if (!window.history || !window.history.replaceState || !key) return;

        var url = new URL(window.location.href);
        if (url.searchParams.get('step') === key) return;

        url.searchParams.set('step', key);
        window.history.replaceState(null, '', url.toString());
    }

    function showStep(key) {
        if (stepKeys.indexOf(key) === -1) return;

        currentKey = key;
        writeStepToUrl(key);
        $root.find('.tssg-wizard-step').hide();
        panelFor(key).show();
        paintProgress();
        window.scrollTo(0, 0);

        if (key === lastKey && autoFinish) finish();

        $(document).trigger('tssg:wizard-step', [key]);
    }

    function postProgress(completedKey, advance) {
        window.TSSGAjax.post(actions.progress, {
            step: completedKey,
            audience: audience,
            advance: advance
        }, { silentFail: true });
    }

    /**
     * Persists non-empty prefilled fields through the autosave
     * force-save path, then retires the flag so later visits to the
     * step never re-fire. A change event would not do: save-core
     * saves a text field on blur, and on change only selects,
     * checkboxes, dates and hidden inputs.
     */
    function commitPrefills($panel) {
        $panel.find('[data-prefill="1"]').each(function () {
            var $field = $(this);
            if (String($field.val() || '') === '') return;

            $field.attr('data-prefill', '0');
            $(document).trigger('tssg:force-save', [$field]);
        });
    }

    // -- Required gate (Welcome's company name)

    function requiredField($panel) {
        var key = $panel.find('[data-wizard-require]').data('wizard-require');
        return key ? $panel.find('[data-autosave-key="' + key + '"]') : $();
    }

    function syncRequiredGate($panel) {
        var $field = requiredField($panel);
        if (!$field.length) return;

        $panel.find('[data-wizard-next]')
              .prop('disabled', String($field.val() || '').trim() === '');
    }

    $(document).on('input change', '[data-autosave-key="company_name"]', function () {
        syncRequiredGate(panelFor('welcome'));
    });

    // -- Flow controls

    /** Records the open step as completed and opens the one after it. */
    function advance() {
        commitPrefills(panelFor(currentKey));
        postProgress(currentKey, 'next');
        showStep(stepKeys[stepKeys.indexOf(currentKey) + 1]);
    }

    $(document).on('click', '[data-wizard-next]', function () {
        var $panel = panelFor(currentKey);
        var $field = requiredField($panel);

        if ($field.length && String($field.val() || '').trim() === '') {
            syncRequiredGate($panel);
            return;
        }

        advance();
    });

    $(document).on('click', '[data-wizard-skip]', function () {
        postProgress(currentKey, 'skip');
        showStep(stepKeys[stepKeys.indexOf(currentKey) + 1]);
    });

    $(document).on('click', '[data-wizard-back]', function () {
        showStep(stepKeys[Math.max(stepKeys.indexOf(currentKey) - 1, 0)]);
    });

    // Progress rail chips jump straight to a step. Done stays a
    // plain chip: reaching it via Next is what stamps completion.
    $(document).on('click', '[data-wizard-go]', function () {
        showStep(String($(this).closest('[data-progress-step]').data('progress-step')));
    });

    $(document).on('click', '[data-wizard-skip-all]', function () {
        var $button = $(this).prop('disabled', true);

        window.TSSGAjax.post(actions.skip, appSlug !== '' ? { app: appSlug } : {})
            .done(function (data) {
                window.location = (data && data.redirect)
                    || window.tssgWizard.dashboardUrl;
            })
            .fail(function () {
                $button.prop('disabled', false);
            });
    });

    // -- Audience toggle (segmented-toggle writes the hidden input)

    $(document).on('change', 'input[data-wizard-field="wizard_audience"]', function () {
        audience = String($(this).val()) === 'other' ? 'other' : 'self';
        $root.toggleClass('is-audience-other', audience === 'other');

        window.TSSGAjax.post('tssg_wizard_audience', {
            audience: audience
        }, { silentFail: true });
    });

    // -- Environment check

    function paintEnv(data) {
        var checks = (data && data.checks) || [];
        var $card  = $root.find('[data-wizard-env]');

        checks.forEach(function (check) {
            $card.find('[data-check-id="' + check.id + '"]')
                 .toggleClass('is-pass', !!check.pass)
                 .toggleClass('is-fail', !check.pass);
        });

        $card.toggleClass('is-all-pass', !!(data && data.allPass));
    }

    function runEnvAction(action, $button) {
        var $status = $root.find('[data-wizard-env-status]');

        $button.prop('disabled', true);
        $status.text('Checking...');

        window.TSSGAjax.post(action, {}, { silentFail: true })
            .done(function (data) {
                paintEnv(data);
                $status.text('Done.');
                setTimeout(function () { $status.text(''); }, 3000);
            })
            .fail(function (res) {
                $status.text(window.TSSGAjax.message(res, 'Check failed.'));
            })
            .always(function () {
                $button.prop('disabled', false);
            });
    }

    $(document).on('click', '[data-wizard-env-recheck]', function () {
        runEnvAction('tssg_wizard_env', $(this));
    });

    $(document).on('click', '[data-wizard-permalinks]', function () {
        runEnvAction('tssg_wizard_permalinks', $(this));
    });

    // -- Collapsible disclosures (Stripe, Twilio, AI, business details)

    $(document).on('click', '[data-wizard-disclosure]', function () {
        var $toggle = $(this);
        var open    = $toggle.closest('.tssg-wizard-disclosure')
                             .toggleClass('is-open')
                             .hasClass('is-open');

        $toggle.attr('aria-expanded', open ? 'true' : 'false');
    });

    // -- Provider-gated AI key rows

    $(document).on('change', '#tssg-wizard-ai-provider', function () {
        var slug = String($(this).val());

        $('[data-ai-provider]').hide()
            .filter('[data-ai-provider="' + slug + '"]').show();
    });

    // -- Owner selection reveals that user's role control

    $(document).on('change', '#tssg-wizard-owner', function () {
        var id = String($(this).val());

        $('[data-owner-role-for]').hide()
            .filter('[data-owner-role-for="' + id + '"]').show();
    });

    // Only an admin is the owner (MAIL.md, decision 200), so a pick
    // the save refused is saved again once its role row makes them a
    // Works Admin. The autosave skips a select whose value has not
    // moved, so its kept value is let go first.
    $(document).on('tssg:team-role-saved', function (e, userId, data) {
        var $owner = $('#tssg-wizard-owner');

        if (!$owner.length || !data.mayOwn || String($owner.val()) !== String(userId)) return;

        $owner.data('original-value', '').trigger('change');
    });

    // -- Finish: stamp complete and repaint the summary

    function finish() {
        window.TSSGAjax.post(actions.finish, {}, { silentFail: true })
            .done(function (data) {
                var rows = (data && data.rows) || [];
                var $summary = $root.find('[data-wizard-summary]');

                // A row's dot is also its words, for a reader who
                // does not see the dot: both follow the fresh rows.
                rows.forEach(function (row) {
                    $summary.find('[data-check-key="' + row.key + '"]')
                            .toggleClass('is-complete', !!row.complete)
                            .toggleClass('is-skipped', !row.complete)
                            .find('[data-wizard-summary-words]')
                            .text(row.complete ? 'Done' : 'Not done yet');
                });
            });
    }

    // -- For a step that posts its own request

    window.TSSGWizard = {
        show:    showStep,
        next:    advance,
        current: function () { return currentKey; }
    };

    // -- Init

    $(function () {
        paintProgress();
        writeStepToUrl(currentKey);
        updateRailFade();
        syncRequiredGate(panelFor('welcome'));

        if (currentKey === lastKey && autoFinish) finish();
    });

}(window, jQuery));

// assets/js/admin/books-setup.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Books setup wizard's own steps (modules/setup.md 4), on core's
 * wizard shell. wizard.js drives the rail, the panels and the steps
 * that ask nothing; this file owns each step whose Next is its own
 * request.
 *
 * A step that changes what later steps draw (the start date, the
 * chart, the accounts) saves and then opens the next step by
 * address, ?step=, so every panel is drawn from what the server
 * holds and a reload lands where it left. The handler records the
 * step as completed with the save, so nothing is posted twice.
 *
 * Requires: jQuery, TSSGAjax, TSSGWizard (wizard.js).
 */

(function (window, $) {
    'use strict';

    var $root = $('.tssg-books-setup');
    if (!$root.length) return;

    /**
     * Open a step by address: the page is drawn again from what the
     * server holds. wizard.js keeps the open step in the address, so
     * the step asked for is often the one already there, and a
     * browser treats an address that differs by its fragment alone
     * (#chart, while See the chart is open) as no navigation at all.
     * The fragment is dropped and that case is a reload.
     */
    function go(step) {
        var target  = new window.URL(window.location.href);
        var current = new window.URL(window.location.href);

        target.searchParams.set('step', step);
        target.hash  = '';
        current.hash = '';

        if (target.toString() !== current.toString()) {
            window.location.assign(target.toString());
            return;
        }

        if (window.location.hash && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', target.toString());
        }

        window.location.reload();
    }

    // -- Welcome

    $(document).on('change', '[data-setup-quickbooks]', function () {
        var on = this.checked;

        $root.toggleClass('is-from-quickbooks', on);
        window.TSSGAjax.post('tssg_af_setup_progress', { quickbooks: on ? 1 : 0 }, { silentFail: true });
    });

    // -- Business

    var $business    = $root.find('[data-setup-business]');
    var previewTimer = null;
    var settingBasis = false;

    function filingAnswer() {
        var $fixed = $business.find('[data-setup-filing-fixed]');

        return String($fixed.length ? $fixed.val() : ($business.find('[data-setup-filing]:checked').val() || ''));
    }

    /** The date chosen, Y-m-d: a proposal's own, or the first of the month Another month names. */
    function startDate() {
        var chosen = String($business.find('[data-setup-start]:checked').val() || '');
        if (chosen !== 'other') return chosen;

        var month = String($business.find('[data-setup-other-month]').val() || '1');

        return $business.find('[data-setup-other-year]').val() + '-' + (month.length < 2 ? '0' + month : month) + '-01';
    }

    /** Schedule C files on the calendar year, so only the general chart reads the select. */
    function fiscalMonth() {
        return filingAnswer() === 'general'
            ? String($business.find('[data-setup-fiscal-month]').val() || '1')
            : '1';
    }

    /**
     * Show the proposals the server offers for the fiscal month, each
     * with its date. One that is no longer offered gives its choice
     * to the first that is.
     */
    function paintChoices(choices) {
        var offered = {};
        var orphan  = false;

        $.each(choices || [], function (i, choice) { offered[choice.key] = choice; });

        $business.find('[data-setup-start-choice]').each(function () {
            var $row   = $(this);
            var key    = String($row.data('setup-start-choice'));
            var choice = offered[key];
            var $input = $row.find('[data-setup-start]');

            if (key === 'other') return;

            $row.prop('hidden', !choice);

            if (!choice) {
                orphan = orphan || $input.prop('checked');
                $input.prop('checked', false);
                return;
            }

            $input.val(choice.date);
            $row.find('[data-choice-label]').text(choice.label);
            $row.find('[data-choice-note]').text(choice.dateLabel);
        });

        if (orphan) {
            $business.find('[data-setup-start-choice]:not([hidden]) [data-setup-start]').first().prop('checked', true);
        }
    }

    /** Redraw what the chosen date would read; with the fiscal month, the proposals too. */
    function refreshPreview(withChoices) {
        var start   = startDate();
        var payload = { start: start };

        if (!start) return;
        if (withChoices) payload.fiscal_month = fiscalMonth();

        window.TSSGAjax.post('tssg_af_setup_preview', payload, { silentFail: true }).done(function (data) {
            if (data.choices) paintChoices(data.choices);

            // The proposals may have moved the date under the choice.
            if (startDate() !== data.start) {
                refreshPreview(false);
                return;
            }

            $business.find('[data-setup-preview]').html(data.html || '');
        });
    }

    function schedulePreview(withChoices) {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(function () { refreshPreview(withChoices); }, 150);
    }

    $business.on('change', '[data-setup-start]', function () {
        schedulePreview(false);
    });

    $business.on('change', '[data-setup-other-month], [data-setup-other-year]', function () {
        $business.find('[data-setup-start][value="other"]').prop('checked', true);
        schedulePreview(false);
    });

    $business.on('change', '[data-setup-fiscal-month]', function () {
        schedulePreview(true);
    });

    // The basis follows the filing answer until a person picks one.
    $business.on('change', '[data-setup-filing]', function () {
        var general = filingAnswer() === 'general';

        $business.find('[data-setup-fiscal]').prop('hidden', !general);

        if (String($business.data('basis-touched')) !== '1') {
            settingBasis = true;
            $business.find('.tssg-segmented-toggle__option[data-toggle-value="' + (general ? 'accrual' : 'cash') + '"]').trigger('click');
            settingBasis = false;
        }

        schedulePreview(true);
    });

    $business.on('change', 'input[data-setup-field="setup_basis"]', function () {
        if (!settingBasis) $business.data('basis-touched', '1');
    });

    $business.on('click', '[data-setup-save="business"]', function () {
        var $button = $(this);

        window.TSSGAjax.withBusy($button, 'Saving...', function () {
            return window.TSSGAjax.post('tssg_af_setup_business', {
                filing:       filingAnswer(),
                start:        startDate(),
                fiscal_month: fiscalMonth(),
                basis:        String($business.find('input[data-setup-field="setup_basis"]').val() || '')
            }).done(function () {
                go('chart');
            });
        });
    });

    // -- A link to another step, such as Finish now

    $root.on('click', '[data-setup-go]', function () {
        window.TSSGWizard.show(String($(this).data('setup-go')));
    });

    // -- Chart

    // See the chart stays open through the reload that follows Add
    // an account: the address carries #chart while it is open.
    var $chartList = $root.find('[data-setup-chart-list]');

    function setChartHash(open) {
        if (!window.history || !window.history.replaceState) return;

        var url = new window.URL(window.location.href);

        url.hash = open ? 'chart' : '';
        window.history.replaceState(null, '', url.toString());
    }

    $chartList.on('click', '[data-wizard-disclosure]', function () {
        window.setTimeout(function () { setChartHash($chartList.hasClass('is-open')); }, 0);
    });

    if ($chartList.length && window.location.hash === '#chart') {
        $chartList.addClass('is-open').find('[data-wizard-disclosure]').attr('aria-expanded', 'true');
    }

    // A row left out greys its name; the name still travels, so
    // ticking it again keeps what was typed.
    $root.on('change', '[data-setup-preset-keep]', function () {
        $(this).closest('[data-setup-preset]')
               .toggleClass('is-left-out', !this.checked)
               .find('[data-setup-preset-name]').prop('disabled', !this.checked);
    });

    $root.on('click', '[data-setup-save="chart"]', function () {
        var $button  = $(this);
        var leaveOut = [];
        var names    = {};

        $root.find('[data-setup-preset]').each(function () {
            var $row   = $(this);
            var preset = String($row.data('setup-preset'));
            var name   = $.trim(String($row.find('[data-setup-preset-name]').val() || ''));

            if (!$row.find('[data-setup-preset-keep]').prop('checked')) {
                leaveOut.push(preset);
            } else if (name !== preset) {
                names[preset] = name;
            }
        });

        window.TSSGAjax.withBusy($button, 'Creating...', function () {
            return window.TSSGAjax.post('tssg_af_setup_chart', {
                leave_out: JSON.stringify(leaveOut),
                names:     JSON.stringify(names)
            }).done(function () {
                go('chart');
            });
        });
    });

    // -- Accounts

    /**
     * Why the row was not added, said under the nickname in the
     * field's own error state; with no sentence the state is cleared.
     */
    function sayAccount(message) {
        var $panel = $root.find('[data-setup-accounts]');
        var $field = $panel.find('[data-setup-account-nickname]');

        $field.toggleClass('input-error', !!message).closest('.field').toggleClass('has-error', !!message);
        $panel.find('[data-setup-account-message]').text(message || '').prop('hidden', !message);

        if (message) $field.trigger('focus');
    }

    /**
     * Send the row as typed; done records the step, for a row Next
     * sends. A refusal is the server's sentence about the nickname (a
     * name the chart already has), so it is said under the field; a
     * request that never reached the server keeps core's alert.
     */
    function addAccount($button, done, then) {
        var $panel   = $root.find('[data-setup-accounts]');
        var nickname = $.trim(String($panel.find('[data-setup-account-nickname]').val() || ''));

        if (nickname === '') return false;

        sayAccount('');

        window.TSSGAjax.withBusy($button, done ? 'Saving...' : 'Adding...', function () {
            return window.TSSGAjax.post('tssg_af_setup_accounts', {
                accounts: JSON.stringify([{ nickname: nickname, kind: String($panel.find('[data-setup-account-kind]').val() || '') }]),
                done:     done ? 1 : 0
            }, { silentFail: true }).done(then).fail(function (res, status) {
                if (res) {
                    sayAccount(window.TSSGAjax.message(res, 'The account was not added.'));
                } else {
                    window.TSSGAjax.networkErrorAlert(status);
                }
            });
        });

        return true;
    }

    $root.on('click', '[data-setup-save="accounts"]', function () {
        if (!addAccount($(this), false, function () { go('accounts'); })) {
            sayAccount('Give the account a nickname.');
        }
    });

    $root.on('input', '[data-setup-account-nickname]', function () {
        sayAccount('');
    });

    // Remove takes back an account made by mistake, until Finish; the
    // step opens again without it.
    $root.on('click', '[data-setup-account-remove]', function () {
        var $button = $(this);

        window.TSSGAjax.withBusy($button, 'Removing...', function () {
            return window.TSSGAjax.post('tssg_af_setup_account_remove', {
                account_id: $button.data('setup-account-remove')
            }, { errorFallback: 'The account was not removed.' }).done(function () {
                go('accounts');
            });
        });
    });

    // Enter in the nickname adds the account, as the button does.
    $root.on('keydown', '[data-setup-account-nickname]', function (e) {
        if (e.key !== 'Enter') return;

        e.preventDefault();
        $root.find('[data-setup-save="accounts"]').trigger('click');
    });

    // Next sends a row left typed, then moves on; with nothing typed
    // it is core's Next.
    $root.on('click', '[data-setup-next="accounts"]', function () {
        if (!addAccount($(this), true, function () { go('taxes'); })) {
            window.TSSGWizard.next();
        }
    });

    // -- Sales tax

    /** Record a step another module's action completed, then open the next by address. */
    function recordAndGo(step, next) {
        window.TSSGAjax.post('tssg_af_setup_progress', { step: step }, { silentFail: true })
            .always(function () { go(next); });
    }

    // Next sets sales tax up from what was typed (the Taxes module's
    // own action); with no agency named it is core's Next, and the
    // tax invoices charge waits as Not assigned.
    $root.on('click', '[data-setup-next="taxes"]', function () {
        var $button = $(this);
        var $panel  = $root.find('[data-setup-taxes]');
        var field   = function (name) { return $.trim(String($panel.find('[data-setup-tax="' + name + '"]').val() || '')); };

        if (field('agency_name') === '') {
            window.TSSGWizard.next();
            return;
        }

        window.TSSGAjax.withBusy($button, 'Setting up...', function () {
            return window.TSSGAjax.post('tssg_af_tax_setup', {
                agency_name: field('agency_name'),
                cadence:     field('cadence'),
                due_day:     field('due_day'),
                rate_name:   field('rate_name'),
                percent:     field('percent')
            }, { errorFallback: 'Sales tax was not set up.' }).done(function () {
                recordAndGo('taxes', 'opening');
            });
        });
    });

    // -- Balances

    // Opening More balances also shows, under each bank and card row,
    // the way to add a check or a deposit that had not cleared.
    $root.on('click', '[data-setup-more] [data-wizard-disclosure]', function () {
        var $panel = $root.find('[data-setup-opening]');

        window.setTimeout(function () {
            $panel.toggleClass('is-more', $panel.find('[data-setup-more]').hasClass('is-open'));
        }, 0);
    });

    /** Keep the rows given and open the Income step; an empty list clears what was kept. */
    function keepOpening($button, rows, busy) {
        window.TSSGAjax.withBusy($button, busy, function () {
            return window.TSSGAjax.post('tssg_af_setup_opening', { opening: rows }).done(function () {
                go('income');
            });
        });
    }

    $root.on('click', '[data-setup-save="opening"]', function () {
        keepOpening($(this), window.TSSGOpeningGrid.collect($root.find('[data-setup-opening]')), 'Saving...');
    });

    $root.on('click', '[data-setup-save="opening-none"]', function () {
        keepOpening($(this), [], 'Clearing...');
    });

    $(function () {
        var $panel = $root.find('[data-setup-opening]');

        $panel.toggleClass('is-more', $panel.find('[data-setup-more]').hasClass('is-open'));
    });

    // -- Income

    // An item's income account saves as it is chosen, through the
    // item page's own action; a refusal puts the select back.
    $root.on('focus', '[data-setup-item-account]', function () {
        $(this).data('saved', String($(this).val() || ''));
    });

    $root.on('change', '[data-setup-item-account]', function () {
        var $select = $(this);
        var value   = String($select.val() || '');

        window.TSSGAjax.post('tssg_af_item_account_save', {
            item_id:           $select.data('item-id'),
            income_account_id: value
        }).done(function (data) {
            $select.data('saved', value);
            if (window.TSSGToast && data.message) window.TSSGToast.show({ message: data.message });
        }).fail(function () {
            $select.val(String($select.data('saved') || ''));
        });
    });

    // -- Finish

    var $done     = $root.find('[data-setup-done]');
    var readTimer = null;
    var FRESH     = 'tssgBooksSetupFinished';

    /**
     * Ask what stands now and redraw the last step's body from it:
     * the steps before it save on their own, so the answers it lists
     * may have moved since the page was drawn. While Books reads the
     * CRM's history after Finish, ask again a few seconds after each
     * answer, so the line moves and goes when the read has finished.
     */
    function refreshDone() {
        window.clearTimeout(readTimer);

        window.TSSGAjax.post('tssg_af_setup_status', {}, { silentFail: true }).done(function (data) {
            $done.find('[data-setup-done-body]').html(data.html || '');
            $done.find('[data-setup-finish]').prop('disabled', String(data.missing || '') !== '');

            if (data.live && data.backfillLine) {
                readTimer = window.setTimeout(refreshDone, 4000);
            }
        });
    }

    $(document).on('tssg:wizard-step', function (e, key) {
        if (key === 'done') {
            refreshDone();
        } else {
            window.clearTimeout(readTimer);
        }
    });

    // Finish is the one press that starts posting. The page then
    // opens again on this step, drawn as Books is set up. A refusal
    // says what is missing and opens the step that sets it.
    $done.on('click', '[data-setup-finish]', function () {
        var $button = $(this);

        window.TSSGAjax.withBusy($button, 'Finishing...', function () {
            return window.TSSGAjax.post('tssg_af_setup_finish', {})
                .done(function () {
                    try { window.sessionStorage.setItem(FRESH, '1'); } catch (e) { /* the label stays Back to Books */ }
                    go('done');
                })
                .fail(function (res) {
                    var step = res && res.data && res.data.step;

                    if (step) window.TSSGWizard.show(String(step));
                });
        });
    });

    $(function () {
        if ($done.length && window.TSSGWizard.current() === 'done') refreshDone();

        // The visit that follows Finish is the first into Books.
        try {
            if (String($done.data('live')) === '1' && window.sessionStorage.getItem(FRESH) === '1') {
                window.sessionStorage.removeItem(FRESH);
                $done.find('[data-setup-open-books]').text('Open Books');
            }
        } catch (e) { /* the label stays Back to Books */ }
    });

}(window, jQuery));

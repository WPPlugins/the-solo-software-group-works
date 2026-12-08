// assets/js/admin/ledger.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The ledger's screens: the Accounting page, the account page, the
 * journal editor and the entry view.
 *
 * Handles:
 *   the Chart tab: the Live / Archived toggle, a GET form of radios
 *     submitted on change; the one search box, which gives the groups
 *     way to the flat list the framework fills; row clicks, and Enter
 *     or Space on a focused row, on the group tables, which the list
 *     framework does not own (they are not #tssg-list-table); and the
 *     quick-add modal the group feet and the creatable pickers open
 *   the account page: the subtype and parent selects follow the
 *     type, Archive and Restore post through the confirm modal, and
 *     a draft with details and no name shows its warning and holds
 *     Done until it is named or discarded
 *   the journal editor: line cards cloned from the template, the
 *     running difference, the client select that asks the server as
 *     it is typed in, the memo that grows as it is typed, the
 *     phone's pinned totals bar, and Post, which sends the lines as
 *     one payload and follows the entry to its page
 *   the entry view: the Reverse modal and the date it posts on
 *   the Periods tab: the year selector, Lock October at the end of
 *     the month-end checklist and the question it asks first, the
 *     lock-date modal with Move and Remove the lock, the year-close
 *     modal, Reopen through the confirm modal, and Post now on the
 *     Posting issues panel; the opening balances grid and its Post are
 *     opening-grid.js
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGFormModal; on the editor
 * TSSGFormat, TSSGSearchable and TSSGBooksDates
 */

(function ($, window) {
    'use strict';

    // -- Helpers

    // Rebuild a native select from a value => label map, keeping an
    // empty first option when the select had one, and selecting the
    // first real value so a save that follows carries something valid.
    function fillSelect($select, options, keepHeader) {
        var header = keepHeader ? $select.find('option[value=""]').first() : null;
        var first  = null;

        $select.empty();
        if (header && header.length) $select.append(header);

        $.each(options || {}, function (value, label) {
            if (first === null) first = String(value);
            $select.append($('<option>').attr('value', value).text(label));
        });

        return first;
    }

    function postAccountAction(action, $btn, title, message, confirmLabel, confirmClass) {
        var accountId = $btn.data('account-id');
        if (!accountId) return;

        window.TSSGAjax.confirmThen({
            title:        title,
            message:      message,
            confirmLabel: confirmLabel,
            confirmClass: confirmClass,
        }, function () {
            $btn.prop('disabled', true);
            window.TSSGAjax.post(action, { account_id: accountId }, { errorFallback: 'The account did not change.' })
                .done(function () { window.location.reload(); })
                .fail(function () { $btn.prop('disabled', false); });
        });
    }

    // -- The chart

    // The Live / Archived toggle is a GET form of two radios: a pick
    // reloads the chart on the other view. The Periods tab's fiscal
    // year is core's x-tssg.show-select, which submits itself.
    $(document).on('change', '.tssg-ledger-view input[type="radio"]', function () {
        $(this).closest('form').trigger('submit');
    });

    $(document).on('click', '.tssg-ledger-table tr.clickable-row', function (e) {
        if ($(e.target).closest('a, button, input, label').length) return;

        var url = $(this).data('edit-url');
        if (url) window.location.href = url;
    });

    // A row that opens an account is a stop for Tab, as on core's lists
    // (paginated-search.js), and Enter or Space on the row itself opens
    // it as a click does. placeRow() marks a row the quick add places.
    function markRows($rows) {
        $rows.filter('[data-edit-url]').attr('tabindex', '0');
    }

    $(function () { markRows($('.tssg-ledger-table tr.clickable-row')); });

    $(document).on('keydown', '.tssg-ledger-table tr.clickable-row', function (e) {
        if (e.target !== this || (e.key !== 'Enter' && e.key !== ' ')) return;
        e.preventDefault();
        $(this).trigger('click');
    });

    // One search box over every account: while it holds a term the
    // groups give way to the flat list paginated-search.js fills.
    $(function () {
        var $chart = $('.tssg-ledger-chart[data-chart-mode="overview"]');
        if (!$chart.length) return;

        var $input = $('#paginated-search-input');

        function show() {
            var searching = String($input.val() || '').trim() !== '';
            $chart.find('.tssg-ledger-groups').prop('hidden', searching);
            $chart.find('.tssg-ledger-search-results').prop('hidden', !searching);
        }

        $input.on('input search keyup', show);
        $(document).on('click', '.search-clear-icon', function () { window.setTimeout(show, 0); });
        show();
    });

    // -- Quick add

    // One modal for the group feet and the creatable pickers: the type
    // is fixed when a group or the parent picker opens it and chosen
    // when the journal line's picker does. Add account posts
    // tssg_af_account_create; the answer carries the row the group's
    // table takes and what a picker needs to select the new account.
    // More options is a link to the full account page, carrying what
    // has been typed.
    var quickAdd = null;

    function quickAddModal() {
        if (quickAdd !== null) return quickAdd;

        var $modal = $('#tssg-quick-add-modal');
        if (!$modal.length) return null;

        var subtypes   = $modal.data('subtypes') || {};
        var nouns      = $modal.data('type-nouns') || {};
        var $title     = $('#tssg-quick-add-title');
        var $name      = $('#tssg-quick-add-name');
        var $type      = $('#tssg-quick-add-type');
        var $typeField = $('#tssg-quick-add-type-field');
        var $subtype   = $('#tssg-quick-add-subtype');
        var $code      = $('#tssg-quick-add-code');
        var $more      = $('#tssg-quick-add-more');
        var context    = {};

        function fillSubtypes(type) {
            var first = fillSelect($subtype, subtypes[type] || {}, false);
            if (first !== null) $subtype.val(first);
        }

        function retitle() {
            $title.text(context.fixed ? 'Add ' + (nouns[$type.val()] || '') + ' account' : 'Add account');
        }

        function moreUrl() {
            if (!context.newUrl) return '#';
            var url = context.newUrl;
            $.each({ subtype: $subtype.val() || '', name: String($name.val() || '').trim(), code: String($code.val() || '').trim() }, function (key, value) {
                if (value !== '') url += '&' + key + '=' + encodeURIComponent(value);
            });
            return url;
        }

        function refreshMore() {
            $more.attr('href', moreUrl()).prop('hidden', !context.newUrl);
        }

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-quick-add-backdrop'),
            closeBtn:    $('#tssg-quick-add-close'),
            cancelBtn:   $('#tssg-quick-add-cancel'),
            submitBtn:   $('#tssg-quick-add-submit'),
            feedback:    $('#tssg-quick-add-feedback'),
            focusOnOpen: $name,
            resetForm:   function (extra) {
                context = $.extend({ type: '', fixed: true, newUrl: '', onCreated: null }, extra || {});
                $name.val('');
                $code.val('');
                $type.val(context.type && $type.find('option[value="' + context.type + '"]').length ? context.type : $type.find('option').first().val());
                $typeField.prop('hidden', context.fixed);
                fillSubtypes($type.val());
                retitle();
                refreshMore();
            },
            onSubmit:    function (api) {
                var name = String($name.val() || '').trim();
                if (!name) {
                    api.feedback('Give the account a name.', 'error');
                    $name.trigger('focus');
                    return;
                }

                api.busy('Adding...');
                window.TSSGAjax.post('tssg_af_account_create', {
                    name:    name,
                    type:    $type.val(),
                    subtype: $subtype.val(),
                    code:    String($code.val() || '').trim(),
                }, { silentFail: true })
                    .done(function (d) {
                        var onCreated = context.onCreated;
                        modal.close();
                        if (onCreated) {
                            onCreated(d);
                        } else {
                            placeRow(d);
                        }
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'The account was not added.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        });

        $type.on('change', function () {
            fillSubtypes($(this).val());
            retitle();
            refreshMore();
        });
        $modal.on('input change', '#tssg-quick-add-name, #tssg-quick-add-code, #tssg-quick-add-subtype', refreshMore);

        quickAdd = { open: function (extra) { modal.open(extra); } };
        return quickAdd;
    }

    function openQuickAdd(extra) {
        var modal = quickAddModal();
        if (modal) modal.open(extra);
    }

    // The new row joins its group's table where the chart's order puts
    // it (the row's data-sort: code, else name), highlighted, and every
    // count on the page moves with it: the group's heading, the Chart
    // tab, the Live toggle and the Activity pill. A page with no live
    // table for it (a search, the Archived view) reloads.
    function placeRow(d) {
        var $tbody    = $('#tssg-ledger-group-' + d.type + ' .tssg-ledger-table tbody');
        var $row      = $(String(d.html || '').trim()).find('tr').first();
        var $chart    = $('.tssg-ledger-chart');
        var archived  = $('.tssg-ledger-view input[name="archived"][value="1"]').prop('checked');

        if (!$tbody.length || !$row.length || archived || $chart.data('chart-mode') !== 'overview' || $chart.find('.tssg-ledger-groups').prop('hidden')) {
            window.location.reload();
            return;
        }

        var key    = String($row.data('sort') || '').toLowerCase();
        var placed = false;
        $tbody.children('tr').not('.is-child').each(function () {
            if (String($(this).data('sort') || '').toLowerCase().localeCompare(key) > 0) {
                $(this).before($row);
                placed = true;
                return false;
            }
        });
        if (!placed) $tbody.append($row);
        markRows($row);

        var $count = $('#tssg-ledger-group-' + d.type + ' .tssg-ledger-group-count');
        if ($count.length && d.count) $count.text('(' + d.count + ')');

        if (d.liveCount !== undefined) {
            $('.tssg-list-tab[data-tab="accounts"] .tssg-list-tab-count').text(d.liveCount);
            $('.tssg-ledger-view input[name="archived"][value=""]').closest('label').find('.tssg-ledger-view-count').text(d.liveCount);
        }
        if (d.activityCount !== undefined) {
            $('a.tssg-log-pill[href*="page=tssg-accounting-activity"] .tssg-log-pill-count').text(d.activityCount);
        }
    }

    // A button that names its type fixes it; one that names none
    // lets the person choose (the setup wizard's Add an account).
    $(document).on('click', '.tssg-ledger-add-account', function () {
        var $btn = $(this);
        var type = String($btn.data('type') || '');

        openQuickAdd({ type: type, fixed: type !== '', newUrl: $btn.data('new-url') || '', onCreated: $btn.data('reload') ? function () { window.location.reload(); } : null });
    });

    // -- The account page

    // A new type empties the subtype and parent lists into the new
    // type's as soon as it is picked. The subtype's own save waits for
    // the type's save to land (tssg:field-saved), since the handler
    // validates a subtype against the type the row holds and two
    // saves in flight would race; the model has already moved the
    // row's subtype with its type by then, so this save confirms it.
    // The parent picker's create row names the new type, and the
    // combobox is built again over the rebuilt options.
    $(document).on('change', 'select[data-field="type"]', function () {
        var type     = $(this).val();
        var $subtype = $('select[data-field="subtype"]');
        var $parent  = $('select[data-field="parent_id"]');
        var subtypes = $subtype.data('subtypes') || {};
        var parents  = $parent.data('parents') || {};
        var nouns    = $('#tssg-quick-add-modal').data('type-nouns') || {};

        var first = fillSelect($subtype, subtypes[type] || {}, false);
        if (first !== null) $subtype.val(first);

        fillSelect($parent, parents[type] || {}, true);
        $parent.val('');

        if ($parent.attr('data-add-new')) {
            var row = [{ label: 'New ' + (nouns[type] || '') + ' account', event: 'account' }];
            $parent.attr('data-add-new', JSON.stringify(row)).data('add-new', row);
        }
        if (window.TSSGSearchable && $parent.closest('.searchable-wrap').length) {
            window.TSSGSearchable.init($parent);
        }
    });

    // The parent picker's create row: the quick-add modal with the
    // account's type fixed, and the new account selected when it
    // exists, which autosaves parent_id as any pick would.
    $(document).on('tssg:searchable-add-new', 'select[data-field="parent_id"]', function (e, detail) {
        if (!detail || detail.key !== 'account') return;

        var $parent = $(this);
        openQuickAdd({
            type:      $('select[data-field="type"]').val(),
            fixed:     true,
            newUrl:    '',
            onCreated: function (d) {
                var parents = $parent.data('parents') || {};
                if (parents[d.type]) parents[d.type][d.id] = d.name;
                window.TSSGSearchable.addOption($parent, d.id, d.name);
            },
        });
    });

    // A picker that names its account type (the setup wizard's
    // Default income account): its create row opens the quick-add
    // modal with that type fixed, and the new account is chosen,
    // which saves as any pick would.
    $(document).on('tssg:searchable-add-new', 'select[data-account-type]', function (e, detail) {
        if (!detail || detail.key !== 'account') return;

        var $select = $(this);
        openQuickAdd({
            type:      String($select.data('account-type')),
            fixed:     true,
            newUrl:    '',
            onCreated: function (d) { window.TSSGSearchable.addOption($select, d.id, d.name); },
        });
    });

    $(document).on('tssg:field-saved', function (e, detail) {
        if (!detail || detail.field !== 'type') return;

        var $subtype = $('select[data-field="subtype"]');
        if ($subtype.length) $subtype.trigger('change');
    });

    $(document).on('click', '.tssg-ledger-archive-btn', function () {
        postAccountAction(
            'tssg_af_account_archive',
            $(this),
            'Archive Account',
            'Take this account off the live chart? Its lines and history stay, and it can be restored.',
            'Archive',
            'tssg-modal-btn-danger'
        );
    });

    $(document).on('click', '.tssg-ledger-restore-btn', function () {
        postAccountAction(
            'tssg_af_account_restore',
            $(this),
            'Restore Account',
            'Put this account back on the live chart?',
            'Restore',
            'tssg-modal-btn-primary'
        );
    });

    // -- The account page: a draft without a name

    // A new account is a draft until its name is saved (Account::
    // meetsMinimumCriteria). A detail saved while the name is empty
    // shows the banner and the field warning; the save that names it
    // clears both and retitles the page. Done on a draft with details
    // asks first, through header.js's tssg:before-leave.
    $(function () {
        var $banner = $('#tssg-account-unnamed');
        var $modal  = $('#tssg-unnamed-modal');
        if (!$banner.length) return;

        var $name   = $('[data-field="name"]');
        var isDraft = String($banner.data('draft')) === '1';

        // The page is registered as Edit account; a draft reads New
        // account until it is named, as the header already does.
        if (isDraft) document.title = document.title.replace('Edit account', 'New account');

        function nameEmpty() {
            return String($name.val() || '').trim() === '';
        }

        function warn() {
            $banner.prop('hidden', false);
            if (window.TSSGValidation) window.TSSGValidation.showFieldWarning($name, 'Add a name to keep this account.');
        }

        function settle() {
            isDraft = false;
            $banner.prop('hidden', true);
            if (window.TSSGValidation) window.TSSGValidation.clearFieldError($name);
            document.title = document.title.replace('New account', 'Edit account');
        }

        $(document).on('tssg:field-saved', function (e, data) {
            if (!isDraft || !data || !data.$field) return;

            if (data.responseData && data.responseData.is_draft === false) {
                settle();
                return;
            }

            if (data.$field.data('field') !== 'name' && nameEmpty()) warn();
        });

        if (!$modal.length) return;

        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-unnamed-backdrop'),
            closeBtn:  $('#tssg-unnamed-close'),
            cancelBtn: $('#tssg-unnamed-name'),
            submitBtn: $('#tssg-unnamed-discard'),
            feedback:  $('#tssg-unnamed-feedback'),
            onSubmit:  function (api) {
                api.busy('Discarding...');
                window.TSSGAjax.post('tssg_af_account_discard', { account_id: $modal.data('account-id') }, { silentFail: true })
                    .done(function (d) {
                        if (d.url) window.location.href = d.url;
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'The account was not discarded.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        });

        // Add a name closes the prompt and puts the cursor in the field.
        $('#tssg-unnamed-name').on('click', function () {
            window.setTimeout(function () { $name.trigger('focus'); }, 50);
        });

        // Done, on a picker's round trip, and the header's back link
        // the rest of the time (header.js asks both before leaving).
        $(document).on('tssg:before-leave', '#tssg-header-done-btn, .tssg-context-back', function (e) {
            if (!isDraft || $banner.prop('hidden')) return;
            e.preventDefault();
            modal.open();
        });
    });

    // -- The journal editor

    $(function () {
        var $grid = $('#tssg-journal-lines');
        if ($grid.length) initJournalEditor($grid);

        var $reverse = $('#tssg-reverse-modal');
        if ($reverse.length) bindReverseModal($reverse);
    });

    function money(value) {
        return window.TSSGFormat ? window.TSSGFormat.parseCurrency(value) : (parseFloat(value) || 0);
    }

    function fmt(amount) {
        return window.TSSGFormat ? window.TSSGFormat.fmtCurrency(amount) : amount.toFixed(2);
    }

    // A Y-m-d date as the screens print it (Mar 1, 2027), read as a
    // local date (books-dates.js on the editor; the Periods tab reads
    // it here).
    function dayLabel(iso) {
        if (window.TSSGBooksDates) return window.TSSGBooksDates.dayLabel(iso);
        var parts = String(iso || '').split('-');
        if (parts.length !== 3) return String(iso || '');
        var d = new Date(+parts[0], +parts[1] - 1, +parts[2]);
        return window.TSSGDom && window.TSSGDom.formatDateShort ? window.TSSGDom.formatDateShort(d) : String(iso);
    }

    function initJournalEditor($grid) {
        var template = document.getElementById('tssg-jl-row-template');
        var $rows    = $grid.find('.tssg-jl-rows');
        var $post    = $('#tssg-jl-post');
        var $hint    = $('#tssg-jl-post-hint');
        var $feed    = $('#tssg-jl-feedback');
        var $date    = $('#tssg-jl-date');
        var $dateTip = $('#tssg-jl-date-hint');
        var $reason  = $grid.find('.tssg-jl-reason');
        if (!template || !$rows.length) return;

        // The date's own rule, as JournalService holds a manual entry
        // (books-dates.js, shared with the Expenses editors): not before
        // the Books start date, not after the end of the next fiscal
        // year. A date after today is allowed and said under the field,
        // and Post asks before it sends one. Returns the reason Post is
        // held, or ''.
        function dateFault() {
            var dated = window.TSSGBooksDates.noteFor($date[0]);

            $dateTip.text(dated.note).prop('hidden', dated.note === '').toggleClass('is-error', dated.fault !== '');
            return dated.fault;
        }

        function addRow(focus) {
            $rows.append(document.importNode(template.content, true));

            var $row = $rows.children('.tssg-jl-row').last();
            if (window.TSSGSearchable) {
                window.TSSGSearchable.init($row.find('.tssg-jl-account'));
                window.TSSGSearchable.init($row.find('.tssg-jl-client'));
                window.TSSGSearchable.init($row.find('.tssg-jl-vendor'));
            }
            if (focus) $row.find('.searchable-input, input').first().trigger('focus');

            recompute();
            return $row;
        }

        // The cards are numbered in order; a removed line renumbers the rest.
        function renumber() {
            $rows.children('.tssg-jl-row').each(function (i) {
                $(this).find('.tssg-jl-row-number').text(i + 1);
            });
        }

        // The account picker's create row (a Works Admin's): the
        // quick-add modal with the type to choose, since a line has no
        // group; the new account joins every row's select under its
        // type and is selected on the row that asked.
        $grid.on('tssg:searchable-add-new', '.tssg-jl-account', function (e, detail) {
            if (!detail || detail.key !== 'account') return;

            var $asking = $(this);
            openQuickAdd({
                type:      '',
                fixed:     false,
                newUrl:    '',
                onCreated: function (d) {
                    $grid.find('.tssg-jl-account').add(template.content.querySelector('.tssg-jl-account')).each(function () {
                        var $select = $(this);
                        var $group  = $select.find('optgroup').filter(function () { return $(this).attr('label') === d.typeLabel; });
                        if (!$group.length) {
                            $group = $('<optgroup>').attr('label', d.typeLabel).appendTo($select);
                        }
                        $group.append($('<option>').attr('value', d.id).text(d.name));
                    });
                    window.TSSGSearchable.addOption($asking, d.id, d.name);
                    recompute();
                },
            });
        });

        // The sums, the difference and whether Post may be offered,
        // with the first reason it may not: the date's rule, then each
        // line's own fault by its number (a negative amount, both
        // sides, no account, an account with no amount), then fewer
        // than two lines with amounts, then the difference. The reason
        // shows in the Post panel and in the totals bar, which a phone
        // keeps pinned in view.
        function recompute() {
            var debits = 0, credits = 0, counted = 0, faults = [];

            renumber();

            var dated = dateFault();
            if (dated) faults.push(dated);

            $rows.children('.tssg-jl-row').each(function (i) {
                var $row    = $(this);
                var line    = 'Line ' + (i + 1);
                var debit   = money($row.find('.tssg-jl-debit').val());
                var credit  = money($row.find('.tssg-jl-credit').val());
                var account = $row.find('.tssg-jl-account').val();
                var blank   = debit === 0 && credit === 0;
                var fault   = '';

                if (debit < 0) {
                    fault = line + ': amounts are positive; enter a credit in the Credit column instead';
                } else if (credit < 0) {
                    fault = line + ': amounts are positive; enter a debit in the Debit column instead';
                } else if (debit > 0 && credit > 0) {
                    fault = line + ' carries a debit and a credit; keep one';
                } else if (!blank && !account) {
                    fault = line + ' needs an account';
                } else if (blank && account) {
                    fault = line + ' has an account but no amount';
                }

                $row.toggleClass('is-invalid', fault !== '');
                $row.find('.tssg-jl-row-amount').text(blank ? '' : (debit !== 0 ? 'Dr ' + fmt(debit) : '') + (debit !== 0 && credit !== 0 ? ' / ' : '') + (credit !== 0 ? 'Cr ' + fmt(credit) : ''));
                if (fault) faults.push(fault);
                if (blank || debit < 0 || credit < 0) return;

                counted++;
                debits  += debit;
                credits += credit;
            });

            debits  = Math.round(debits * 100) / 100;
            credits = Math.round(credits * 100) / 100;
            var difference = Math.round((debits - credits) * 100) / 100;

            $('.tssg-jl-sum-debits').text(fmt(debits));
            $('.tssg-jl-sum-credits').text(fmt(credits));
            $('.tssg-jl-sum-difference').text(fmt(Math.abs(difference))).toggleClass('is-zero', difference === 0);

            var reason = '';
            if (faults.length) {
                reason = faults[0] + '.';
            } else if (counted < 2) {
                reason = 'Add at least two lines with amounts.';
            } else if (difference !== 0) {
                reason = 'Debits and credits differ by ' + fmt(Math.abs(difference)) + '.';
            }

            var ready = reason === '' && debits > 0;
            $post.prop('disabled', !ready);
            $hint.text(ready ? 'The lines balance. Post writes the entry.' : reason);
            $reason.text(ready ? '' : reason).prop('hidden', ready);
        }

        // The lines with amounts, each with the number its card shows,
        // so a refusal from the server names the card the person sees
        // ("Line 2 names an archived vendor.") whatever blank rows sit
        // between.
        function lines() {
            var out = [];
            $rows.children('.tssg-jl-row').each(function (i) {
                var $row   = $(this);
                var debit  = money($row.find('.tssg-jl-debit').val());
                var credit = money($row.find('.tssg-jl-credit').val());
                if (debit <= 0 && credit <= 0) return;

                out.push({
                    number:      i + 1,
                    account_id:  $row.find('.tssg-jl-account').val() || '',
                    debit:       debit > 0 ? debit.toFixed(2) : '',
                    credit:      credit > 0 ? credit.toFixed(2) : '',
                    description: String($row.find('.tssg-jl-desc').val() || '').trim(),
                    client_ref:  $row.find('.tssg-jl-client').val() || '',
                    job_ref:     $row.find('.tssg-jl-job').val() || '',
                    vendor_id:   $row.find('.tssg-jl-vendor').val() || '',
                });
            });
            return out;
        }

        // A date after today is posted once the person confirms it,
        // here or when the server asks (a 409 carrying confirm).
        function post() {
            if ($post.prop('disabled')) return;

            var date  = $date.val() || '';
            var today = String($date.data('today') || '');

            if (today && date > today) {
                confirmFuture(date, function () { send(true); });
                return;
            }

            send(false);
        }

        function confirmFuture(date, fn) {
            window.TSSGBooksDates.confirmFuture('entry', date, fn, { title: 'Post a Future-Dated Entry', confirmLabel: 'Post Entry', verb: 'Post it?' });
        }

        function send(futureOk) {
            var label = $post.html();
            window.TSSGAjax.busyLabel($post.prop('disabled', true), 'Posting...');

            window.TSSGAjax.post('tssg_af_journal_post', {
                entry_date: $date.val(),
                memo:       $('#tssg-jl-memo').val(),
                lines:      lines(),
                future_ok:  futureOk ? 1 : 0,
            }, { silentFail: true })
                .done(function (d) {
                    window.TSSGDom.flashFeedback($feed, d.message || 'Posted.', 'success');
                    if (d.url) window.location.href = d.url;
                })
                .fail(function (res, textStatus) {
                    $post.html(label);
                    recompute();

                    if (res && res.data && res.data.confirm === 'future_date' && !futureOk) {
                        confirmFuture($date.val(), function () { send(true); });
                        return;
                    }

                    var msg = textStatus === 'error'
                        ? window.TSSGAjax.message(res, 'The entry was not posted.')
                        : 'Network error. Try again.';
                    window.TSSGDom.flashFeedback($feed, msg, 'error');
                });
        }

        $grid.on('click', '.tssg-jl-add', function () { addRow(true); });

        $grid.on('click', '.tssg-jl-remove', function () {
            $(this).closest('.tssg-jl-row').remove();
            if (!$rows.children('.tssg-jl-row').length) addRow(false);
            recompute();
        });

        $grid.on('input change', '[data-jl]', recompute);
        $date.on('input change', recompute);

        // A client fills the line's Job select with that client's
        // jobs; clearing the client empties it again (books-party.js).
        $grid.on('change', '.tssg-jl-client', function () {
            var $row = $(this).closest('.tssg-jl-row');
            window.TSSGBooksParty.loadJobs($(this).val(), $row.find('.tssg-jl-job'));
        });

        $post.on('click', post);

        // The memo grows with its text: two lines to start, as tall as
        // it needs after, within the 255 characters it may hold.
        var $memo = $('#tssg-jl-memo');
        function growMemo() {
            if (!$memo.length) return;
            $memo.css('height', 'auto').css('height', $memo[0].scrollHeight + 'px');
        }
        $memo.on('input', growMemo);
        growMemo();

        // On a phone the totals bar is pinned while the rows run past
        // the fold; the floating bubbles lift above it meanwhile.
        var $foot = $grid.find('.tssg-jl-foot');
        function pinBar() {
            if (!$foot.length) return;
            var phone  = window.matchMedia('(max-width: 782px)').matches;
            var rect   = $foot[0].getBoundingClientRect();
            var pinned = phone && rect.bottom >= window.innerHeight - 1 && rect.top > $rows[0].getBoundingClientRect().top;

            document.body.classList.toggle('tssg-jl-bar-pinned', pinned);
            document.body.style.setProperty('--tssg-jl-bar-h', Math.round(rect.height) + 'px');
        }
        $(window).on('scroll resize', pinBar);
        $grid.on('tssg:rows-changed', pinBar);

        var starting = parseInt($grid.data('starting-rows'), 10) || 2;
        for (var i = 0; i < starting; i++) addRow(false);
        pinBar();
    }

    // -- The Periods tab

    $(function () {
        var $lock = $('#tssg-lock-modal');
        if ($lock.length) bindLockModal($lock);

        var $close = $('#tssg-close-modal');
        if ($close.length) bindCloseModal($close);

        var $month = $('.tssg-month-lock-btn');
        if ($month.length) bindMonthLock($month, $('#tssg-month-lock-modal'));

    });

    function reloadSoon(delay) {
        window.setTimeout(function () { window.location.reload(); }, delay || 900);
    }

    function bindLockModal($modal) {
        var $date   = $('#tssg-lock-date');
        var $reason = $('#tssg-lock-reason');

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-lock-backdrop'),
            closeBtn:    $('#tssg-lock-close'),
            cancelBtn:   $('#tssg-lock-cancel'),
            submitBtn:   $('#tssg-lock-submit'),
            feedback:    $('#tssg-lock-feedback'),
            focusOnOpen: $date,
            resetForm:   function () { $reason.val(''); },
            onSubmit:    function (api) {
                if (!$date.val()) { api.feedback('Choose the date to lock through.', 'error'); return; }

                api.busy('Moving...');
                window.TSSGAjax.post('tssg_af_lock_date_move', {
                    lock_date: $date.val(),
                    reason:    $reason.val(),
                }, { silentFail: true })
                    .done(function (d) { api.feedback(d.message || 'Moved.', 'success'); reloadSoon(); })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'The lock date did not move.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        });

        $(document).on('click', '.tssg-ledger-lock-btn', function () { modal.open(); });

        // Remove the lock posts its own action with the same reason;
        // the modal's warning has already said what a closed year
        // loses.
        $modal.on('click', '#tssg-lock-remove', function () {
            var $btn      = $(this);
            var $feedback = $('#tssg-lock-feedback');

            $btn.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_lock_date_remove', { reason: $reason.val() }, { silentFail: true })
                .done(function (d) {
                    window.TSSGDom.flashFeedback($feedback, d.message || 'Lock date removed.', 'success');
                    reloadSoon();
                })
                .fail(function (res, textStatus) {
                    window.TSSGDom.flashFeedback($feedback, textStatus === 'error' ? window.TSSGAjax.message(res, 'The lock date was not removed.') : 'Network error. Try again.', 'error');
                    $btn.prop('disabled', false);
                });
        });
    }

    // Lock October, at the end of the month-end checklist: at once when
    // nothing is open and no earlier month locks with it, else through
    // the question, which names what is open. Either way the server
    // writes the log's reason from the checklist, and the tab reloads
    // into the locked month's line.
    function bindMonthLock($btn, $modal) {
        var month = String($btn.data('month'));

        function lockMonth() {
            return window.TSSGAjax.post('tssg_af_month_lock', { month: month }, { silentFail: true });
        }

        var modal = $modal.length ? window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-month-lock-backdrop'),
            closeBtn:  $('#tssg-month-lock-close'),
            cancelBtn: $('#tssg-month-lock-cancel'),
            submitBtn: $('#tssg-month-lock-submit'),
            feedback:  $('#tssg-month-lock-feedback'),
            onSubmit:  function (api) {
                api.busy('Locking...');
                lockMonth()
                    .done(function (d) { api.feedback(d.message || 'Locked.', 'success'); reloadSoon(); })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'The month was not locked.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        }) : null;

        $btn.on('click', function () {
            if (modal && String($btn.data('ask')) === '1') {
                modal.open();
                return;
            }

            var $feedback = $('.tssg-month-lock-feedback');
            window.TSSGAjax.withBusy($btn, 'Locking...', function () {
                return lockMonth()
                    .done(function (d) { $feedback.text(d.message || 'Locked.'); reloadSoon(); })
                    .fail(function (res, textStatus) {
                        $feedback.text(textStatus === 'error' ? window.TSSGAjax.message(res, 'The month was not locked.') : 'Network error. Try again.');
                    });
            });
        });
    }

    function bindCloseModal($modal) {
        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-close-backdrop'),
            closeBtn:  $('#tssg-close-close'),
            cancelBtn: $('#tssg-close-cancel'),
            submitBtn: $('#tssg-close-submit'),
            feedback:  $('#tssg-close-feedback'),
            onSubmit:  function (api) {
                api.busy('Closing...');
                window.TSSGAjax.post('tssg_af_year_close', {
                    fiscal_year: $('#tssg-close-fiscal-year').val(),
                }, { silentFail: true })
                    .done(function (d) { api.feedback(d.message || 'Closed.', 'success'); reloadSoon(); })
                    .fail(function (res, textStatus) {
                        api.feedback(textStatus === 'error' ? window.TSSGAjax.message(res, 'The year did not close.') : 'Network error. Try again.', 'error');
                        api.busy(false);
                    });
            },
        });

        $(document).on('click', '.tssg-ledger-close-btn', function () { modal.open(); });
    }

    $(document).on('click', '.tssg-ledger-reopen-btn', function () {
        var $btn = $(this);
        var year = $btn.data('fiscal-year');

        window.TSSGAjax.confirmThen({
            title:        'Reopen Fiscal Year ' + year,
            message:      'Reverse the closing entry and open the year again? The lock date stays where it is.',
            confirmLabel: 'Reopen',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () {
            $btn.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_year_reopen', { fiscal_year: year }, { errorFallback: 'The year did not reopen.' })
                .done(function () { window.location.reload(); })
                .fail(function () { $btn.prop('disabled', false); });
        });
    });

    // -- Post now

    $(document).on('click', '.tssg-ledger-post-now', function () {
        var $btn      = $(this);
        var $feedback = $('.tssg-ledger-run-feedback');

        $btn.prop('disabled', true);
        $feedback.text('Posting...');
        window.TSSGAjax.post('tssg_af_posting_run', {}, { silentFail: true })
            .done(function (d) { $feedback.text(d.message || 'Posting started.'); reloadSoon(4000); })
            .fail(function (res, textStatus) {
                $feedback.text(textStatus === 'error' ? window.TSSGAjax.message(res, "Couldn't start posting. Try again.") : 'Network error. Try again.');
                $btn.prop('disabled', false);
            });
    });

    // -- The entry view

    // The reversal's date starts where the page put it (the entry's
    // own date, or the first open day when that is locked). A date
    // after today posts on the second Reverse Entry, once the modal
    // has said so; changing the date asks again.
    function bindReverseModal($modal) {
        var $memo     = $('#tssg-reverse-memo');
        var $date     = $('#tssg-reverse-date');
        var today     = String($modal.data('today') || '');
        var confirmed = '';

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-reverse-backdrop'),
            closeBtn:    $('#tssg-reverse-close'),
            cancelBtn:   $('#tssg-reverse-cancel'),
            submitBtn:   $('#tssg-reverse-submit'),
            feedback:    $('#tssg-reverse-feedback'),
            focusOnOpen: $memo,
            resetForm:   function () {
                $memo.val('');
                $date.val($date.data('default') || $date.val());
                confirmed = '';
            },
            onSubmit:    submit,
        });

        $(document).on('click', '.tssg-ledger-reverse-btn', function () { modal.open(); });
        $date.on('change', function () { confirmed = ''; });

        function submit(api) {
            var memo = String($memo.val() || '').trim();
            var date = $date.val() || '';
            if (!date) { api.feedback('Choose the date the reversal takes.', 'error'); return; }
            if (!memo) { api.feedback('Say why the entry is reversed.', 'error'); return; }

            if (today && date > today && confirmed !== date) {
                confirmed = date;
                api.feedback('The reversal is dated ' + dayLabel(date) + ', after today. Select Reverse Entry again to post it on that date.', 'error');
                return;
            }

            api.busy('Reversing...');

            window.TSSGAjax.post('tssg_af_journal_reverse', {
                entry_id:      $('#tssg-reverse-entry-id').val(),
                memo:          memo,
                reversal_date: date,
                future_ok:     confirmed === date ? 1 : 0,
            }, { silentFail: true })
                .done(function (d) {
                    api.feedback(d.message || 'Reversed.', 'success');
                    if (d.url) window.location.href = d.url;
                })
                .fail(function (res, textStatus) {
                    var msg = textStatus === 'error'
                        ? window.TSSGAjax.message(res, 'The entry was not reversed.')
                        : 'Network error. Try again.';
                    api.feedback(msg, 'error');
                    api.busy(false);
                });
        }
    }

})(jQuery, window);

// assets/js/admin/books-move.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Books' cards on the Move from QuickBooks page (modules/setup.md 4
 * and 5), and the two of them the setup wizard opens inside its own
 * steps. Core's move.js owns the files, Check and Import, and
 * sends every input marked data-move-key with the run; this adds
 * what is Books' own inside its cards.
 *
 * Handles:
 *   The mapping table: Change opens a row's editor, built from the
 *     one template under the table. What the row then says is
 *     written into the row's hidden inputs, which ride Import, and
 *     into its line. Done saves the row (tssg_af_move_mapping_save),
 *     since a row brought in before is read from what was saved and
 *     not from the screen, and then presses the card's own Check
 *     again, so the counts above the table are what Import will
 *     do. A row that still lacks its answer marks the input it waits
 *     on data-move-required, which holds Import; so does an editor
 *     that holds a change Done has not kept. Use, on a new account
 *     that has a twin on the chart, sets the row against the twin as
 *     Change and Done would. window.TSSGBooksMove.set() writes a row
 *     from outside its editor and recheck() checks the file again,
 *     for the assistant's suggestions where the build carries them.
 *   The bills' categories: a row's Category holds Import while it
 *     is empty. Set every row with no category to fills the ones
 *     still empty at once. A credit set to Leave out needs no
 *     category, so its Category is let go, and what a credit's two
 *     answers come to is written to the row's hidden outcome, which
 *     core's move.js counts by.
 *   Use these balances: posts the Opening balances card's run to
 *     tssg_af_move_balances_use. Where an opening entry stands the
 *     handler answers the sentence that asks, and Replace the
 *     opening entry sends the same with confirm. Inside the setup
 *     wizard the page is drawn again, so the grid under the card
 *     shows what was kept; on the move page the card's standing
 *     line, the checklist and the tie-out are repainted.
 *   These are Works' own: posts the gap each side of the Opening
 *     balances tie-out showed to tssg_af_move_balances_own, draws the
 *     tie-out again from the answer and repaints the checklist
 *     through core's tssg:move-checks, which calls no file used.
 *   Compare: posts the Compare a trial balance card's run and the
 *     basis chosen to tssg_af_move_compare, and places the table it
 *     answers under the button. A change of basis takes the table
 *     away, since it no longer says what is chosen.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom
 */

(function ($, window) {
    'use strict';

    $(function () {
        // The kinds whose total a Schedule C line reports.
        var PROFIT_AND_LOSS = ['income', 'cost_of_sales', 'expense'];

        // -- The mapping table

        function input($row, field) {
            return $row.find('input[data-move-field="' + field + '"]');
        }

        function chosen($select) {
            return $select.find('option:selected').text().replace(/^- /, '').trim();
        }

        function lineApplies(kind) {
            return $.inArray(String(kind || '').split(':')[0], PROFIT_AND_LOSS) !== -1;
        }

        // What the editor says, as the hidden inputs hold it.
        function read($row) {
            var $editor = $row.find('[data-af-map-editor]');
            var books   = String($editor.find('[data-af-map-books]').val() || 'new');
            var kind    = books === 'new' ? String($editor.find('[data-af-map-kind]').val() || '') : '';
            var $line   = $editor.find('[data-af-map-line]');

            return {
                books:   books,
                kind:    kind,
                line:    books !== 'new' ? '' : ($line.length && lineApplies(kind) ? String($line.val() || 'none') : 'none'),
                reason:  books === 'skip' ? String($editor.find('[data-af-map-reason]').val() || '').trim() : '',
                account: books !== 'new' && books !== 'skip' ? chosen($editor.find('[data-af-map-books]')) : '',
                label:   kind ? chosen($editor.find('[data-af-map-kind]')) : ''
            };
        }

        // The row's line, as QuickBooksAccounts::summary() writes it.
        function summary($row, said) {
            if (said.books === 'skip') {
                return said.reason ? 'Skipped: ' + said.reason : 'Skipped';
            }
            if (said.books !== 'new') {
                return said.account;
            }
            if (!said.label) {
                return 'New account';
            }

            var under = String($row.attr('data-under') || '');

            return 'New account: ' + said.label
                + (under && said.kind.split(':')[1] !== 'bank' && said.kind.split(':')[1] !== 'credit_card' ? ', under ' + under : '')
                + (said.line && said.line !== 'none' ? ', Schedule C line ' + said.line : '');
        }

        // What the row still lacks before the chart can come in.
        function lacks($row, said) {
            if (said.books === 'new' && !said.kind) return 'Choose a kind of account.';
            if (said.books === 'skip' && $row.attr('data-has-balance') === '1' && !said.reason) {
                return 'Say why it is skipped: it has a balance in QuickBooks.';
            }
            return '';
        }

        // Show the parts of the editor the choice calls for.
        function arrange($row) {
            var $editor = $row.find('[data-af-map-editor]');
            var said    = read($row);
            var when    = said.books === 'new' || said.books === 'skip' ? said.books : 'map';

            $editor.find('[data-af-map-when]').each(function () {
                $(this).prop('hidden', $(this).attr('data-af-map-when') !== when);
            });
            $editor.find('[data-af-map-line-field]').prop('hidden', when !== 'new' || !lineApplies(said.kind));
            $editor.find('[data-af-map-reason-hint]').prop('hidden', $row.attr('data-has-balance') !== '1');
        }

        // What a row says, into the row: its inputs, its line, who
        // chose, and what holds Import. origin is '' for the
        // person's own choice; why is the line under a choice that
        // came from somewhere else.
        function write($row, said, origin, why) {
            input($row, 'books').val(said.books);
            input($row, 'kind').val(said.kind);
            input($row, 'line').val(said.line);
            input($row, 'reason').val(said.reason);
            input($row, 'origin').val(origin || '');

            input($row, 'kind').each(function () {
                this.toggleAttribute('data-move-required', said.books === 'new');
            });
            input($row, 'reason').each(function () {
                this.toggleAttribute('data-move-required', said.books === 'skip' && $row.attr('data-has-balance') === '1');
            });

            $row.find('[data-af-map-summary]').text(summary($row, said));
            $row.find('[data-af-map-why], [data-af-map-need], [data-af-map-instead]').remove();
            if (why) {
                $('<span>').addClass('field-hint').attr('data-af-map-why', '').text(why)
                    .insertAfter($row.find('[data-af-map-summary]'));
            }
            $row.toggleClass('is-waiting', lacks($row, said) !== '');

            // Core's move.js gates Import on a change it hears.
            input($row, 'books').trigger('change');
        }

        // An editor that holds a change Done has not kept holds
        // Import, as a row with no answer does: core's move.js counts
        // every empty input marked data-move-required. Check counted
        // the row as it read before the change.
        function unkept($row, on) {
            $row.find('[data-af-map-unkept]').remove();
            if (on) {
                $('<input type="hidden" data-af-map-unkept data-move-required>').appendTo($row.find('.tssg-af-map-choice'));
            }
        }

        // The editor's answer into the row. A row a person has
        // answered is theirs: nothing suggests for it afterwards.
        function sync($row) {
            $row.attr('data-af-map-touched', '1');
            unkept($row, true);
            write($row, read($row), '', '');
        }

        // What Check counted stopped being true when the row changed,
        // so the card's own Check is pressed again: it sends every row
        // as it now reads and the table is drawn from the answer. The
        // row is named, so its Change takes the focus back.
        function recheck($from) {
            var $card = $from.closest('[data-move-card]');

            $card.data('afMapReturn', String($from.attr('data-key') || ''));
            $card.find('[data-move-check]').trigger('click');
        }

        // A choice made for a row from outside its editor (the
        // assistant's suggestion, where the build carries
        // books-move-assist.js): written as the editor would write
        // it, with the editor emptied so Change builds it again from
        // what the row now says.
        window.TSSGBooksMove = {
            set: function ($row, said, origin, why) {
                $row.find('[data-af-map-editor]').prop('hidden', true).empty();
                $row.find('[data-af-map-change]').prop('hidden', false);
                unkept($row, false);
                write($row, said, origin, why);
            },
            recheck: recheck
        };

        function say($row, message) {
            $row.find('[data-af-map-said]').text(message);
        }

        function open($row) {
            var $editor = $row.find('[data-af-map-editor]');

            if (!$editor.children().length) {
                var template = $row.closest('[data-af-map]').find('[data-af-map-editor-template]')[0];
                if (!template) return;

                $editor.append(template.content ? template.content.cloneNode(true) : $(template).html());

                var books  = String(input($row, 'books').val() || 'new');
                var $books = $editor.find('[data-af-map-books]');

                // A row set against an account or skipped holds no
                // kind; New account then starts from what code offered.
                $books.val($books.find('option[value="' + books + '"]').length ? books : 'new');
                $editor.find('[data-af-map-kind]').val(input($row, 'kind').val() || $row.attr('data-kind') || '');
                $editor.find('[data-af-map-line]').val(input($row, 'line').val() || $row.attr('data-line') || 'none');
                $editor.find('[data-af-map-reason]').val(input($row, 'reason').val() || '');
            }

            arrange($row);
            say($row, '');
            $editor.prop('hidden', false);
            $row.find('[data-af-map-change]').prop('hidden', true);
            $editor.find('[data-af-map-books]').trigger('focus');
        }

        function close($row) {
            $row.find('[data-af-map-editor]').prop('hidden', true);
            $row.find('[data-af-map-change]').prop('hidden', false).trigger('focus');
        }

        // A row's answer as tssg_af_move_mapping_save takes it.
        function decision($row, said) {
            var kind = said.kind.split(':');

            return {
                source:     $row.closest('[data-af-map]').attr('data-source') || 'quickbooks',
                name:       $row.attr('data-name') || '',
                decision:   said.books === 'new' || said.books === 'skip' ? said.books : 'map',
                account_id: said.books !== 'new' && said.books !== 'skip' ? said.books : '',
                type:       kind[0] || '',
                subtype:    kind[1] || '',
                reason:     said.reason,
                qb_type:    $row.attr('data-qb-type') || '',
                qb_detail:  $row.attr('data-qb-detail') || ''
            };
        }

        function save($row) {
            var said    = read($row);
            var missing = lacks($row, said);
            var $done   = $row.find('[data-af-map-done]');

            sync($row);

            if (missing) {
                say($row, missing);
                return;
            }

            window.TSSGAjax.busyLabel($done.prop('disabled', true), 'Saving...');
            say($row, '');

            window.TSSGAjax.post('tssg_af_move_mapping_save', decision($row, said), { silentFail: true })
                .done(function () {
                    unkept($row, false);
                    close($row);
                    recheck($row);
                })
                .fail(function (res) {
                    say($row, window.TSSGAjax.message(res, 'That could not be saved. Check your connection and try again.'));
                })
                .always(function () {
                    $done.prop('disabled', false).text('Done');
                });
        }

        $(document).on('click', '[data-af-map-change]', function () {
            open($(this).closest('[data-af-map-row]'));
        });

        $(document).on('change input', '[data-af-map-editor] select, [data-af-map-editor] input', function () {
            var $row = $(this).closest('[data-af-map-row]');
            arrange($row);
            sync($row);
            say($row, 'Press Done to keep this.');
        });

        $(document).on('click', '[data-af-map-done]', function () {
            save($(this).closest('[data-af-map-row]'));
        });

        // A new account with a twin on the chart: Use sets the row
        // against the twin. Saved first, so a save that fails leaves
        // the row as it read.
        $(document).on('click', '[data-af-map-use]', function () {
            var $use = $(this);
            var $row = $use.closest('[data-af-map-row]');
            var said = {
                books:   String($use.attr('data-af-map-use') || ''),
                kind:    '',
                line:    '',
                reason:  '',
                account: String($use.attr('data-af-map-use-name') || ''),
                label:   ''
            };

            window.TSSGAjax.withBusy($use, 'Saving...', function () {
                return window.TSSGAjax.post('tssg_af_move_mapping_save', decision($row, said), {
                    errorFallback: 'That could not be saved. Check your connection and try again.'
                }).done(function () {
                    $row.attr('data-af-map-touched', '1');
                    window.TSSGBooksMove.set($row, said, '', '');
                    recheck($row);
                });
            });
        });

        // A row that waits for an answer opens on it, and the row a
        // check was pressed again for takes the focus back.
        $(document).on('tssg:move-found', '[data-move-card="accounts"]', function () {
            var $card = $(this);
            var key   = String($card.data('afMapReturn') || '');

            $card.removeData('afMapReturn');
            $card.find('[data-af-map-row].is-waiting').each(function () {
                open($(this));
            });

            if (key) {
                $card.find('[data-af-map-row]').filter(function () {
                    return String($(this).attr('data-key')) === key;
                }).find('[data-af-map-change]').trigger('focus');
            }
        });

        // -- The bills' categories

        // A category that is wanted holds Import while it is empty:
        // core's move.js reads the mark and the value together, so the
        // mark stays on a row for as long as the row takes a category.
        function requireCategory($select) {
            $select.each(function () {
                this.toggleAttribute('data-move-required', !$(this).prop('disabled'));
            });
        }

        $(document).on('change', '[data-af-move-all-categories]', function () {
            var category = String($(this).val() || '');
            if (!category) return;

            $(this).closest('[data-af-move-bills]')
                .find('[data-af-move-category]')
                .filter(function () { return !$(this).prop('disabled') && !$(this).val(); })
                .val(category)
                .trigger('change');
        });

        $(document).on('change', '[data-af-move-choice]', function () {
            var $category = $(this).closest('[data-af-move-credit]').find('[data-af-move-category]');

            $category.prop('disabled', String($(this).val()) === 'leave');
            requireCategory($category);
            $category.trigger('change');
        });

        // A credit's row settles on two answers, so what they come
        // to is kept in one hidden input that core's move.js counts
        // by (data-move-settles): left out, held with the vendor once
        // it has a category, or still waiting for one. The counts
        // above the table then follow the row as it is answered.
        $(document).on('change', '[data-af-move-credit] [data-af-move-category], [data-af-move-credit] [data-af-move-choice]', function () {
            var $row     = $(this).closest('[data-af-move-credit]');
            var $outcome = $row.find('[data-af-move-outcome]');
            var leave    = String($row.find('[data-af-move-choice]').val()) === 'leave';
            var now      = leave ? 'left' : ($row.find('[data-af-move-category]').val() ? 'brought' : '');

            if (!$outcome.length || String($outcome.val()) === now) return;

            $outcome.val(now).trigger('change');
        });

        // -- Use these balances

        function tell($wrap, message, type) {
            if (!$wrap.length) return;
            if (window.TSSGDom && window.TSSGDom.flashFeedback) {
                window.TSSGDom.flashFeedback($wrap, message, type || 'success', 0);
                return;
            }
            $wrap.find('.tssg-send-feedback-msg').text(message);
            $wrap.show();
        }

        function useBalances($block, confirmed) {
            var $use      = $block.find('[data-af-move-balances-use]');
            var $replace  = $block.find('[data-af-move-balances-replace]');
            var $ask      = $block.find('[data-af-move-balances-ask]');
            var $feedback = $block.find('[data-af-move-balances-feedback]');
            var $pressed  = confirmed ? $replace : $use;
            var label     = $pressed.text();

            $feedback.hide();
            $use.add($replace).prop('disabled', true);
            window.TSSGAjax.busyLabel($pressed, confirmed ? 'Replacing...' : 'Reading...');

            window.TSSGAjax.post('tssg_af_move_balances_use', {
                token:   $block.attr('data-token') || '',
                confirm: confirmed ? 1 : 0
            }, { silentFail: true })
                .done(function (d) {
                    $pressed.text(label);

                    // An opening entry stands: the person is asked once.
                    if (d.confirm) {
                        $ask.find('[data-af-move-balances-ask-text]').text(d.message || '');
                        $ask.prop('hidden', false);
                        $replace.prop('disabled', false).trigger('focus');
                        return;
                    }

                    $ask.prop('hidden', true);
                    tell($feedback, d.message || 'Done.', 'success');

                    // The wizard's own grid sits under the card and
                    // shows the kept balances once it is drawn again.
                    if (!d.posted && $('[data-opening-root]').length) {
                        window.setTimeout(function () { window.location.reload(); }, 900);
                        return;
                    }

                    if (d.tie !== undefined) {
                        $block.closest('[data-move-card]').find('[data-af-move-tie-region]').html(d.tie);
                    }
                    $block.find('[data-af-move-balances-hint]').text('');
                    $block.closest('[data-move-card]').trigger('tssg:move-standing', [d]);
                })
                .fail(function (res) {
                    $pressed.text(label);
                    $use.add($replace).prop('disabled', false);
                    tell($feedback, window.TSSGAjax.message(res, 'The balances could not be used. Check your connection and try again.'), 'error');
                });
        }

        $(document).on('click', '[data-af-move-balances-use]', function () {
            useBalances($(this).closest('[data-af-move-balances]'), false);
        });

        $(document).on('click', '[data-af-move-balances-replace]', function () {
            useBalances($(this).closest('[data-af-move-balances]'), true);
        });

        $(document).on('click', '[data-af-move-balances-keep]', function () {
            var $block = $(this).closest('[data-af-move-balances]');

            $block.find('[data-af-move-balances-ask]').prop('hidden', true);
            $block.find('[data-af-move-balances-use]').prop('disabled', false).trigger('focus');
        });

        // -- These are Works' own

        // The person's OK for a gap the tie-out names as Works' own
        // documents and nothing else, with each side's gap as the page
        // drew it, so the server keeps no OK for a figure not seen.
        // The OK writes nothing of a file, so a file on the card is
        // not called used: the checklist is repainted alone.
        $(document).on('click', '[data-af-move-tie-own]', function () {
            var $btn      = $(this);
            var $tie      = $btn.closest('[data-af-move-tie]');
            var $card     = $btn.closest('[data-move-card]');
            var $feedback = $tie.find('[data-af-move-tie-feedback]');
            var label     = $btn.text();

            $feedback.hide();
            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Keeping...');

            window.TSSGAjax.post('tssg_af_move_balances_own', {
                receivable: String($btn.attr('data-receivable') || ''),
                payable:    String($btn.attr('data-payable') || '')
            }, { silentFail: true })
                .done(function (d) {
                    var $fresh = $($.parseHTML(String(d.tie || '').trim())).filter('[data-af-move-tie]');

                    $tie.replaceWith($fresh);
                    tell($fresh.find('[data-af-move-tie-feedback]'), d.message || 'Kept.', 'success');
                    $card.trigger('tssg:move-checks', [d]);
                })
                .fail(function (res) {
                    $btn.prop('disabled', false).text(label);
                    tell($feedback, window.TSSGAjax.message(res, 'Your OK could not be kept. Check your connection and try again.'), 'error');
                });
        });

        // -- Compare a trial balance

        $(document).on('click', '[data-af-move-compare-run]', function () {
            var $btn      = $(this);
            var $block    = $btn.closest('[data-af-move-compare]');
            var $feedback = $block.find('[data-af-move-compare-feedback]');
            var label     = $btn.text();

            $feedback.hide();
            window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Comparing...');

            window.TSSGAjax.post('tssg_af_move_compare', {
                token: $block.attr('data-token') || '',
                basis: String($block.find('[data-af-move-compare-basis]').val() || 'accrual')
            }, { silentFail: true })
                .done(function (d) {
                    $block.find('[data-af-move-compare-table]').html(d.table || '');
                    $block.closest('[data-move-card]').trigger('tssg:move-standing', [d]);
                })
                .fail(function (res) {
                    tell($feedback, window.TSSGAjax.message(res, 'The comparison could not be read. Check your connection and try again.'), 'error');
                })
                .always(function () {
                    $btn.prop('disabled', false).text(label);
                });
        });

        $(document).on('change', '[data-af-move-compare-basis]', function () {
            $(this).closest('[data-af-move-compare]').find('[data-af-move-compare-table]').empty();
        });
    });
})(jQuery, window);

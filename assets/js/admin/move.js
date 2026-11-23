// assets/js/admin/move.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Move from QuickBooks (MOVE.md, The page), and any page that draws
 * a card of it.
 *
 * Handles:
 *   a file: dropped on the page's zone or chosen in a section (Upload
 *     directly to), posted to tssg_move_stage, which answers where
 *     each staged file belongs. A file a card recognises lands on
 *     that card; one nothing recognises is asked about with Which
 *     list is this?
 *   the tiles under the zone: one for each file, drawn as the upload
 *     component draws an upload. The ring fills while the file
 *     travels; then the tile is its thumbnail with the X that takes
 *     the file away, the list it was detected as, where it stands and
 *     the way down to its section, or why it was not read. One line
 *     above the tiles says what is still to do, since uploading a
 *     file imports nothing
 *   the file in a section: the same tile on the card, with the line
 *     under it that says how the file got there (auto-detected,
 *     uploaded directly, or read with columns a person picked)
 *   one file to a section at a time: a second file for a section that
 *     holds one waits its turn and says so. The page never removes a
 *     file a person did not remove: the earlier file stays, and Use
 *     it now swaps the two
 *   a folded section: on the move page a section shows its name and
 *     where it stands until a file lands in it or a person opens it
 *     (the Section component's collapse), so the page is as long as
 *     what is on it
 *   the files of an earlier visit: a staged file is kept a day on
 *     the server, and the page is handed the person's own
 *     (data-move-staged), so each is back in its section after a
 *     reload. A file an import has finished with is not among them
 *   which list: the list select and, where the card cannot find the
 *     columns it expects, the column selects, cloned from the page's
 *     templates and posted to tssg_move_assign. The form says why it
 *     asks and what the chosen list needs of a file, and holds its
 *     button while a column the list cannot do without has none.
 *     A reading of the file made elsewhere (the assistant's, where the
 *     build carries move-layout.js) reaches the question's form as
 *     tssg:move-read with the action that confirms it: the form shows
 *     what was read, its button reads Looks right and posts to that
 *     action, and a change to the list or a column makes the form the
 *     person's own again
 *   Check and Import: tssg_move_run in chunks until the pass has
 *     read its last row. Check writes nothing; both carry the
 *     person's answers, read from the inputs marked data-move-key
 *     inside the card. Import is held until a check has run, every
 *     answer is given, and the check counted something to write
 *   where a card stands while a file is on it: its standing line,
 *     and the line under the buttons, which says what Import is
 *     waiting for. An import that left rows waiting says so, and is
 *     never called finished
 *   what came back: the handler's markup placed as it came, the
 *     card's standing line and the checklist repainted
 *
 * An app's own controls inside a card listen for tssg:move-found and
 * tssg:move-result on the card. An input marked data-move-required
 * holds Import back until it has a value. A card whose own action
 * writes with no Import (one that is no list) hands what its handler
 * answered to tssg:move-standing on the card, and the standing line
 * and the checklist are repainted from it; one that writes nothing of
 * its file hands it to tssg:move-checks, which repaints the same and
 * leaves the file as it was.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGSection
 */

(function ($, window) {
    'use strict';

    $(function () {
        var $roots = $('.tssg-move');
        if (!$roots.length) return;

        // Beside the cards the checklist is read at a glance, so it
        // opens; on a phone it sits above them and stays folded.
        if (window.matchMedia && window.matchMedia('(min-width: 961px)').matches) {
            $('[data-move-checklist]').prop('open', true);
        }

        // -- Helpers

        function clone(name) {
            var template = document.querySelector('template[data-move-template="' + name + '"]');
            return template ? $(template.content.firstElementChild.cloneNode(true)) : $();
        }

        function feedback($wrap, message, type) {
            if (!$wrap.length) return;
            if (!message) {
                $wrap.hide();
                return;
            }
            if (window.TSSGDom && window.TSSGDom.flashFeedback) {
                window.TSSGDom.flashFeedback($wrap, message, type || 'error', 0);
                return;
            }
            $wrap.find('.tssg-send-feedback-msg').text(message);
            $wrap.show();
        }

        function failed(res, fallback) {
            return window.TSSGAjax.message(res, fallback);
        }

        /**
         * What to say when the answer was not one of Works' own: no
         * envelope came back, so the handler's sentence did not. The
         * status tells a lost connection from a server, or something
         * in front of it, that turned the request away.
         */
        function refused(xhr) {
            var status = (xhr && xhr.status) || 0;

            if (!status) {
                return 'No answer from the server. Check your connection and try again.';
            }
            if (status === 413) {
                return 'The server takes smaller uploads than this file.';
            }

            return 'The server turned the request away before Works saw it (error ' + status + '). '
                + 'Try again in a minute. If it keeps happening, the host\'s security filter is blocking it.';
        }

        function rowsLabel(rows) {
            return rows === 1 ? '1 row' : rows + ' rows';
        }

        /** "A", "A and B", "A, B and C". */
        function listed(words) {
            if (words.length < 2) return words.join('');

            return words.slice(0, -1).join(', ') + ' and ' + words[words.length - 1];
        }

        function cardFor($root, list) {
            return $root.find('[data-move-card="' + list + '"]');
        }

        function rootOf($card) {
            return $card.closest('.tssg-move');
        }

        /** The card that holds a file, by the file's token; empty when none does. */
        function holderOf($root, token) {
            return $root.find('[data-move-card]').filter(function () {
                var held = $(this).data('move');

                return !!held && held.token === token;
            });
        }

        function finalize(token) {
            if (token) window.TSSGAjax.post('tssg_move_finalize', { token: token }, { silentFail: true });
        }

        // A card on the move page is folded to its name and where it
        // stands. It opens when something lands on it, or when the
        // person is sent to it; it is never folded for them.
        function unfold($card) {
            if (!$card.hasClass('is-collapsed')) return;

            if (window.TSSGSection) {
                window.TSSGSection.open($card);
                return;
            }
            $card.removeClass('is-collapsed').addClass('is-expanded');
        }

        // -- A file's tile

        var uploads = 0;

        /**
         * How a file came to be read as its list, for its tile under
         * the zone and the line under its tile in the section: the
         * page worked it out, the person chose it in the section, or
         * its columns came from a layout or from a person.
         */
        function how(staged) {
            if (staged.how === 'kept')      return 'Read as ' + staged.label + ', with the columns picked last time';
            if (staged.how === 'picked')    return 'Read as ' + staged.label + ', with the columns you picked';
            if (staged.how === 'confirmed') return 'Read as ' + staged.label + ', with the columns you confirmed';
            if (staged.how === 'chosen')    return 'Read as ' + staged.label + ', the list you chose';
            if (staged.how === 'direct')    return 'Uploaded directly to ' + staged.label;

            return 'Auto-detected as ' + staged.label;
        }

        /** A tile's name and the icon of its kind: a Desktop list file is text, the rest are sheets. */
        function name($tile, file) {
            $tile.find('[data-move-tile-name]').text(file);
            $tile.find('[data-move-tile-icon]')
                .toggleClass('dashicons-media-text', /\.iif$/i.test(file))
                .toggleClass('dashicons-media-spreadsheet', !/\.iif$/i.test(file));
            $tile.find('[data-move-tile-remove-label]').text('Remove ' + file);
        }

        /** How far a travelling file has come, 0 to 100, on its tile's ring. */
        function ring($tile, percent) {
            var ringEl = $tile.find('[data-move-tile-ring]').get(0);
            if (ringEl) ringEl.style.setProperty('--pct', String(Math.max(0, Math.min(100, percent))));
        }

        /**
         * What a tile says: its state, its one line and, for a file in
         * a section, the way down to that section. While the file
         * travels the tile wears the ring and cannot be removed; one
         * that failed wears the upload component's error.
         */
        function mark($tile, state, status, $card, go) {
            var onCard = !!($card && $card.length);

            if (!$tile.length) return;

            $tile.attr('data-state', state)
                .toggleClass('is-uploading', state === 'uploading')
                .toggleClass('is-error', state === 'failed');
            $tile.find('[data-move-tile-status]').text(status);
            $tile.find('[data-move-tile-go]')
                .text(onCard ? (go || 'Go to ' + $card.attr('data-move-label')) : '')
                .attr('href', onCard ? '#' + $card.attr('id') : '#')
                .prop('hidden', !onCard);
            $tile.find('[data-move-tile-remove]').prop('hidden', state === 'uploading');
        }

        /**
         * The tile a key has under the zone, made when it has none and
         * placed before $before where one is given. A page that draws
         * one card alone has no zone, and answers nothing here.
         */
        function zoneTile($root, key, $before) {
            var $grid = $root.find('[data-move-tiles]').first();
            var $tile = $grid.children().filter(function () {
                return $(this).attr('data-key') === key;
            });

            if (!$grid.length || $tile.length || $before === false) return $tile;

            $tile = clone('tile').attr('data-key', key).attr('role', 'listitem');
            if ($before && $before.length) {
                $tile.insertBefore($before);
            } else {
                $grid.append($tile);
            }

            return $tile;
        }

        function untile($root, key) {
            zoneTile($root, key, false).remove();
            lead($root);
        }

        /**
         * The line over the tiles: how many files are uploaded and not
         * imported, and what is still to do. Uploading a file imports
         * nothing, and a person who has uploaded every file may well
         * think the move is done. It counts what is open and makes no
         * count of what was imported before: a finished file leaves
         * the page with a reload, and each section's own line says
         * what Works holds.
         */
        function lead($root) {
            var $lead  = $root.find('[data-move-tiles-lead]');
            var $tiles = $root.find('[data-move-tiles] [data-move-tile]');
            var open   = $tiles.filter('[data-state="landed"], [data-state="checked"], [data-state="stuck"], [data-state="partial"], [data-state="queued"]').length;
            var asked  = $tiles.filter('[data-state="asking"]').length;
            var done   = $tiles.filter('[data-state="done"], [data-state="nothing"]').length;
            var said   = [];

            if (!$lead.length) return;

            if (open) {
                said.push((open === 1 ? '1 file is uploaded and not imported yet.' : open + ' files are uploaded and not imported yet.')
                    + ' Open ' + (open === 1 ? 'its' : 'each one\'s') + ' section below, check the file there, then import it.');
            } else if (done && !asked) {
                said.push('Nothing here is waiting. Each section says what Works holds.');
            }
            if (asked) {
                said.push((asked === 1 ? '1 file needs' : asked + ' files need') + ' a list chosen below.');
            }

            $lead.text(said.join(' ')).prop('hidden', !said.length);
        }

        /** Where the file on a card stands, said on its tile under the zone. */
        function tell($card, state, status, go) {
            var held = $card.data('move');
            if (!held) return;

            mark(zoneTile(rootOf($card), held.token, false), state, status, $card, go);
            lead(rootOf($card));
        }

        // -- A file arrives

        function stage(file, list, $root, $card, done) {
            var fileName = file.name || 'The file';
            var data     = new FormData();
            var direct   = !!list;
            var $tile;

            data.append('action', 'tssg_move_stage');
            data.append('nonce', window.TSSGAjax.nonce('tssg_move_stage'));
            data.append('source', $root.data('source') || '');
            data.append('list', list || '');
            data.append('file', file, file.name || 'file');

            feedback(direct ? $card.find('[data-move-card-feedback]') : $root.find('[data-move-feedback]'), '');

            // A file is answered where it was put: under the zone for
            // one dropped there, in the section for one chosen in it.
            // First that it is travelling, then where it went or why
            // it did not.
            if (direct) {
                $tile = $card.find('[data-move-onfile] [data-move-tile]');
                $card.find('[data-move-choose-block]').prop('hidden', true);
                $card.find('[data-move-onfile]').prop('hidden', false);
                $card.find('[data-move-file-how]').text('');
            } else {
                $tile = zoneTile($root, 'upload-' + (++uploads));
            }

            name($tile, fileName);
            ring($tile, 0);
            mark($tile, 'uploading', 'Uploading...');

            function refuse(message) {
                if (direct) {
                    clear($card);
                    feedback($card.find('[data-move-card-feedback]'), fileName + ': ' + message);
                    return;
                }
                mark($tile, 'failed', message);
                lead($root);
            }

            $.ajax({
                url:         window.TSSGAjax.ajaxUrl(),
                method:      'POST',
                data:        data,
                processData: false,
                contentType: false,
                dataType:    'json',
                xhr: function () {
                    var xhr = $.ajaxSettings.xhr();

                    if (xhr.upload) {
                        xhr.upload.addEventListener('progress', function (e) {
                            if (!e.lengthComputable) return;

                            ring($tile, Math.round((e.loaded / e.total) * 100));
                            if (e.loaded >= e.total) $tile.find('[data-move-tile-status]').text('Reading...');
                        });
                    }

                    return xhr;
                },
            })
                .done(function (res) {
                    if (!res || !res.success) {
                        refuse(failed(res, 'It could not be read.'));
                        return;
                    }

                    ring($tile, 100);

                    // The travelling tile gives its place to the tile
                    // of each staged file: an IIF file may hold several
                    // lists, a file each.
                    $.each(res.data.files || [], function (i, staged) {
                        place(staged, $root, direct ? null : $tile);
                    });

                    if (!direct) $tile.remove();
                    lead($root);
                })
                .fail(function (xhr) {
                    refuse(failed(xhr && xhr.responseJSON, refused(xhr)));
                })
                .always(function () {
                    if (done) done();
                });
        }

        // One file at a time, so each answer lands before the next
        // asks. What an earlier drop failed on has been read by now.
        function stageAll(files, $root) {
            var queue = Array.prototype.slice.call(files);

            $root.find('[data-move-tiles] [data-state="failed"]').each(function () {
                untile($root, $(this).attr('data-key'));
            });

            (function next() {
                var file = queue.shift();
                if (file) stage(file, '', $root, $(), next);
            })();
        }

        // A staged file goes to its card, or to the question of which
        // list it is when no card knows, or when its card cannot find
        // the columns it expects. Its tile under the zone is made
        // here, where the travelling tile stood when there was one.
        function place(staged, $root, $before) {
            var $card = staged.list ? cardFor($root, staged.list) : $();

            name(zoneTile($root, staged.token, $before), staged.file);

            if (staged.ask || !$card.length) {
                ask(staged, $root, $card);
                return;
            }

            attach($card, staged);
        }

        // -- One file to a section

        function queued($card) {
            return $card.data('moveQueue') || [];
        }

        // A file for a section that holds another waits its turn.
        // Nothing is taken off the section to make room: the page
        // removes only what a person removes, and a page that opened
        // on two files for one section once dropped the older, which
        // somebody was still answering in another tab.
        function enqueue($card, staged) {
            var waiting = $.grep(queued($card), function (other) { return other.token !== staged.token; });

            waiting.push(staged);
            $card.data('moveQueue', waiting);

            mark(
                zoneTile(rootOf($card), staged.token, false),
                'queued',
                'Waiting its turn. ' + $card.attr('data-move-label') + ' has another file.',
                $card
            );
            turns($card);
            lead(rootOf($card));
        }

        // The line in a section that says another file waits for it,
        // with the press that swaps the two.
        function turns($card) {
            var waiting = queued($card);
            var held    = $card.data('move');
            var $row    = $card.find('[data-move-next]');

            $row.prop('hidden', !waiting.length || !held);
            if (!waiting.length) return;

            $row.find('[data-move-next-text]').text(
                waiting[0].file + ' is waiting for this list'
                + (waiting.length > 1 ? ', and ' + (waiting.length - 1) + ' more after it.' : '.')
            );
            $row.find('[data-move-next-go]').prop('disabled', !!(held && held.busy));
        }

        // The next waiting file takes a section that has just been freed.
        function advance($card) {
            var waiting = queued($card);
            var next    = waiting.shift();

            $card.data('moveQueue', waiting);
            if (next) attach($card, next);
            turns($card);
        }

        function attach($card, staged) {
            var held  = $card.data('move');
            var $tile = $card.find('[data-move-onfile] [data-move-tile]');
            var said  = how(staged);

            if (held && held.token && held.token !== staged.token) {
                enqueue($card, staged);
                return;
            }

            unfold($card);

            $card.data('move', {
                token: staged.token, busy: false, checked: false, brought: false, nothing: false, stuck: false, refused: false,
                waits: parseInt(staged.waits, 10) || 0,
                file: staged.file, said: said, label: staged.label, walks: !!staged.walks,
                // Why the card cannot run yet, where it cannot: the
                // file waits on it all the same.
                blocked: staged.blocked || '',
                // The file as the server described it, for a file
                // that steps back and takes the section again later.
                staged: staged,
            });

            // The file in the section: its tile, and how it got here.
            name($tile, staged.file);
            mark($tile, 'landed', rowsLabel(staged.rows));
            $card.find('[data-move-file-how]').text(said);
            $card.find('[data-move-onfile]').prop('hidden', false);
            $card.find('[data-move-choose-block]').prop('hidden', true);

            $card.find('[data-move-ask-here]').prop('hidden', true).empty();
            $card.find('[data-move-found], [data-move-result], [data-move-progress]').prop('hidden', true).empty();
            $card.find('[data-move-actions]').prop('hidden', false);
            $card.find('[data-move-check]').prop('disabled', !!staged.blocked);
            $card.find('[data-move-bring]').prop('disabled', true);

            // A card that cannot run yet says why. One that can, and
            // was handed a file another card reads more surely, says
            // which and offers the press that takes it there.
            feedback($card.find('[data-move-card-feedback]'), staged.blocked || '');
            looks($card, staged);

            // Every file in a section has its tile under the zone,
            // dropped there or chosen here: the tiles are where the
            // files stand, and the line over them counts them.
            name(zoneTile(rootOf($card), staged.token), staged.file);
            landed($card);

            turns($card);
            paint($card);
        }

        /** A file in its section and not yet checked, said on its tile under the zone. */
        function landed($card) {
            var held = $card.data('move');
            if (!held) return;

            if (held.waits) {
                tell($card, 'partial', 'Partly imported. ' + rowsLabel(held.waits) + ' still ' + (held.waits === 1 ? 'waits.' : 'wait.'));
                return;
            }

            // A file for a section that cannot run yet waits there,
            // and its tile says what for, not what to press.
            if (held.blocked) {
                tell($card, 'stuck', held.said + '. It waits there: ' + held.blocked);
                return;
            }

            tell(
                $card,
                'landed',
                held.said + '. ' + (held.walks ? 'Not imported yet.' : 'Not checked yet.'),
                'Go to ' + held.label + (held.walks ? ' to check and import it' : ' to check it')
            );
        }

        // A file chosen on a card that another card reads more
        // surely: the card says which, with the one press that moves
        // the file there. The person chose this list and is not
        // overruled.
        function looks($card, staged) {
            var $row = $card.find('[data-move-looks]');
            var on   = !!(staged && staged.looks && staged.looksList);

            $row.prop('hidden', !on);
            if (!on) return;

            $row.find('[data-move-looks-text]').text('This file looks more like ' + staged.looks + '.');
            $row.find('[data-move-to]').text('Move it to ' + staged.looks).attr('data-move-to', staged.looksList);
        }

        // Settle a staged file on another card: the server reads it
        // as that card's list, and the file moves with its token, so
        // nothing is uploaded twice. $from is the card it leaves, or
        // the question a card asked.
        function moveTo($from, token, list, $root, $button) {
            window.TSSGAjax.withBusy($button, 'Moving...', function () {
                return window.TSSGAjax.post('tssg_move_assign', { token: token, list: list, mapping: '{}' }, { silentFail: true })
                    .done(function (staged) {
                        var $card = $from.closest('[data-move-card]');

                        // The card lets go of the file without
                        // discarding it: it is another card's now.
                        clear($card);
                        place(staged, $root);
                        advance($card);
                    })
                    .fail(function (res, status, xhr) {
                        feedback(
                            $from.closest('[data-move-card]').find('[data-move-card-feedback]'),
                            failed(res, res ? 'The file could not be moved.' : refused(xhr))
                        );
                    });
            });
        }

        // A section with no file on it, as it was drawn: nothing is
        // removed on the server here.
        function clear($card) {
            $card.removeData('move');
            $card.find('[data-move-file]').val('');
            $card.find('[data-move-onfile]').prop('hidden', true);
            mark($card.find('[data-move-onfile] [data-move-tile]'), '', '');
            $card.find('[data-move-choose-block]').prop('hidden', false);
            $card.find('[data-move-found], [data-move-result], [data-move-progress], [data-move-ask-here]').prop('hidden', true).empty();
            $card.find('[data-move-actions]').prop('hidden', true);
            $card.find('[data-move-looks]').prop('hidden', true);
            feedback($card.find('[data-move-card-feedback]'), '');
            turns($card);
            paint($card);
        }

        // The X on a section's file: the file is removed from the
        // server and from the page, and the next one waiting for the
        // section, where there is one, takes its place.
        function remove($card) {
            var held = $card.data('move');

            if (held && held.busy) return;
            if (held && held.token) {
                finalize(held.token);
                untile(rootOf($card), held.token);
            }

            clear($card);
            advance($card);
        }

        // Use it now: the file in the section and the first one
        // waiting for it change places. Neither is removed; a file
        // that has finished gives up its place for good.
        function swap($card) {
            var held    = $card.data('move');
            var waiting = queued($card);
            var next    = waiting.shift();

            if (!next || (held && held.busy)) return;

            if (held && !held.brought) {
                waiting.push($.extend({}, held.staged, { waits: held.waits }));
            }

            $card.data('moveQueue', waiting);
            $card.removeData('move');
            attach($card, next);

            // The file that stepped back says so on its tile, in the
            // words it arrived with.
            if (held && !held.brought) {
                mark(
                    zoneTile(rootOf($card), held.token, false),
                    'queued',
                    'Waiting its turn. ' + $card.attr('data-move-label') + ' has another file.',
                    $card
                );
                lead(rootOf($card));
            }
        }

        // The X on a tile under the zone: whatever holds the file lets
        // it go. A tile that only reports a failure is taken away.
        function discard($root, key) {
            var $tile   = zoneTile($root, key, false);
            var state   = $tile.attr('data-state') || '';
            var $holder = holderOf($root, key);
            var $form;

            if (state === 'uploading') return;

            if ($holder.length) {
                remove($holder);
                return;
            }

            $form = $root.find('[data-move-ask]').filter(function () {
                var asked = $(this).data('ask');

                return !!asked && asked.token === key;
            });
            if ($form.length) {
                unask($form);
                return;
            }

            $root.find('[data-move-card]').each(function () {
                var $card = $(this);
                var kept  = $.grep(queued($card), function (other) { return other.token !== key; });

                if (kept.length !== queued($card).length) {
                    $card.data('moveQueue', kept);
                    turns($card);
                }
            });

            if (state !== 'failed') finalize(key);
            untile($root, key);
        }

        // -- Where a card stands

        function waiting($card) {
            return $card.find('[data-move-required]').filter(function () {
                return !$(this).val();
            }).length;
        }

        /** The counts a check drew, as they stand now: an answer given under them has moved its row. */
        function counts($card) {
            var out = {};

            $card.find('[data-move-found] [data-move-count]').each(function () {
                out[$(this).attr('data-move-count')] = parseInt($(this).attr('data-count'), 10) || 0;
            });

            return out;
        }

        function sum(tally, keys) {
            var total = 0;

            $.each(keys, function (i, key) {
                total += parseInt(tally[key], 10) || 0;
            });

            return total;
        }

        // What a check counted, as an import would act on it. Nothing:
        // every row it read is already in Works. Stuck: nothing would
        // be written and rows wait for something outside the file, so
        // an import would end having done nothing.
        function judge($card, gone) {
            var held  = $card.data('move');
            var tally = counts($card);
            var writes;

            if (!held) return;

            writes       = sum(tally, ['brought', 'matched', 'left']) + (gone || held.gone || 0);
            held.nothing = writes === 0 && sum(tally, ['held', 'asked']) === 0 && sum(tally, ['already']) > 0;
            held.stuck   = writes === 0 && sum(tally, ['held', 'asked']) > 0;
        }

        /**
         * A card says where it stands in two places. Its standing line
         * is what Works holds of its list, from the server. While a
         * file is on the card the line says where that file stands,
         * since "Not started" or last week's run is not what the
         * person is looking at, and what Works already holds moves to
         * the line under it. Once the file is in, the server's line
         * leads again. The line under the buttons says what each
         * press does and, while Import is held, what it is held for.
         */
        function paint($card) {
            var held    = $card.data('move');
            var $line   = $card.find('[data-move-standing]');
            var $before = $card.find('[data-move-standing-before]');
            var stood   = $line.attr('data-stands') || '';
            var walks   = $card.attr('data-walks') === '1';
            var hint    = 'Check reads the file and saves nothing.';
            var state;

            if (!held || held.brought) {
                $line.text(stood || $line.attr('data-none'));
                $before.text('').prop('hidden', true);
                if (!held) return;
            } else {
                if (held.blocked) {
                    state = 'File uploaded. It waits here until this section can run.';
                } else if (!walks) {
                    // A card that reads its file whole may refuse it:
                    // "File read." over a refusal read as a file that
                    // had been taken.
                    state = held.refused
                        ? 'This file cannot be used as it is. The reason is below.'
                        : (held.checked ? 'File read.' : 'File ready to check.');
                } else if (held.waits && !held.checked) {
                    state = 'Partly imported. ' + rowsLabel(held.waits) + ' still ' + (held.waits === 1 ? 'waits.' : 'wait.');
                } else if (held.nothing) {
                    state = 'Checked. Nothing in this file is new to Works.';
                } else if (held.stuck && !waiting($card)) {
                    state = 'Checked. Nothing in this file can be imported yet.';
                } else if (stood) {
                    state = held.checked ? 'Checked. This file is not imported yet.' : 'File ready. This file is not imported yet.';
                } else {
                    state = held.checked ? 'Checked. Nothing imported yet.' : 'File ready. Nothing imported yet.';
                }

                $line.text(state);
                $before.text(stood ? 'So far: ' + stood : '').prop('hidden', !stood);
            }

            if (walks && held.brought) {
                hint = 'This file is imported. Check it again to see what a second import would do, or remove it.';
            } else if (walks && held.waits && !held.checked) {
                hint = 'Some rows are still waiting. When what they wait for is in Works, check the file again and import the rest.';
            } else if (walks && !held.checked) {
                hint = 'Check reads the file and saves nothing. Import opens once the file has been checked.';
            } else if (walks && held.nothing) {
                hint = 'There is nothing to import: every row is already in Works.';
            } else if (walks && waiting($card)) {
                hint = 'Import is waiting for an answer above.';
            } else if (walks && held.stuck) {
                hint = 'There is nothing to import yet: every row left is waiting. Waiting for you, above, says what for.';
            } else if (walks) {
                hint = 'Import saves what Check counted.';
            }

            $card.find('[data-move-actions-hint]').text(held.busy ? '' : hint);
            $card.find('[data-move-onfile] [data-move-tile-remove]').prop('disabled', !!held.busy);
        }

        // -- Which list is this?

        function ask(staged, $root, $card) {
            var $form = clone('ask');
            if (!$form.length) return;

            var lists  = (staged.ask && staged.ask.lists) || {};
            var $list  = $form.find('[data-move-ask-list]');
            // A section that already holds a file asks under the zone:
            // its own region belongs to the file it holds.
            var onCard = $card.length > 0 && !$card.data('move');
            var why;

            $form.data('ask', { token: staged.token, staged: staged });
            $form.find('[data-move-ask-name]').text(staged.file);
            $form.find('[data-move-ask-rows]').text(rowsLabel(staged.rows));

            $.each(lists, function (key, list) {
                $list.append($('<option>').val(key).text(list.label));
            });

            // A file chosen in a section has said which list it is;
            // what is left to ask is the columns. One dropped on the
            // page said nothing, and no card knew it.
            if (onCard) {
                why = staged.looks
                    ? 'This file looks like ' + staged.looks + ', not ' + staged.label + '. Move it to ' + staged.looks
                        + ', or if it is ' + staged.label + ', pick its columns below.'
                    : staged.label + ' could not find every column it needs in this file. Pick them below, or remove the file.';

                $form.find('[data-move-ask-move]')
                    .text('Move it to ' + (staged.looks || ''))
                    .attr('data-move-ask-move', staged.looksList || '')
                    .prop('hidden', !(staged.looks && staged.looksList));

                $list.val(staged.list).closest('.field').prop('hidden', true);
                columns($form);
                unfold($card);
                $card.find('[data-move-ask-here]').empty().append($form).prop('hidden', false);
                $card.find('[data-move-choose-block], [data-move-onfile]').prop('hidden', true);
                // The section's own tile travelled with the file and
                // rests while the question stands in its place.
                mark($card.find('[data-move-onfile] [data-move-tile]'), '', '');

                mark(zoneTile($root, staged.token, false), 'asking', staged.label + ' needs its columns picked.', $card);
            } else {
                why = 'Works could not tell which list this file is: nothing here recognized its columns. '
                    + 'Choose the list, or remove the file if it is not one of these exports.';

                if (staged.list) {
                    $list.val(staged.list);
                    columns($form);
                }
                $root.find('[data-move-asks]').append($form).prop('hidden', false);

                mark(zoneTile($root, staged.token, false), 'asking', 'Works could not tell which list this is. Choose it below.');
            }

            $form.find('[data-move-ask-why]').text(why);
            reads($form);
            fits($form);
            lead($root);
        }

        /** The chosen list of a question's form, with its fields and what it needs; null while none is chosen. */
        function chosen($form) {
            var held  = $form.data('ask');
            var asked = (held && held.staged.ask) || {};
            var list  = String($form.find('[data-move-ask-list]').val() || '');

            return (asked.lists && asked.lists[list]) || null;
        }

        // Under the list: what it needs of a file and a few of the
        // columns it reads besides, so the choice is not made blind.
        function reads($form) {
            var list  = chosen($form);
            var $line = $form.find('[data-move-ask-reads]');

            if (!list || $form.find('[data-move-ask-list]').closest('.field').prop('hidden')) {
                $line.prop('hidden', true).text('');
                return;
            }

            var needs  = list.needs || [];
            var others = [];

            $.each(list.fields || {}, function (key, label) {
                if (needs.indexOf(key) < 0) others.push(label);
            });

            var needed = $.map(needs, function (key) { return list.fields[key] || key; });
            var shown  = others.slice(0, 4);
            var text   = needed.length ? list.label + ' needs a column for ' + listed(needed) + '.' : '';

            if (shown.length) {
                text += (text ? ' It also reads ' : list.label + ' reads ')
                    + (others.length > shown.length ? shown.join(', ') + ' and ' + (others.length - shown.length) + ' more' : listed(shown))
                    + '.';
            }

            $line.text(text).prop('hidden', !text);
        }

        // The column selects, drawn once the card cannot find its own:
        // each of the file's columns against the chosen list's fields.
        function columns($form) {
            var held   = $form.data('ask');
            var asked  = held.staged.ask || {};
            var list   = chosen($form);
            var fields = (list && list.fields) || {};
            var $wrap  = $form.find('[data-move-columns]').empty();

            var missing = asked.missing || [];

            // Nothing is missing and nobody read the file for the
            // card: the card found its own columns.
            if (!missing.length && !held.staged.read) {
                $form.find('[data-move-ask-columns]').prop('hidden', true);
                return;
            }

            $.each(asked.columns || [], function (i, column) {
                var $row    = clone('column');
                var $select = $row.find('[data-move-column-field]').attr('data-index', column.index);

                $row.find('[data-move-column-header]').text(column.header || 'Column ' + (column.index + 1));
                $row.find('[data-move-column-sample]').text(column.sample || '');

                $.each(fields, function (key, label) {
                    $select.append($('<option>').val(key).text(label));
                });
                if (column.field && fields[column.field]) $select.val(column.field);

                $wrap.append($row);
            });

            $form.find('[data-move-ask-columns]').prop('hidden', false);
        }

        /**
         * Hold the form's button while it could only be refused: no
         * list chosen, or the columns are on show and one the list
         * cannot do without has none picked. The line over the
         * columns says which, and follows the selects as they change.
         */
        function fits($form) {
            var list   = chosen($form);
            var $save  = $form.find('[data-move-ask-save]');
            var $said  = $form.find('[data-move-ask-missing]');
            var picked = {};

            if (!list) {
                $save.prop('disabled', true);
                return;
            }

            if ($form.find('[data-move-ask-columns]').prop('hidden')) {
                $save.prop('disabled', false);
                return;
            }

            $form.find('[data-move-column-field]').each(function () {
                if ($(this).val()) picked[$(this).val()] = true;
            });

            var lacking = $.map(list.needs || [], function (key) {
                return picked[key] ? null : (list.fields[key] || key);
            });

            $said.text(lacking.length
                ? 'Still to pick: ' + listed(lacking) + '. ' + list.label + ' cannot be read without ' + (lacking.length === 1 ? 'it' : 'them') + '.'
                : 'Every column ' + list.label + ' needs is picked. The rest are optional.');
            $save.prop('disabled', lacking.length > 0);
        }

        function assign($form, $root) {
            var held    = $form.data('ask');
            var $save   = $form.find('[data-move-ask-save]');
            var action  = $form.data('confirm') || '';
            var mapping = {};

            if (!$form.find('[data-move-ask-columns]').prop('hidden')) {
                $form.find('[data-move-column-field]').each(function () {
                    mapping[$(this).attr('data-index')] = $(this).val() || '';
                });
            }

            $save.prop('disabled', true);

            // A reading the person confirms is kept by the action it
            // came with; a form they filled or changed is theirs.
            window.TSSGAjax.post(action || 'tssg_move_assign', {
                token:   held.token,
                list:    $form.find('[data-move-ask-list]').val() || '',
                mapping: JSON.stringify(mapping),
            }, { silentFail: true })
                .done(function (staged) {
                    var $card = cardFor($root, staged.list);

                    // Still short of a column: ask again, with the
                    // columns to pick from.
                    if (staged.ask) {
                        held.staged = staged;
                        columns($form);
                        confirming($form, '');
                        return;
                    }

                    drop($form);
                    if ($card.length) attach($card, staged);
                    lead($root);
                })
                .fail(function (res, status, xhr) {
                    fits($form);
                    feedback(
                        $root.find('[data-move-feedback]').add($form.closest('[data-move-card]').find('[data-move-card-feedback]')).first(),
                        failed(res, res ? 'That could not be saved.' : refused(xhr))
                    );
                });
        }

        // What the form's button says and where it posts: Looks right
        // to the action a complete reading came with, else Use this
        // list to the page's own.
        function confirming($form, action) {
            $form.data('confirm', action || '');
            $form.find('[data-move-ask-save]').text(action ? 'Looks right' : 'Use this list');
            fits($form);
        }

        // Take a question's form off the page: from under the zone, or
        // from the region of the card it was asked on.
        function drop($form) {
            var $here = $form.closest('[data-move-ask-here]');

            if ($here.length) {
                $here.prop('hidden', true).empty();
                return;
            }

            var $asks = $form.closest('[data-move-asks]');
            var $root = $form.closest('.tssg-move');

            $form.remove();
            if (!$asks.children().length) $asks.prop('hidden', true);
            lead($root);
        }

        // Remove the file a question is about: the file goes from the
        // server and the page, and a section that asked is as it was.
        function unask($form) {
            var $card = $form.closest('[data-move-card]');
            var $root = $form.closest('.tssg-move');
            var held  = $form.data('ask');

            if (held && held.token) {
                finalize(held.token);
                untile($root, held.token);
            }

            drop($form);
            if ($card.length) {
                clear($card);
                advance($card);
            }
        }

        // -- Check and Import

        // What the person chose inside the card, row key => field =>
        // value: a question's answer, a credit's choice, a category.
        // What was said of the whole file is keyed _run, beside again:
        // a card's own question of the file, marked data-move-key
        // "_run" (the CRM's Customers card's People or Businesses).
        function answers($card) {
            var out = {};

            $card.find('[data-move-key][data-move-field]').each(function () {
                var $input = $(this);
                var value;

                if ($input.is(':checkbox')) {
                    value = $input.prop('checked') ? '1' : '';
                } else if ($input.is(':radio')) {
                    if (!$input.prop('checked')) return;
                    value = $input.val();
                } else {
                    value = $input.val();
                }

                if (value === '' || value === null || value === undefined) return;

                var key = String($input.attr('data-move-key'));
                out[key] = out[key] || {};
                out[key][String($input.attr('data-move-field'))] = String(value);
            });

            if ($card.find('[data-move-again]').prop('checked')) {
                out._run = $.extend(out._run || {}, { again: '1' });
            }

            return out;
        }

        // Import waits for a check, for whatever the card marked
        // required, a question among them, and for a file that holds
        // something to write; the line under it says which. The
        // counts are read as they stand, so an answer that moved a
        // row out of waiting opens the press it was holding.
        function gate($card) {
            var held = $card.data('move');

            if (held && held.checked) judge($card);

            $card.find('[data-move-bring]').prop(
                'disabled',
                !held || held.busy || !held.checked || held.nothing || held.stuck || waiting($card) > 0
            );
            turns($card);
            paint($card);
        }

        // -- Counts that follow the answers

        // A check's counts are of the file as it was read. An answer
        // given under them settles a row that waited: the row leaves
        // the count it waited in and joins the one its answer names,
        // so the figures stay what Import will do. The input says
        // which: data-move-from (held unless said) and
        // data-move-settles, one outcome or value:outcome pairs.
        function settles($input) {
            var value = $input.is(':checkbox') ? ($input.prop('checked') ? '1' : '') : String($input.val() || '');
            var rule  = String($input.attr('data-move-settles') || '');
            var to    = '';

            if (value === '' || rule === '') return '';
            if (rule.indexOf(':') === -1) return rule;

            $.each(rule.split(','), function (i, pair) {
                var parts = pair.split(':');
                if (parts[0] === value) to = parts[1] || '';
            });

            return to;
        }

        function bump($card, key, by) {
            var $count = $card.find('[data-move-found] [data-move-count="' + key + '"]');
            var now;

            if (!$count.length) return;

            now = Math.max(0, (parseInt($count.attr('data-count'), 10) || 0) + by);
            $count.attr('data-count', now)
                .toggleClass('is-none', now === 0)
                .prop('hidden', now === 0 && $.inArray(key, ['brought', 'already', 'matched', 'left']) === -1)
                .find('[data-move-count-figure]').text(now.toLocaleString());
        }

        // What each answer starts from, as the check drew it: a
        // control the card filled in is counted where it settles.
        function tallied($card) {
            $card.find('[data-move-found] [data-move-settles]').each(function () {
                $(this).data('moveSettled', settles($(this)));
            });
        }

        function recount($input) {
            var $card = $input.closest('[data-move-card]');
            var from  = String($input.attr('data-move-from') || 'held');
            var was   = $input.data('moveSettled') || '';
            var now   = settles($input);
            var open;

            if (was !== now) {
                bump($card, was || from, -1);
                bump($card, now || from, 1);
                $input.data('moveSettled', now);
            }

            open = $card.find('[data-move-question]').filter(function () { return !$(this).val(); }).length;
            $card.find('[data-move-questions-lead]')
                .text(open === 0 ? 'Every row has its answer.' : (open === 1 ? '1 row needs your answer' : open + ' rows need your answer'))
                .toggleClass('is-settled', open === 0);
        }

        function progress($card, text) {
            $card.find('[data-move-progress]').text(text).prop('hidden', !text);
        }

        function run($card, dry) {
            var held = $card.data('move');
            if (!held || held.busy) return;

            held.busy     = true;
            held.bringing = !dry;
            $card.find('[data-move-check], [data-move-bring]').prop('disabled', true);
            feedback($card.find('[data-move-card-feedback]'), '');
            progress($card, dry ? 'Checking...' : 'Importing...');
            turns($card);
            paint($card);

            var body = { token: held.token, dry: dry ? 1 : 0, answers: JSON.stringify(answers($card)) };

            (function chunk() {
                window.TSSGAjax.post('tssg_move_run', body, { silentFail: true })
                    .done(function (d) {
                        if (!d.done) {
                            progress($card, (dry ? 'Checking' : 'Importing') + ', ' + d.offset + ' of ' + d.total + '...');
                            chunk();
                            return;
                        }

                        held.busy     = false;
                        held.bringing = false;
                        progress($card, '');
                        $card.find('[data-move-check]').prop('disabled', false);

                        if (dry || d.found !== undefined) {
                            held.checked = true;
                            held.brought = false;
                            held.waits   = 0;
                            held.refused = !!d.refused;
                            held.gone    = d.tally ? (parseInt(d.tally.gone, 10) || 0) : 0;
                            $card.find('[data-move-result]').prop('hidden', true).empty();
                            $card.find('[data-move-found]').html(d.found || '').prop('hidden', false);
                            tallied($card);
                            gate($card);

                            // Where the file stands now, on its tile
                            // under the zone.
                            if (held.refused) {
                                tell($card, 'refused', 'Cannot be used as it is. ' + held.label + ' says why.');
                            } else if (!held.walks) {
                                tell($card, 'checked', 'Read. ' + held.label + ' shows what is in it.');
                            } else if (held.nothing) {
                                tell($card, 'nothing', 'Checked. Nothing in it is new to Works.');
                            } else if (held.stuck && !waiting($card)) {
                                tell($card, 'stuck', 'Checked. Its rows are waiting. ' + held.label + ' says what for.');
                            } else {
                                tell($card, 'checked', 'Checked. Not imported yet.', 'Go to ' + held.label + ' to import it');
                            }

                            $card.trigger('tssg:move-found', [d]);
                            return;
                        }

                        // An import that left rows waiting is not
                        // finished, and is not called so: the file
                        // stays in its section, on this page and
                        // after a reload, until what the rows wait
                        // for is in Works and the rest is imported.
                        held.checked = false;
                        held.waits   = parseInt(d.waits, 10) || 0;
                        held.brought = held.waits === 0;
                        held.nothing = false;
                        held.stuck   = false;
                        $card.find('[data-move-found]').prop('hidden', true).empty();
                        // The result says of this run what the standing
                        // panel said of the last one.
                        $card.find('[data-move-standing-panel]').empty();
                        $card.find('[data-move-result]').html(d.result || '').prop('hidden', false);
                        standing($card, d);
                        gate($card);

                        if (held.waits) {
                            tell($card, 'partial', 'Partly imported. ' + rowsLabel(held.waits) + ' still ' + (held.waits === 1 ? 'waits.' : 'wait.'));
                        } else {
                            tell($card, 'done', 'Imported. ' + held.label + ' says what came in.');
                        }

                        $card.trigger('tssg:move-result', [d]);
                    })
                    .fail(function (res, status, xhr) {
                        held.busy     = false;
                        held.bringing = false;
                        progress($card, '');
                        $card.find('[data-move-check]').prop('disabled', false);
                        gate($card);
                        feedback($card.find('[data-move-card-feedback]'), failed(res, res ? 'The file could not be read.' : refused(xhr)));
                    });
            })();
        }

        // After a run: where the card stands now, and the checklist's
        // ticks, each from what Works holds. A row's tick is also its
        // words, for a reader who does not see the mark, and a row a
        // card says is open for a reason has that line under it.
        function standing($card, d) {
            var $line = $card.find('[data-move-standing]');

            $line.attr('data-stands', d.standing || '');
            paint($card);

            if (!d.checks) return;

            var done = 0;
            $.each(d.checks, function (i, row) {
                var $row = $('[data-move-check-row="' + row.key + '"]');

                $row.toggleClass('is-complete', !!row.complete)
                    .find('.screen-reader-text').text(row.complete ? 'Done' : 'Not done yet');
                $row.find('[data-move-check-note]').text(row.note || '').prop('hidden', !row.note);
                if (row.complete) done++;
            });
            $('[data-move-checklist-count]').text(done + ' of ' + d.checks.length);
        }

        // -- Leaving the page

        // A run is driven from this page, a chunk a request, so
        // leaving while a file is being imported stops it part-way.
        // What came in stays and the file is still in its section,
        // but the person is told before they go. A file that only
        // waits is not worth a prompt: it is here on the next visit.
        $(window).on('beforeunload', function () {
            var importing = $('[data-move-card]').filter(function () {
                var held = $(this).data('move');

                return held && held.busy && held.bringing;
            }).length;

            if (importing) return 'A file is still being imported.';
        });

        // -- Events

        $roots.each(function () {
            var $root  = $(this);
            var staged = [];

            // The files of an earlier visit, each back where it was:
            // in its section, or under the zone with its question.
            // Nothing is removed in the placing: where two wait for
            // one section the older takes it and the other its turn.
            try {
                staged = JSON.parse($root.attr('data-move-staged') || '[]') || [];
            } catch (e) {
                staged = [];
            }
            $.each(staged, function (i, file) {
                place(file, $root);
            });
            lead($root);

            $root.on('change', '[data-move-files]', function () {
                if (this.files && this.files.length) {
                    stageAll(this.files, $root);
                }
                this.value = '';
            });

            // The way down to a section from a tile. The section is
            // brought under the page's header, and its first button
            // takes the focus, so the keyboard lands where the eye
            // does. The focus is told not to scroll: it would jump
            // to the button and cut the section's own arrival short.
            $root.on('click', '[data-move-tile-go]', function (e) {
                var $card = $($(this).attr('href'));
                var button;
                if (!$card.length) return;

                e.preventDefault();
                unfold($card);
                button = $card.find('[data-move-check]:visible, [data-move-choose]:visible').get(0);
                $card[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                if (button) button.focus({ preventScroll: true });
            });

            // The X on a tile: in a section it takes that section's
            // file away, under the zone whatever holds the file.
            $root.on('click', '[data-move-tile-remove]', function () {
                var $tile = $(this).closest('[data-move-tile]');
                var $card = $tile.closest('[data-move-card]');

                if ($card.length) {
                    remove($card);
                    return;
                }

                discard($root, $tile.attr('data-key'));
            });

            $root.on('click', '[data-move-next-go]', function () {
                swap($(this).closest('[data-move-card]'));
            });

            $root.on('click', '[data-move-choose]', function () {
                $('#' + $(this).attr('data-target')).trigger('click');
            });

            $root.on('change', '[data-move-file]', function () {
                var $card = $(this).closest('[data-move-card]');
                if (this.files && this.files[0]) {
                    stage(this.files[0], $card.attr('data-move-card'), $root, $card);
                }
                this.value = '';
            });

            $root.on('click', '[data-move-check]', function () {
                run($(this).closest('[data-move-card]'), true);
            });

            // A card that is no list writes through its own action:
            // its file has then been used, and the server's line
            // leads again.
            $root.on('tssg:move-standing', '[data-move-card]', function (e, d) {
                var $card = $(this);
                var held  = $card.data('move');

                if (held) {
                    held.brought = true;
                    tell($card, 'done', 'Used. ' + held.label + ' shows the result.');
                }
                standing($card, d || {});
            });

            // An action of a card's own that writes nothing of its
            // file (Books' These are Works' own) repaints the standing
            // line and the checklist alone: a file on the card stays
            // as it was.
            $root.on('tssg:move-checks', '[data-move-card]', function (e, d) {
                standing($(this), d || {});
            });

            $root.on('click', '[data-move-bring]', function () {
                run($(this).closest('[data-move-card]'), false);
            });

            // A control that only settles a row (a card's own hidden
            // outcome, kept from two answers) is heard as an answer is.
            $root.on('change', '[data-move-required], [data-move-key], [data-move-settles]', function () {
                if ($(this).is('[data-move-settles]')) recount($(this));
                gate($(this).closest('[data-move-card]'));
            });

            $root.on('click', '[data-move-to]', function () {
                var $card = $(this).closest('[data-move-card]');
                var held  = $card.data('move');

                if (held && held.token) moveTo($card, held.token, $(this).attr('data-move-to'), $root, $(this));
            });

            $root.on('click', '[data-move-ask-move]', function () {
                var $form = $(this).closest('[data-move-ask]');
                var held  = $form.data('ask');

                if (held && held.token) moveTo($form, held.token, $(this).attr('data-move-ask-move'), $root, $(this));
            });

            $root.on('change', '[data-move-ask-list]', function () {
                var $form = $(this).closest('[data-move-ask]');
                var held  = $form.data('ask');

                // Another list is another set of fields: a reading
                // made for the first no longer says anything here.
                if (held && held.staged) delete held.staged.read;

                $form.find('[data-move-ask-columns]').prop('hidden', true);
                reads($form);
                confirming($form, '');
                $form.trigger('tssg:move-ask-list');
            });

            $root.on('change', '[data-move-column-field]', function () {
                confirming($(this).closest('[data-move-ask]'), '');
            });

            $root.on('tssg:move-read', '[data-move-ask]', function (e, staged, action) {
                var $form = $(this);
                var held  = $form.data('ask');
                if (!held || !staged) return;

                held.staged = staged;
                $form.find('[data-move-ask-list]').val(staged.list || '');
                reads($form);
                columns($form);
                confirming($form, staged.read && staged.read.complete ? action : '');
            });

            $root.on('click', '[data-move-ask-save]', function () {
                assign($(this).closest('[data-move-ask]'), $root);
            });

            $root.on('click', '[data-move-ask-drop]', function () {
                unask($(this).closest('[data-move-ask]'));
            });
        });
    });
})(jQuery, window);

// assets/js/admin/recipients.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGRecipients -- several people in one field, each a chip
 * (x-tssg.recipients).
 *
 * The hidden field is the value: JSON, a list of {name, address}.
 * Every add and every removal writes it and fires its change, so a
 * page saves it as it saves any field. The chips are drawn from it.
 *
 * Handles:
 *   - Starting the combobox the people are found on, with the create
 *     row that takes an address typed whole.
 *   - A pick from the list, which becomes a chip and leaves the box
 *     empty for the next.
 *   - A search action that answers a list of {name, address, kind,
 *     label}, bare or under people, mapped to the combobox's rows
 *     (tssg:searchable-answer). label is the row's whole line.
 *   - An address typed whole, taken by Enter, a comma, a semicolon or
 *     leaving the box, with or without a name ("Name <address>"),
 *     unless the field takes none (data-recipients-typed="false").
 *   - Several pasted at once, each taken; what is not an address is
 *     left in the box to search with.
 *   - One address once: a second add of it shows the chip it has.
 *   - Removing a chip by its button, or by Backspace and Delete on
 *     it; Backspace in an empty box steps onto the last chip, and
 *     the arrows walk the chips.
 *   - Escape with the list open closes the list and nothing around
 *     the field: the key is marked on the overlay stack before the
 *     combobox closes its list.
 *   - A field put on the page later: a sheet's filled body is
 *     started by itself, anything else through init().
 *
 * Public API (window.TSSGRecipients):
 *   init(root)               Start every field in root, or root itself;
 *                            the whole page without one
 *   get(el)                  The list of the field el is, is in or holds
 *   set(el, list, announce)  Replace the list. Quiet unless announce is
 *                            true: a script that sets what the server
 *                            already holds saves nothing
 *
 * Requires:
 *   jquery
 *   tssg-searchable-select  (window.TSSGSearchable)
 *   tssg-modal-swipe        (window.TSSGOverlayStack), where loaded
 */

(function (window, $) {
    'use strict';

    var ROOT   = '[data-recipients]';
    var SEARCH = '[data-recipients-search]';
    var VALUE  = '[data-recipients-value]';
    var CHIP   = '[data-recipients-chip]';
    var REMOVE = '[data-recipients-remove]';

    // An address typed whole: a mailbox, an at sign, a domain of two
    // parts or more. Loose on purpose. It decides when typing has
    // finished, not whether the address exists.
    var WHOLE = /^[^\s<>()\[\],;:"@]+@(?:[^\s<>()\[\],;:"@.]+\.)+[^\s<>()\[\],;:"@.]{2,}$/;

    var AGAIN_MS = 900;

    // -- Reading people

    /**
     * One person from typed words: a bare address, or a name with
     * its address in angle brackets. Null for anything else.
     *
     * @param  {string} text
     * @returns {{name: string, address: string}|null}
     */
    function personFrom(text) {
        var raw     = String(text || '').trim();
        var angled  = raw.match(/^(.*)<([^<>]*)>$/);
        var address = (angled ? angled[2] : raw).trim();

        if (!WHOLE.test(address)) return null;

        var name = angled ? angled[1].trim().replace(/^"([\s\S]*)"$/, '$1').trim() : '';

        return { name: name, address: address };
    }

    /**
     * Split pasted words into their parts: at a comma, a semicolon
     * or a line end, except inside quotes or angle brackets, where
     * a comma belongs to a name.
     *
     * @param  {string} text
     * @returns {string[]}
     */
    function partsOf(text) {
        var parts   = [];
        var current = '';
        var quoted  = false;
        var angled  = false;

        String(text || '').split('').forEach(function (ch) {
            if (ch === '"') quoted = !quoted;
            if (!quoted && ch === '<') angled = true;
            if (!quoted && ch === '>') angled = false;

            if (!quoted && !angled && /[,;\r\n]/.test(ch)) {
                parts.push(current);
                current = '';
                return;
            }

            current += ch;
        });

        parts.push(current);

        return parts.map(function (part) { return part.trim(); }).filter(Boolean);
    }

    /**
     * The list a value means: only entries with an address, each a
     * plain {name, address}.
     *
     * @param  {*} value  A list, or its JSON
     * @returns {Array<{name: string, address: string}>}
     */
    function listOf(value) {
        var list = value;

        if (typeof list === 'string') {
            try {
                list = JSON.parse(list || '[]');
            } catch (e) {
                list = [];
            }
        }

        if (!Array.isArray(list)) return [];

        return list.reduce(function (people, entry) {
            var address = entry && entry.address ? String(entry.address).trim() : '';

            if (address !== '') {
                people.push({ name: entry.name ? String(entry.name).trim() : '', address: address });
            }

            return people;
        }, []);
    }

    function keyOf(address) {
        return String(address || '').toLowerCase();
    }

    function shownAs(person) {
        return person.name || person.address;
    }

    // -- One field

    function start($root) {
        if ($root.data('tssgRecipients')) return $root.data('tssgRecipients');

        var $select = $root.find(SEARCH).first();
        var $hidden = $root.find(VALUE).first();
        var $chips  = $root.find('[data-recipients-chips]').first();

        if (!$select.length || !$hidden.length || !$chips.length) return null;

        var people = listOf($hidden.val());
        var picked = false;

        // A field that takes no typed address (data-recipients-typed,
        // x-tssg.recipients :typed="false") offers no create row and
        // takes only what the search answers.
        var typed = String($root.attr('data-recipients-typed') || '') !== 'false';

        // The combobox is started here, not by its own page-load pass,
        // so the shape of a whole address is written in one place.
        $select.data('add-new', typed ? [{ label: 'Add %s', event: 'typed', typed: true, pattern: WHOLE.source }] : []);
        window.TSSGSearchable.init($select);

        var $wrap  = $root.find('.searchable-wrap').first();
        var $input = $wrap.find('.searchable-input');
        var $list  = $wrap.find('.searchable-list');

        function isOff() {
            return $select.prop('disabled');
        }

        function chipFor(person) {
            var $chip = $('<span class="tssg-recipients__chip" data-recipients-chip></span>')
                .attr('data-address', person.address)
                .attr('title', person.name ? person.name + ' <' + person.address + '>' : person.address)
                .append($('<span class="tssg-recipients__who"></span>').text(shownAs(person)));

            if (!isOff()) {
                $chip.append(
                    $('<button type="button" class="tssg-recipients__remove" data-recipients-remove></button>')
                        .attr('aria-label', 'Remove ' + shownAs(person))
                        .append('<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>')
                );
            }

            return $chip;
        }

        function chipOf(address) {
            return $chips.children(CHIP).filter(function () {
                return keyOf($(this).attr('data-address')) === keyOf(address);
            }).first();
        }

        function draw() {
            $chips.empty();
            people.forEach(function (person) { $chips.append(chipFor(person)); });
            $root.toggleClass('is-disabled', isOff());
        }

        // The field's change is what a page saves on. A quiet write
        // moves the save's own baseline with it, so the next change a
        // person makes is compared with what the field holds now.
        function write(announce) {
            var json = JSON.stringify(people);

            $hidden.val(json);

            if (announce) {
                $hidden.trigger('change');
            } else {
                $hidden.data('original-value', json);
            }
        }

        function add(person) {
            var $had = chipOf(person.address);

            if ($had.length) {
                $had.addClass('is-again');
                window.setTimeout(function () { $had.removeClass('is-again'); }, AGAIN_MS);
                return false;
            }

            people.push({ name: person.name || '', address: person.address });
            $chips.append(chipFor(person));

            return true;
        }

        function addAll(list) {
            var added = list.filter(add).length;

            if (added) write(true);
        }

        function remove(address) {
            var before = people.length;

            people = people.filter(function (person) { return keyOf(person.address) !== keyOf(address); });
            chipOf(address).remove();

            if (people.length !== before) write(true);
        }

        // Empty the box for the next person. The combobox shows what
        // its select holds, which is nobody again.
        function clearBox() {
            $select.val('');
            window.TSSGSearchable.refresh($select);
        }

        function takeTyped() {
            var person = typed ? personFrom($input.val()) : null;

            if (!person) return false;

            addAll([person]);
            clearBox();

            return true;
        }

        // -- The combobox's own events

        // A pick. The combobox finishes its own work on the select
        // after this handler returns, so the box is emptied a turn
        // later; until then the key that picked is not also read as
        // typing.
        $select.on('change', function () {
            var address = String($select.val() || '');
            if (address === '') return;

            var remote = $select.find('option:selected').data('remote') || {};

            picked = true;
            addAll([{ name: remote.name || '', address: remote.address || address }]);

            window.setTimeout(function () {
                picked = false;
                clearBox();
            }, 0);
        });

        // The create row: the address typed whole.
        $select.on('tssg:searchable-add-new', function (e, data) {
            var person = typed ? personFrom(data && data.term) : null;

            if (person) addAll([person]);

            clearBox();
            $input.trigger('focus');
        });

        // The search's answer, in the shape the combobox lists. An
        // answer already in that shape is left as it came.
        $select.on('tssg:searchable-answer', function (e, answer) {
            var data = answer.data;
            var list = Array.isArray(data) ? data : (data && data.people);

            if (!Array.isArray(list)) return;

            answer.options = list.reduce(function (options, entry) {
                var person = listOf([entry])[0];

                if (person) {
                    options.push({
                        value:   person.address,
                        label:   entry.label || (person.name ? person.name + ' <' + person.address + '>' : person.address),
                        name:    person.name,
                        address: person.address,
                        kind:    entry.kind || '',
                    });
                }

                return options;
            }, []);
        });

        // -- Typing

        $input.on('keydown', function (e) {
            if (e.originalEvent && e.originalEvent.isComposing) return;

            if (e.key === 'Enter' || e.key === ',' || e.key === ';') {
                if (picked) return;
                if (takeTyped()) e.preventDefault();
                return;
            }

            if ((e.key === 'Backspace' || e.key === 'ArrowLeft') && $input.val() === '') {
                var $last = $chips.find(REMOVE).last();

                if ($last.length) {
                    e.preventDefault();
                    $last.trigger('focus');
                }
            }
        });

        // Leaving the box with an address typed whole takes it. Focus
        // that only moved into the list has not left.
        $input.on('focusout', function (e) {
            if (e.relatedTarget && $.contains($wrap[0], e.relatedTarget)) return;

            takeTyped();
        });

        // Several at once, or one with its name: each is taken, and
        // what is not an address stays in the box to search with. A
        // lone address or a name is an ordinary paste.
        $input.on('paste', function (e) {
            if (!typed) return;

            var clip = (e.originalEvent && e.originalEvent.clipboardData) || window.clipboardData;
            var text = clip ? clip.getData('text') : '';
            var rest = [];
            var took = [];

            partsOf(text).forEach(function (part) {
                var person = personFrom(part);

                if (person) {
                    took.push(person);
                } else {
                    rest.push(part);
                }
            });

            if (!took.length) return;
            if (took.length === 1 && !rest.length && !took[0].name) return;

            e.preventDefault();
            addAll(took);

            if (rest.length) {
                $input.val(rest.join(', ')).trigger('input');
            } else {
                clearBox();
            }
        });

        // -- Chips

        function focusBeside($chip) {
            var $next = $chip.next(CHIP).find(REMOVE);
            var $prev = $chip.prev(CHIP).find(REMOVE);

            return $next.length ? $next : ($prev.length ? $prev : $input);
        }

        // A click made from the keyboard keeps the focus in the field;
        // one made by a pointer leaves it be, so a phone's keyboard
        // does not rise for a removal.
        $chips.on('click', REMOVE, function (e) {
            var $chip   = $(this).closest(CHIP);
            var $beside = e.detail === 0 ? focusBeside($chip) : null;

            remove($chip.attr('data-address'));

            if ($beside) $beside.trigger('focus');
        });

        $chips.on('keydown', REMOVE, function (e) {
            var $chip = $(this).closest(CHIP);

            if (e.key === 'Backspace' || e.key === 'Delete') {
                e.preventDefault();

                var $beside = focusBeside($chip);

                remove($chip.attr('data-address'));
                $beside.trigger('focus');
                return;
            }

            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                $chip.prev(CHIP).find(REMOVE).trigger('focus');
            }

            if (e.key === 'ArrowRight') {
                e.preventDefault();

                var $next = $chip.next(CHIP).find(REMOVE);

                ($next.length ? $next : $input).trigger('focus');
            }
        });

        // The whole box is the field: a press on its empty part, or
        // on the label, lands in the box.
        $root.on('mousedown', '[data-recipients-box]', function (e) {
            if (e.target !== this && e.target !== $chips[0]) return;

            e.preventDefault();
            $input.trigger('focus');
        });

        $root.on('click', '[data-recipients-label]', function () {
            $input.trigger('focus');
        });

        // Escape with the list open is the list's. It is marked on the
        // way down, before the combobox closes the list, so a sheet or
        // a modal around the field does not close on the same press.
        $root[0].addEventListener('keydown', function (e) {
            var stack = window.TSSGOverlayStack;

            if (e.key === 'Escape' && stack && $list.is(':visible')) stack.markEscapeHandled(e);
        }, true);

        draw();

        var instance = {
            get: function () {
                return listOf(people);
            },
            set: function (list, announce) {
                people = [];
                listOf(list).forEach(function (person) {
                    if (!people.some(function (had) { return keyOf(had.address) === keyOf(person.address); })) {
                        people.push(person);
                    }
                });

                draw();
                write(announce === true);
            },
        };

        $root.data('tssgRecipients', instance);

        return instance;
    }

    // -- Public API

    function rootOf(el) {
        var $el   = $(el);
        var $root = $el.closest(ROOT);

        return $root.length ? $root : $el.find(ROOT).first();
    }

    function init(root) {
        var $scope = $(!root || root === document ? document.body : root);

        $scope.find(ROOT).addBack(ROOT).each(function () {
            start($(this));
        });
    }

    function get(el) {
        var $root    = rootOf(el);
        var instance = $root.data('tssgRecipients');

        return instance ? instance.get() : listOf($root.find(VALUE).first().val());
    }

    function set(el, list, announce) {
        var $root    = rootOf(el);
        var instance = $root.length ? start($root) : null;

        if (instance) instance.set(list, announce);
    }

    window.TSSGRecipients = { init: init, get: get, set: set };

    // A sheet's body fetched on demand starts its own fields.
    $(document).on('tssg:sheet:filled', function (e, body) {
        init(body || e.target);
    });

    $(function () {
        init();
    });

}(window, jQuery));

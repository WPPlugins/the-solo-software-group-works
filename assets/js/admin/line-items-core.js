// assets/js/admin/line-items-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGLineItems - shared line item lifecycle for ordered-child sections.
 *
 * init(sectionSelector) reads config from data attributes on the
 * section wrapper and wires: TSSGSave autosave, add, delete-with-undo,
 * collapse/expand (the row's toggle carries aria-expanded), qty*rate
 * toggle, reorder (HTML5 drag, touch drag, and Alt with Up or Down on
 * a focused handle), amount preview, title preview, and the Item
 * field of a row that has one.
 *
 * The Item field (.tssg-li-item-select) is a searchable select over
 * a catalog, with no data-li-field: it is not an autosave field.
 * Picking an item or clearing it posts the section's action with
 * action_type apply_item and library_item_id; its Add New row posts
 * save_as_item. Both wait for the saves in flight, and the server
 * answers the row drawn again (html), which replaces the row, so the
 * page shows what the line now holds without this file knowing which
 * fields an item fills. The row then reports itself saved
 * (tssg:field-saved on its title), so totals, panels and the
 * document's own script react as they do to any line save.
 *
 * Section data attributes:
 *   data-ajax-action      WP AJAX action name
 *   data-parent-id        Parent record id
 *   data-parent-id-name   POST key for parent id
 *   data-child-id-name    POST key for child id
 *   data-new-label        Default label for empty items
 *
 * Also exposes bindDragDrop(container, opts) for sections that need
 * reordering without the full line-item lifecycle. A handle reaches
 * the keyboard path only where its template makes it a tab stop.
 *
 * Fires on the section, bubbling to document: tssg:li-saved,
 * tssg:li-added, tssg:li-deleted (once the server confirms),
 * tssg:li-restored (a delete undone), tssg:li-reordered and
 * tssg:li-redrawn (a row replaced after its item changed); on document,
 * tssg:line-item-changed whenever the rows' amounts may have moved.
 *
 * Requires: jQuery, TSSGAjax, TSSGSave, TSSGFormat, TSSGUndo;
 *           TSSGSearchable and TSSGToast where a row has an Item field
 */

(function ($, window) {
    'use strict';

    var ROW_SEL = '.tssg-line-item';

    // -- Public API

    window.TSSGLineItems = {
        init:         init,
        bindDragDrop: bindDragDrop,
    };

    // Re-render line-item amount previews when the document currency
    // changes. The amount/rate inputs are [data-format="currency"] and
    // reformat via the global currency refresh; the collapsed preview
    // spans are plain text, so they need this explicit pass.
    $(document).on('tssg:currency-changed.tssglineitems', function () {
        $(ROW_SEL).each(function () {
            var amt = window.TSSGFormat.parseCurrency(
                $(this).find('.tssg-li-amount').val()
            );
            $(this).find('.tssg-line-item__amount-preview')
                   .text(window.TSSGFormat.fmtCurrency(amt));
        });
    });

    /**
     * Count a line write with the page's saves (TSSGSave.track), so a
     * page that is left waits for an add, a delete, its undo or a
     * reorder the way it waits for a field. Returns the request.
     */
    function counted(request) {
        return window.TSSGSave && typeof window.TSSGSave.track === 'function'
            ? window.TSSGSave.track(request)
            : request;
    }

    // -- Init: the full lifecycle of a line item section

    function init(sectionSelector) {
        var $section = $(sectionSelector);
        if (!$section.length) return;

        var config = {
            ajaxAction:    $section.data('ajax-action'),
            parentId:      $section.data('parent-id'),
            parentIdName:  $section.data('parent-id-name'),
            childIdName:   $section.data('child-id-name') || 'item_id',
            newLabel:      $section.data('new-label') || 'New Item',
        };

        var $list  = $section.find('.tssg-line-items-list').first();
        var $empty = $section.find('.tssg-empty-state').first();

        // -- Autosave via TSSGSave

        // One save at a time, on the turn the document's own fields
        // share: each answers with the document's totals, worked out
        // from the lines and the document as that request found
        // them, so two overlapping saves could leave the totals of
        // the one that read first.
        if (window.TSSGSave) {
            TSSGSave.bindSaveListeners({
                selector:   sectionSelector + ' [data-li-field]',
                ajaxAction: config.ajaxAction,
                serial:     'record',

                buildPayload: function ($field) {
                    var payload = {
                        action_type: 'save',
                        field:       $field.data('li-field'),
                        value:       TSSGSave.getFieldValue($field),
                    };
                    payload[config.childIdName] = $field.data('item-id');
                    return payload;
                },

                getFieldKey: function ($field) {
                    return $field.data('li-field');
                },
            });
        }

        // -- Post-save UI updates

        $(document).on('tssg:field-saved', function (e, detail) {
            if (!detail || !detail.$field) return;

            var $field = detail.$field;
            if (!$field.data('li-field')) return;
            if (!$field.closest(sectionSelector).length) return;

            var field = $field.data('li-field');
            var $row  = $field.closest(ROW_SEL);
            var data  = detail.responseData || {};

            if (field === 'title') {
                $row.find('.tssg-line-item__title-preview')
                    .text($field.val() || config.newLabel);
            }

            if (field === 'amount' || field === 'quantity' || field === 'rate') {
                if (data.amount !== undefined) {
                    updateAmountPreview($row, data.amount);
                }
            }

            $section.trigger('tssg:li-saved', [detail, $row, data]);
        });

        // -- Add (server returns rendered HTML)

        $section.on('click', '.tssg-btn-add-line-item', function () {
            var $btn = $(this);

            var payload = { action_type: 'add' };
            payload[config.parentIdName] = config.parentId;

            window.TSSGAjax.withBusy($btn, $btn.html(), function () {
                return counted(window.TSSGAjax.post(config.ajaxAction, payload))
                    .done(function (d) {
                        var $newRow = $(d.html);
                        $list.append($newRow);
                        $empty.hide();
                        $newRow.find('.tssg-line-item__body').removeClass('is-collapsed');
                        syncToggle($newRow);
                        initItemField($newRow);
                        $newRow.find('[data-li-field="title"]').focus();
                        $section.trigger('tssg:li-added', [d, $newRow]);
                    });
            });
        });

        // -- The Item field: pick, clear, save the line as an item

        $list.on('change', '.tssg-li-item-select', function () {
            var $select = $(this);
            var chosen  = $select.val() || '';

            // The select fires change again when the page puts its
            // value back after a refusal; that is not a pick.
            if (chosen === String($select.data('picked') || '')) return;

            itemRoute($select, { action_type: 'apply_item', library_item_id: chosen || 0 });
        });

        $list.on('tssg:searchable-add-new', '.tssg-li-item-select', function (e, detail) {
            if (!detail || detail.key !== 'save-as-item') return;

            itemRoute($(this), { action_type: 'save_as_item' });
        });

        /**
         * Post one of the Item field's routes for a row once the
         * page's saves have landed, so the server fills, or reads,
         * the line as the person left it. The answer redraws the
         * row; a refusal puts the field back on what the line names.
         */
        function itemRoute($select, payload) {
            var $row = $select.closest(ROW_SEL);
            payload[config.childIdName] = $row.data('item-id');

            var send = function () {
                return counted(window.TSSGAjax.post(config.ajaxAction, payload))
                    .done(function (d) {
                        var $redrawn = redrawRow($row, d);
                        if (window.TSSGToast && d.message) window.TSSGToast.show({ message: d.message });
                        $section.trigger('tssg:li-redrawn', [d, $redrawn]);
                    })
                    .fail(function () {
                        $select.val(String($select.data('picked') || ''));
                        if (window.TSSGSearchable) window.TSSGSearchable.refresh($select);
                    });
            };

            if (window.TSSGSave && typeof window.TSSGSave.whenIdle === 'function') {
                window.TSSGSave.whenIdle().then(send);
            } else {
                send();
            }
        }

        $list.find(ROW_SEL).each(function () { rememberPicked($(this)); });

        // -- Delete with undo

        $list.on('click', '.tssg-line-item__delete', function (e) {
            e.stopPropagation();

            var $row   = $(this).closest(ROW_SEL);
            var itemId = $row.data('item-id');
            if (!itemId) return;

            window.TSSGUndo.run({
                $nodes:  $row,
                message: function (d) {
                    return (d.title_preview || config.newLabel) + ' removed';
                },
                remove: function () {
                    var payload = { action_type: 'delete' };
                    payload[config.childIdName] = itemId;
                    return counted(window.TSSGAjax.post(config.ajaxAction, payload, { silentFail: true }));
                },
                resolveNodes: function (d) {
                    $section.trigger('tssg:li-deleted', [d, $row]);
                    return $row;
                },
                restore: function () {
                    var payload = { action_type: 'undo_delete' };
                    payload[config.childIdName] = itemId;
                    return counted(window.TSSGAjax.post(config.ajaxAction, payload, {
                        errorFallback: 'Could not restore item.',
                    }));
                },
                onRemoved: function () {
                    if (!$list.find(ROW_SEL).length) $empty.show();
                    $(document).trigger('tssg:line-item-changed');
                },
                onRestored: function () {
                    $empty.hide();
                    // The server settled the parent again (its totals, a
                    // sent proposal's revision), so panels that show the
                    // parent's figures redraw on this.
                    $section.trigger('tssg:li-restored', [$row]);
                    $(document).trigger('tssg:line-item-changed');
                },
            });
        });

        // -- Collapse / expand

        $list.find(ROW_SEL).each(function () { syncToggle($(this)); });

        $list.on('click', '.tssg-line-item__header', function (e) {
            if ($(e.target).closest('button, input, label, a').length) return;

            var $body = $(this).siblings('.tssg-line-item__body');
            $body.toggleClass('is-collapsed');

            var $chevron = $(this).find('.tssg-line-item__toggle .dashicons');
            $chevron.toggleClass('dashicons-arrow-down-alt2 dashicons-arrow-up-alt2');

            syncToggle($(this).closest(ROW_SEL));
        });

        $list.on('click', '.tssg-line-item__toggle', function (e) {
            e.stopPropagation();
            $(this).closest('.tssg-line-item__header').trigger('click');
        });

        // -- Qty x Rate expand/collapse toggle

        $list.on('click', '.tssg-qty-rate-link', function () {
            var $btn    = $(this);
            var $row    = $btn.closest(ROW_SEL);
            var $fields = $row.find('.tssg-qty-rate-fields');
            var $amount = $row.find('.tssg-li-amount');
            var $icon   = $btn.find('.dashicons');
            var $hidden = $row.find('.tssg-qty-rate-value');
            var expanding = !$fields.hasClass('is-expanded');

            $fields.toggleClass('is-expanded', expanding);
            $icon.toggleClass('dashicons-plus-alt2', !expanding)
                 .toggleClass('dashicons-minus', expanding);
            $amount.prop('readonly', expanding);

            $hidden.val(expanding ? '1' : '0').trigger('change');

            if (expanding) {
                seedQtyRate($row);
            } else {
                // Collapsing keeps the computed amount as the flat
                // amount and clears the inputs that no longer apply.
                // These writes persist: clearing the UI without saving
                // left the row showing blanks while the row still held
                // the old values.
                setAndSave($row.find('.tssg-li-quantity'), '');
                setAndSave($row.find('.tssg-li-rate'), '');
            }
        });

        $list.on('input', '.tssg-li-quantity, .tssg-li-rate', function () {
            computeItemAmount($(this).closest(ROW_SEL));
        });

        // The field carries its currency symbol while typing, so it
        // parses as money, not as a bare number.
        $list.on('input', '.tssg-li-amount', function () {
            var $row = $(this).closest(ROW_SEL);
            updateAmountPreview($row, window.TSSGFormat
                ? window.TSSGFormat.parseCurrency($(this).val())
                : (parseFloat($(this).val()) || 0));
        });

        // -- Drag reorder

        bindDragDrop($list, {
            rowSelector:    ROW_SEL,
            handleSelector: '.tssg-line-item__drag',
            scopeFor:       function () { return $list; },
            onReorder:      function () {
                var ids = [];
                $list.find(ROW_SEL).each(function () {
                    var id = $(this).data('item-id');
                    if (id) ids.push(id);
                });
                if (!ids.length) return;

                var payload = { action_type: 'reorder', sorted_ids: ids };
                payload[config.parentIdName] = config.parentId;

                counted(window.TSSGAjax.post(config.ajaxAction, payload, { silentFail: true }))
                    .done(function (d) {
                        $section.trigger('tssg:li-reordered', [d]);
                    });
            },
        });
    }

    // -- Reorder (HTML5 drag, touch drag and the keyboard)

    /**
     * Wire mouse, touch and keyboard reorder on a list container.
     *
     * @param {jQuery}   $container  Element for event delegation
     * @param {Object}   opts
     * @param {string}   opts.rowSelector     CSS for one row
     * @param {string}   opts.handleSelector  CSS for drag handle
     * @param {Function} opts.scopeFor($row)  Returns the jQuery
     *     list to search for sibling rows
     * @param {Function} opts.onReorder($row) Called after a drop or
     *     a keyboard move
     */
    function bindDragDrop($container, opts) {
        var rowSel  = opts.rowSelector;
        var hSel    = opts.handleSelector;
        var scopeOf = opts.scopeFor;
        var onDrop  = opts.onReorder;

        var dragClass   = rowSel.replace(/\./g, '') + '--dragging';
        var targetClass = rowSel.replace(/\./g, '') + '--drop-target';
        var touchNs     = '.tssgDrag_' + dragClass;

        // -- Mouse: native HTML5 drag

        var mouseSrc = null;

        // The row is what the browser drags, so dragstart and dragend
        // are the row's events, never the handle's: the handle only
        // makes its row draggable while the pointer is on it. Taking
        // the row only as the event's own target keeps a nested list
        // (a survey question's options) from lifting its parent row.
        $container.on('dragstart', rowSel, function (e) {
            if (e.target !== this || this.getAttribute('draggable') !== 'true') return;
            mouseSrc = this;
            mouseSrc.classList.add('tssg-line-item--mouse-source');
            e.originalEvent.dataTransfer.effectAllowed = 'move';

            // Firefox starts no drag that carries no data.
            e.originalEvent.dataTransfer.setData('text/plain', '');
        });

        $container.on('dragover', rowSel, function (e) {
            if (!mouseSrc) return;
            e.preventDefault();
            e.originalEvent.dataTransfer.dropEffect = 'move';
        });

        $container.on('drop', rowSel, function (e) {
            if (!mouseSrc || mouseSrc === this) return;
            e.preventDefault();

            var $target = $(this);
            var $src    = $(mouseSrc);
            var rect    = this.getBoundingClientRect();
            var midY    = rect.top + rect.height / 2;

            if (e.originalEvent.clientY < midY) {
                $src.insertBefore($target);
            } else {
                $src.insertAfter($target);
            }

            onDrop($src);
        });

        // The pointer is seldom back on the handle when a drop ends,
        // so the row stops being draggable here as well, and a press
        // in one of its fields selects text again.
        $container.on('dragend', rowSel, function (e) {
            if (e.target !== this || !mouseSrc) return;
            mouseSrc.classList.remove('tssg-line-item--mouse-source');
            mouseSrc.removeAttribute('draggable');
            mouseSrc = null;
        });

        $container.on('mouseenter', hSel, function () {
            $(this).closest(rowSel).attr('draggable', 'true');
        });

        $container.on('mouseleave', hSel, function () {
            $(this).closest(rowSel).removeAttr('draggable');
        });

        // -- Keyboard: Alt with Up or Down on a focused handle moves its
        // row one place and saves through the same onReorder a drop
        // calls. The neighbour is moved rather than the row, so the
        // handle never leaves the document and keeps its focus for the
        // next press. A lock that keeps a pointer off the handle
        // (pointer-events, edit.css) keeps the keys off it as well.

        $container.on('keydown', hSel, function (e) {
            if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            e.preventDefault();

            if (window.getComputedStyle(this).pointerEvents === 'none') return;

            var $row   = $(this).closest(rowSel);
            var $rows  = scopeOf($row).find(rowSel);
            var index  = $rows.index($row);
            var target = e.key === 'ArrowUp' ? index - 1 : index + 1;

            if (index < 0 || target < 0 || target >= $rows.length) return;

            if (target < index) {
                $rows.eq(target).insertAfter($row);
            } else {
                $rows.eq(target).insertBefore($row);
            }

            onDrop($row);
        });

        // -- Touch: fixed-position clone follows finger.
        // The clone uses inline positioning because the values are
        // touch-coordinate computed at runtime; CSS classes can't
        // express per-finger Y deltas. Single carve-out.

        var touchSrc    = null;
        var touchClone  = null;
        var touchStartY = 0;

        $container.on('touchstart', hSel, function (e) {
            var touch = e.originalEvent.touches[0];
            touchSrc    = $(this).closest(rowSel);
            touchStartY = touch.clientY;

            var rect = touchSrc[0].getBoundingClientRect();
            touchClone = touchSrc.clone()
                .addClass('tssg-drag-clone ' + dragClass)
                .css({
                    top:   rect.top + 'px',
                    left:  rect.left + 'px',
                    width: touchSrc.outerWidth() + 'px',
                })
                .appendTo('body');

            touchSrc.addClass('tssg-line-item--touch-source');
            e.preventDefault();
        });

        $(document).on('touchmove' + touchNs, function (e) {
            if (!touchSrc || !touchClone) return;
            var touch  = e.originalEvent.touches[0];
            var deltaY = touch.clientY - touchStartY;
            touchClone.css('transform', 'translateY(' + deltaY + 'px)');

            var $items = scopeOf(touchSrc).find(rowSel);
            $items.removeClass(targetClass);
            $items.each(function () {
                if (this === touchSrc[0]) return;
                var rect = this.getBoundingClientRect();
                if (touch.clientY >= rect.top && touch.clientY <= rect.bottom) {
                    $(this).addClass(targetClass);
                }
            });
            e.preventDefault();
        });

        $(document).on('touchend' + touchNs, function () {
            if (!touchSrc || !touchClone) return;

            var $scope  = scopeOf(touchSrc);
            var $target = $scope.find('.' + targetClass).first();

            if ($target.length && $target[0] !== touchSrc[0]) {
                var srcRect = touchSrc[0].getBoundingClientRect();
                var tgtRect = $target[0].getBoundingClientRect();
                if (srcRect.top < tgtRect.top) {
                    touchSrc.insertAfter($target);
                } else {
                    touchSrc.insertBefore($target);
                }
                onDrop(touchSrc);
            }

            touchSrc.removeClass('tssg-line-item--touch-source');
            touchClone.remove();
            $scope.find('.' + targetClass).removeClass(targetClass);

            touchSrc   = null;
            touchClone = null;
        });
    }

    // -- Helpers

    /**
     * Write a value into a line-item field and let the standard
     * autosave persist it. Every programmatic write goes through
     * here: setting .val() alone updates the input and leaves the
     * stored row untouched, so the page and the record disagree
     * until something else happens to save that field.
     *
     * Saves via tssg:force-save rather than a change event. Quantity
     * is a number input and rate is a text input, and save-core only
     * saves those on blur or the input debounce -- a change on either
     * is a no-op, so a seeded or cleared value was written to the DOM
     * and never to the row. force-save is the hook save-core exposes
     * for exactly this and fires whatever the input type.
     */
    function setAndSave($field, value) {
        if (!$field.length) return;
        if (String($field.val()) === String(value)) return;
        $field.val(value);
        $(document).trigger('tssg:force-save', [$field]);
    }

    /**
     * Preview the amount from qty x rate. Display only, fired on
     * every keystroke; the server recomputes and returns the
     * authoritative amount when quantity or rate saves.
     */
    function computeItemAmount($row) {
        var qty  = parseFloat($row.find('.tssg-li-quantity').val()) || 0;
        var rate = window.TSSGFormat.parseCurrency($row.find('.tssg-li-rate').val());
        var amt  = Math.round(qty * rate * 100) / 100;

        $row.find('.tssg-li-amount').val(window.TSSGFormat.formatCurrency(amt));
        updateAmountPreview($row, amt);
    }

    /**
     * Opening qty x rate on a row that already has an amount used
     * to recompute immediately from two empty inputs, overwriting
     * the entered amount with zero. Seed instead: one unit at the
     * amount already there, which is what the number meant.
     */
    function seedQtyRate($row) {
        var $qty  = $row.find('.tssg-li-quantity');
        var $rate = $row.find('.tssg-li-rate');

        var hasQty  = String($qty.val()).trim() !== '';
        var hasRate = String($rate.val()).trim() !== '';

        if (!hasQty && !hasRate) {
            var amount = window.TSSGFormat.parseCurrency($row.find('.tssg-li-amount').val());
            if (amount > 0) {
                setAndSave($qty, 1);
                setAndSave($rate, window.TSSGFormat.formatCurrency(amount));
                updateAmountPreview($row, amount);
                return;
            }
        }

        computeItemAmount($row);
    }

    function updateAmountPreview($row, amount) {
        var formatted = window.TSSGFormat.fmtCurrency(parseFloat(amount) || 0);
        $row.find('.tssg-line-item__amount-preview').text(formatted);
        $(document).trigger('tssg:line-item-changed');
    }

    /**
     * Tell a reader whether a row is open: the toggle button carries
     * aria-expanded, kept true wherever the body opens or folds (a
     * click, a new row, a redrawn row), since the chevron is only seen.
     */
    function syncToggle($row) {
        var open = !$row.find('.tssg-line-item__body').hasClass('is-collapsed');
        $row.find('.tssg-line-item__toggle').attr('aria-expanded', open ? 'true' : 'false');
    }

    // -- The Item field's helpers

    /** What the row's Item field holds now, kept so a refused pick can be put back. */
    function rememberPicked($row) {
        var $select = $row.find('.tssg-li-item-select');
        if ($select.length) $select.data('picked', $select.val() || '');
    }

    /** Make a new row's Item field the combobox the page's first rows got on load. */
    function initItemField($row) {
        var $select = $row.find('.tssg-li-item-select');
        if (!$select.length) return;

        if (window.TSSGSearchable) window.TSSGSearchable.init($select);
        rememberPicked($row);
    }

    /**
     * Swap a row for the one the server drew after its item changed,
     * open as the old one was, with its money fields formatted and
     * its preview in the document's currency. The row then reports
     * itself saved through its title, the way a field save does, so
     * everything that follows a line save follows this one.
     */
    function redrawRow($row, d) {
        if (!d || !d.html) return $row;

        var open = !$row.find('.tssg-line-item__body').hasClass('is-collapsed');
        var $new = $(d.html);

        $row.replaceWith($new);

        if (open) {
            $new.find('.tssg-line-item__body').removeClass('is-collapsed');
            $new.find('.tssg-line-item__toggle .dashicons')
                .toggleClass('dashicons-arrow-down-alt2 dashicons-arrow-up-alt2');
        }

        syncToggle($new);

        if (window.TSSGFormat) {
            $new.find('[data-format]').each(function () { window.TSSGFormat.formatField($(this)); });
            updateAmountPreview($new, window.TSSGFormat.parseCurrency($new.find('.tssg-li-amount').val()));
        }

        initItemField($new);

        var $title = $new.find('[data-li-field="title"]');
        $(document).trigger('tssg:field-saved', [{
            field:        'title',
            value:        $title.val(),
            addressId:    null,
            $field:       $title,
            responseData: d,
        }]);

        return $new;
    }

})(jQuery, window);

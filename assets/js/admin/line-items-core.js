// assets/js/admin/line-items-core.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGLineItems - shared line item lifecycle for ordered-child sections.
 *
 * init(sectionSelector) reads config from data attributes on the
 * section wrapper and wires: TSSGSave autosave, add, delete-with-undo,
 * collapse/expand, qty*rate toggle, drag reorder (HTML5 + touch),
 * amount preview, title preview.
 *
 * Section data attributes:
 *   data-ajax-action      WP AJAX action name
 *   data-parent-id        Parent record id
 *   data-parent-id-name   POST key for parent id
 *   data-child-id-name    POST key for child id
 *   data-new-label        Default label for empty items
 *
 * Also exposes bindDragDrop(container, opts) for sections that need
 * drag reordering without the full line-item lifecycle.
 *
 * Requires: jQuery, TSSGAjax, TSSGSave, TSSGFormat, TSSGUndo
 */

(function ($, window) {
    'use strict';

    var ROW_SEL = '.tssg-line-item';

    // ================================================================
    // PUBLIC API
    // ================================================================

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

    // ================================================================
    // INIT (full lifecycle for a line item section)
    // ================================================================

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

        if (window.TSSGSave) {
            TSSGSave.bindSaveListeners({
                selector:   sectionSelector + ' [data-li-field]',
                ajaxAction: config.ajaxAction,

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
                return window.TSSGAjax.post(config.ajaxAction, payload)
                    .done(function (d) {
                        var $newRow = $(d.html);
                        $list.append($newRow);
                        $empty.hide();
                        $newRow.find('.tssg-line-item__body').removeClass('is-collapsed');
                        $newRow.find('[data-li-field="title"]').focus();
                        $section.trigger('tssg:li-added', [d, $newRow]);
                    });
            });
        });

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
                    return window.TSSGAjax.post(config.ajaxAction, payload, { silentFail: true });
                },
                resolveNodes: function (d) {
                    $section.trigger('tssg:li-deleted', [d, $row]);
                    return $row;
                },
                restore: function () {
                    var payload = { action_type: 'undo_delete' };
                    payload[config.childIdName] = itemId;
                    return window.TSSGAjax.post(config.ajaxAction, payload, {
                        errorFallback: 'Could not restore item.',
                    });
                },
                onRemoved: function () {
                    if (!$list.find(ROW_SEL).length) $empty.show();
                    $(document).trigger('tssg:line-item-changed');
                },
                onRestored: function () {
                    $empty.hide();
                    $(document).trigger('tssg:line-item-changed');
                },
            });
        });

        // -- Collapse / expand

        $list.on('click', '.tssg-line-item__header', function (e) {
            if ($(e.target).closest('button, input, label, a').length) return;

            var $body = $(this).siblings('.tssg-line-item__body');
            $body.toggleClass('is-collapsed');

            var $chevron = $(this).find('.tssg-line-item__toggle .dashicons');
            $chevron.toggleClass('dashicons-arrow-down-alt2 dashicons-arrow-up-alt2');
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

                window.TSSGAjax.post(config.ajaxAction, payload, { silentFail: true })
                    .done(function (d) {
                        $section.trigger('tssg:li-reordered', [d]);
                    });
            },
        });
    }

    // ================================================================
    // DRAG-AND-DROP REORDER (HTML5 + touch)
    // ================================================================

    /**
     * Wire mouse + touch drag reorder on a list container.
     *
     * @param {jQuery}   $container  Element for event delegation
     * @param {Object}   opts
     * @param {string}   opts.rowSelector     CSS for one row
     * @param {string}   opts.handleSelector  CSS for drag handle
     * @param {Function} opts.scopeFor($row)  Returns the jQuery
     *     list to search for sibling rows
     * @param {Function} opts.onReorder($row) Called after drop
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

        $container.on('dragstart', hSel, function (e) {
            mouseSrc = $(this).closest(rowSel)[0];
            if (!mouseSrc) return;
            mouseSrc.classList.add('tssg-line-item--mouse-source');
            e.originalEvent.dataTransfer.effectAllowed = 'move';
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

        $container.on('dragend', hSel, function () {
            if (mouseSrc) mouseSrc.classList.remove('tssg-line-item--mouse-source');
            mouseSrc = null;
        });

        $container.on('mouseenter', hSel, function () {
            $(this).closest(rowSel).attr('draggable', 'true');
        });

        $container.on('mouseleave', hSel, function () {
            $(this).closest(rowSel).removeAttr('draggable');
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

    // ================================================================
    // HELPERS
    // ================================================================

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

})(jQuery, window);

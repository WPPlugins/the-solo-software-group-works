// assets/js/admin/add-address.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Address block interactions: collapse, role pills, add links,
 * reset, delete.
 *
 * UI state only -- backend operations go through their handlers.
 *
 * Duplicate address prevention:
 *   When a role is split off primary, the server creates the
 *   new address row immediately and returns its ID. That ID is
 *   stamped onto the injected block so subsequent field
 *   autosaves are pure UPDATEs -- no concurrent INSERT race
 *   from rapid field tabbing.
 *
 *   Fields stay disabled until the server responds. On failure
 *   the block is removed and the pill reverts.
 *
 * Block injection:
 *   New blocks clone the <template> rendered by
 *   add-address-button.blade.php. The template uses the same
 *   address-fields partial as real blocks -- single source of
 *   truth, no HTML in JS. Restored add links clone the link
 *   template from the same blade for the same reason.
 *
 * Empty state:
 *   When the primary address is blank the section renders an
 *   "Add an address" link instead of the form. Clicking it
 *   reveals the primary block and the separate-address links.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal,
 *           tssgCountries (localized).
 */

jQuery(function ($) {
    'use strict';

    var WRAP = '#address-blocks-wrap';

    // -- Collapse toggle

    $(document).on('click', '.address-block__header', function (e) {
        if ($(e.target).closest('.address-block__header-right').length) return;

        var targetId = $(this).data('toggle');
        var $body    = $('#' + targetId);
        if (!$body.length) return;

        $body.toggleClass('is-collapsed');
        $(this).find('.address-block__chevron').toggleClass('is-open');
        $(this).find('.address-block__label')
            .attr('aria-expanded', $body.hasClass('is-collapsed') ? 'false' : 'true');
    });

    // The label is the header's control from a keyboard (role="button"
    // in the block's markup): Enter or Space toggles as a click does.
    $(document).on('keydown', '.address-block__label', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $(this).closest('.address-block__header').trigger('click');
    });

    // -- Reveal the form from the empty-state Add link

    $(document).on('click', '[data-add-primary]', function (e) {
        e.preventDefault();
        $(this).closest('.address-section').removeClass('is-empty');
        $(WRAP).find('[data-is-primary="1"] [data-address-field="street"]')
            .first().focus();
    });

    // -- Role pill toggle

    $(document).on('click', '.role-pill', function (e) {
        e.stopPropagation();

        var $pill    = $(this);
        var role     = $pill.data('role');
        var isActive = $pill.hasClass('is-active');

        if (isActive) {
            splitRoleOff($pill, role);
            return;
        }

        TSSGAjax.confirmThen({
            title:        'Use primary as ' + ucfirst(role) + '?',
            message:      'This will remove the separate ' + role
                         + ' address and use the primary address instead.',
            confirmLabel: 'Yes, use primary',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () { mergeRoleBack($pill, role); });
    });

    /**
     * Split a role off primary. Fields are disabled until the
     * server confirms and returns the new address ID. Once
     * stamped, autosaves route to the correct row.
     */
    function splitRoleOff($pill, role) {
        var label = ucfirst(role);

        $pill.removeClass('is-active')
             .attr('title', 'Return ' + label + ' to this address');

        var $block = injectBlock(role, label);
        setBlockEnabled($block, false);

        $('.add-address-link[data-role="' + role + '"]').remove();
        cleanAddressActions();

        var primaryId = getPrimaryAddressId();
        if (!primaryId || primaryId === 'new') {
            setBlockEnabled($block, true);
            return;
        }

        roleRequest(primaryId, role, false)
            .done(function (data) {
                if (data && data.new_address_id) stampAddressId($block, data.new_address_id);
                setBlockEnabled($block, true);
            })
            .fail(function () {
                $pill.addClass('is-active')
                     .attr('title', 'Split ' + label + ' into a separate address');
                $block.remove();
                restoreAddLink(role, label);
            });
    }

    function mergeRoleBack($pill, role) {
        var label      = ucfirst(role);
        var $roleBlock = findBlockByRole(role);
        var separateId = $roleBlock.length ? $roleBlock.data('address-id') : null;

        if ($roleBlock.length) {
            $roleBlock.fadeOut(180, function () { $(this).remove(); });
            if (separateId && separateId !== 'new') deleteAddress(separateId);
        }

        $pill.addClass('is-active')
             .attr('title', 'Split ' + label + ' into a separate address');

        restoreAddLink(role, label);

        var primaryId = getPrimaryAddressId();
        if (primaryId && primaryId !== 'new') {
            roleRequest(primaryId, role, true)
                .fail(function () {
                    $pill.removeClass('is-active')
                         .attr('title', 'Return ' + label + ' to this address');
                });
        }
    }

    // -- Add address link

    $(document).on('click', '.add-address-link', function (e) {
        e.stopPropagation();

        var $btn  = $(this);
        var role  = $btn.data('role');
        var label = $btn.data('label');

        setPillState(role, false);

        var $block = injectBlock(role, label);
        setBlockEnabled($block, false);
        $btn.remove();
        cleanAddressActions();

        var primaryId = getPrimaryAddressId();
        if (!primaryId || primaryId === 'new') {
            setBlockEnabled($block, true);
            return;
        }

        roleRequest(primaryId, role, false)
            .done(function (data) {
                if (data && data.new_address_id) stampAddressId($block, data.new_address_id);
                setBlockEnabled($block, true);
            })
            .fail(function () {
                setPillState(role, true);
                $block.remove();
                restoreAddLink(role, label);
            });
    });

    // -- Reset (clear) button

    $(document).on('click', '.address-block__reset', function (e) {
        e.stopPropagation();

        var defaultCountry = $(this).data('default-country') || getDefaultCountry();
        var $block         = $(this).closest('.address-block');

        // Clear the visible fields. original-value is synced to the
        // cleared value so a blur fired by this click cannot autosave
        // a stale one; selects fire change for the country/state cascade.
        $block.find('[data-address-field]').each(function () {
            var $f       = $(this);
            var isSelect = ($f.prop('tagName') || '').toLowerCase() === 'select';
            var next     = $f.data('address-field') === 'country' ? defaultCountry : '';

            $f.val(next).data('original-value', next);
            if (isSelect) $f.trigger('change');
        });

        // Collapse street_2 back to toggle.
        $block.find('.address-street2-wrap').removeClass('is-open');

        // One atomic write clears every field plus the verify stamp.
        // Per-field saves here would race and leave stale values behind.
        TSSGAjax.post('tssg_address_clear', {
            parent_class:    getModelClass(),
            parent_id:       getModelId(),
            address_type:    'primary',
            default_country: defaultCountry,
        }, { silentFail: true });
    });

    // -- Trash delete button

    $(document).on('click', '.address-block__delete', function (e) {
        e.stopPropagation();

        var $btn          = $(this);
        var addressId     = $btn.data('address-id');
        var label         = $btn.data('label') || 'this address';
        var rolesToReturn = ($btn.data('role') || '')
            .split(',')
            .map(function (s) { return s.trim(); })
            .filter(Boolean);

        TSSGAjax.confirmThen({
            title:        'Remove address?',
            message:      'Remove "' + label + '"? This cannot be undone.',
            confirmLabel: 'Remove',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () {
            var $block = $btn.closest('.address-block');
            $block.fadeOut(200, function () { $(this).remove(); });

            rolesToReturn.forEach(function (role) {
                setPillState(role, true);
                restoreAddLink(role, ucfirst(role));

                var primaryId = getPrimaryAddressId();
                if (primaryId && primaryId !== 'new') {
                    roleRequest(primaryId, role, true);
                }
            });

            if (addressId && addressId !== 'new') deleteAddress(addressId);
        });
    });

    // -- Street line 2 toggle

    $(document).on('click', '.address-street2-toggle', function (e) {
        e.preventDefault();
        var $wrap = $(this).closest('.address-street2-wrap');
        $wrap.addClass('is-open');
        $wrap.find('input').focus();
    });

    // -- Block injection

    /**
     * Inject a new address block by cloning the server-rendered
     * <template>. Placeholders replaced: __ADDR_ID__, __ROLE__,
     * __LABEL__, __UID__.
     */
    function injectBlock(role, label) {
        var tmpl = document.getElementById('address-block-template');
        if (!tmpl) return $();

        var uid  = 'addr-' + Date.now();
        var html = tmpl.innerHTML
            .replace(/__UID__/g,     TSSGDom.escapeAttr(uid))
            .replace(/__ADDR_ID__/g, 'new')
            .replace(/__ROLE__/g,    TSSGDom.escapeAttr(role))
            .replace(/__LABEL__/g,   TSSGDom.escapeAttr(label));

        var $block = $(html);
        $(WRAP).append($block);

        $(document).trigger('tssg:address-block-added', [$block, getDefaultCountry()]);

        $block[0].scrollIntoView({ behavior: 'smooth', block: 'start' });

        return $block;
    }

    // -- Helpers

    function stampAddressId($block, newId) {
        $block.attr('data-address-id', newId);
        $block.find('[data-address-id]').attr('data-address-id', newId);
        $block.find('.address-block__delete').attr('data-address-id', newId);
    }

    function setBlockEnabled($block, enabled) {
        $block.find('[data-address-field]').prop('disabled', !enabled);
        $block.find('.searchable-input').prop('disabled', !enabled);
        $block.toggleClass('address-block--pending', !enabled);
    }

    function setPillState(role, active) {
        var $pill = $('.role-pill[data-role="' + role + '"]');
        $pill.toggleClass('is-active', active);
        $pill.attr('title', active
            ? 'Split ' + ucfirst(role) + ' into a separate address'
            : 'Return ' + ucfirst(role) + ' to this address');
    }

    function findBlockByRole(role) {
        return $(WRAP).find('.address-block[data-is-primary="0"]').filter(function () {
            return ($(this).data('address-roles') || '')
                .split(',')
                .map(function (s) { return s.trim(); })
                .includes(role);
        });
    }

    /**
     * Restore an add link by cloning the server-rendered link
     * <template>. Placeholders replaced: __ROLE__, __LABEL__,
     * __TEXT__.
     */
    function restoreAddLink(role, label) {
        if ($('.add-address-link[data-role="' + role + '"]').length) return;

        var tmpl = document.getElementById('add-address-link-template');
        if (!tmpl) return;

        var $actions = $('.add-address-actions');
        if (!$actions.length) {
            $actions = $('<div class="add-address-actions"></div>');
            $(WRAP).after($actions);
        }

        var linkText = role === 'billing'  ? 'Use a separate billing address'
                     : role === 'shipping' ? 'Use a separate shipping address'
                     : 'Add ' + label + ' address';

        var html = tmpl.innerHTML
            .replace(/__ROLE__/g,  TSSGDom.escapeAttr(role))
            .replace(/__LABEL__/g, TSSGDom.escapeAttr(label))
            .replace(/__TEXT__/g,  TSSGDom.escapeHtml(linkText));

        $actions.append($(html));
    }

    // -- AJAX wrappers

    /**
     * @param {string|number} addressId
     * @param {string}        role
     * @param {boolean}       assign    true = merge, false = split
     * @returns thenable
     */
    function roleRequest(addressId, role, assign) {
        return TSSGAjax.post('tssg_address_role', {
            model_class: getModelClass(),
            model_id:    getModelId(),
            address_id:  addressId,
            role:        role,
            assign:      assign ? 1 : 0,
        }, { silentFail: true });
    }

    function deleteAddress(addressId) {
        TSSGAjax.post('tssg_address_delete', {
            model_class: getModelClass(),
            model_id:    getModelId(),
            address_id:  addressId,
        }, { silentFail: true });
    }

    function cleanAddressActions() {
        var $a = $('.add-address-actions');
        if ($a.length && !$a.find('.add-address-link').length) $a.remove();
    }

    function getPrimaryAddressId() {
        return $(WRAP).find('[data-is-primary="1"]').first().data('address-id');
    }

    function getDefaultCountry() {
        return $(WRAP).find('[data-default-country]').first().data('default-country') || 'US';
    }

    function getModelId() {
        return $('#model-id').val() || $('[data-model-id]').first().data('model-id');
    }

    function getModelClass() {
        return $('#model-class').val() || $('[data-model-class]').first().data('model-class');
    }

    function ucfirst(str) {
        return str.charAt(0).toUpperCase() + str.slice(1);
    }
});

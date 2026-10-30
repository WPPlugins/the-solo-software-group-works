// assets/js/admin/address-validation.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Address field validators and country/state cascade.
 *
 * Validation rules and the country/state field swap. Searchable
 * select enhancement is handled by searchable-select.js
 * (TSSGSearchable).
 *
 * Load order:
 *   tssg-validation          (window.TSSGValidation)
 *   tssg-dom-core            (window.TSSGDom)
 *   tssg-searchable-select   (window.TSSGSearchable)
 *   tssg-save-core           (window.TSSGSave)
 *   tssg-address-validation  <- this file
 *   tssg-address-save
 *
 * Validators registered by data-address-field value:
 *   country, state, street, city, zip
 *
 * Country/state cascade:
 *   .address-block__fields holds data-states (all countries
 *   nested as JSON) and data-default-country. When country
 *   changes the state field is repopulated from that JSON.
 *   Countries with no states entry swap the select for a
 *   free-text input. No AJAX -- all data is on the page.
 *
 * Searchable init:
 *   TSSGSearchable wraps <select> in a .searchable-wrap div.
 *   Show/hide targets .searchable-wrap when present, not the
 *   native select, otherwise the wrapper's fake input stays
 *   visible in text mode.
 */

// Validators

TSSGValidation.register('country', function (value) {
    if (!value) return TSSGValidation.pass();
    if (value.length !== 2) {
        return TSSGValidation.fail('Please select a valid country from the list.');
    }
    return TSSGValidation.pass();
});

TSSGValidation.register('state', function (value) {
    if (!value) return TSSGValidation.pass();
    if (value.length > 100) {
        return TSSGValidation.fail('State / Province may not exceed 100 characters.');
    }
    return TSSGValidation.pass();
});

TSSGValidation.register('street', function (value) {
    if (!value) return TSSGValidation.pass();
    if (value.length > 255) {
        return TSSGValidation.fail('Street address may not exceed 255 characters.');
    }
    return TSSGValidation.pass();
});

TSSGValidation.register('city', function (value) {
    if (!value) return TSSGValidation.pass();
    if (value.length > 100) {
        return TSSGValidation.fail('City may not exceed 100 characters.');
    }
    return TSSGValidation.pass();
});

TSSGValidation.register('zip', function (value) {
    if (!value) return TSSGValidation.pass();
    if (value.length > 20) {
        return TSSGValidation.fail('Postal code may not exceed 20 characters.');
    }
    if (/^\d{4,}$/.test(value) && !/^\d{5}(-\d{4})?$/.test(value)) {
        return TSSGValidation.warn("Postal code doesn't look like a US ZIP -- it will be saved anyway.");
    }
    return TSSGValidation.pass();
});

// Country/state cascade

jQuery(function ($) {

    function searchableInit($select) {
        if (window.TSSGSearchable) TSSGSearchable.init($select);
    }

    /**
     * Return the element to show/hide for a select field.
     * Targets .searchable-wrap when TSSGSearchable has wrapped
     * the native select; falls back to the select itself.
     */
    function selectOrWrap($select) {
        var $wrap = $select.closest('.searchable-wrap');
        return $wrap.length ? $wrap : $select;
    }

    /**
     * Repopulate the state field when country changes.
     *
     * @param {jQuery}  $fields  .address-block__fields container
     * @param {string}  country  ISO alpha-2 code
     * @param {boolean} silent   Preserve existing state value
     *                           (page-load init only)
     */
    function updateStateField($fields, country, silent) {
        var allStates     = $fields.data('states') || {};
        var countryStates = allStates[country] || {};
        var hasStates     = Object.keys(countryStates).length > 0;

        var $wrap        = $fields.find('.address-state-field');
        var $stateSelect = $fields.find('.address-state-select');
        var $stateInput  = $fields.find('.address-state-input');

        var currentState = $stateSelect.val() || $stateInput.val() || '';

        if (hasStates) {
            var html = '<option value="">-- Select state --</option>';
            $.each(countryStates, function (code, name) {
                var selected = (silent && code === currentState) ? ' selected' : '';
                html += '<option value="' + TSSGDom.escapeAttr(code) + '"' + selected + '>'
                      + TSSGDom.escapeHtml(name) + '</option>';
            });

            $stateSelect.html(html);
            selectOrWrap($stateSelect).show();
            $stateInput.hide();
            $wrap.removeClass('state-text-mode').addClass('state-select-mode');

            searchableInit($stateSelect);

            if (!silent) $stateInput.val('');
        } else {
            selectOrWrap($stateSelect).hide();
            $stateInput.show().val(silent ? currentState : '');
            $wrap.removeClass('state-select-mode').addClass('state-text-mode');
            if (!silent) $stateSelect.val('');
        }
    }

    // Country change
    $(document).on('change', '.address-country-select', function () {
        var $fields = $(this).closest('.address-block__fields');
        updateStateField($fields, $(this).val(), false);
    });

    // Page load
    $('.address-block__fields').each(function () {
        var $fields        = $(this);
        var $countrySelect = $fields.find('.address-country-select');
        var country        = $countrySelect.val()
                          || $fields.data('default-country')
                          || 'US';

        updateStateField($fields, country, true);
        searchableInit($countrySelect);
    });

    // New block injected by add-address.js
    $(document).on('tssg:address-block-added', function (e, $block, defaultCountry) {
        var $fields        = $block.find('.address-block__fields');
        var $countrySelect = $fields.find('.address-country-select');
        var countries      = window.tssgCountries || {};

        var html = '<option value="">-- Select country --</option>';
        $.each(countries, function (code, name) {
            var selected = code === defaultCountry ? ' selected' : '';
            html += '<option value="' + TSSGDom.escapeAttr(code) + '"' + selected + '>'
                  + TSSGDom.escapeHtml(name) + '</option>';
        });
        $countrySelect.html(html);

        updateStateField($fields, defaultCountry, false);
        searchableInit($countrySelect);
    });
});

// assets/js/admin/report-params.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The report toolbar (x-tssg.report-toolbar): one GET form whose
 * every control is an argument in the report's address.
 *
 * Handles:
 *   - A change of the period, the year, the basis, the comparison or
 *     a filter submits the form, so the page reloads on the new view.
 *   - Custom shows its date fields and waits for them: the form is
 *     submitted once every date in use holds a value.
 *   - An argument left empty is kept out of the address.
 *
 * The filter panel's open, close and Clear are paginated-search.js's,
 * which fires one change on Clear for this file to answer. The basis
 * toggle is segmented-toggle.js's, which writes the hidden input and
 * fires its change.
 *
 * Requires: jQuery
 */

(function ($) {
    'use strict';

    $(function () {
        var $form = $('[data-report-toolbar]');
        if (!$form.length) {
            return;
        }

        var CUSTOM = 'custom';

        // -- Submitting

        // An empty select would put "compare=" in the address. It is
        // disabled for the submit and comes back on pageshow, since a
        // back-navigation restores this DOM as it was left.
        function submit() {
            $form.find('select').filter(function () {
                return this.value === '';
            }).prop('disabled', true).attr('data-report-emptied', '1');

            $form.addClass('is-pending');
            $form.trigger('submit');
        }

        $(window).on('pageshow', function () {
            $form.removeClass('is-pending');
            $form.find('[data-report-emptied]').prop('disabled', false).removeAttr('data-report-emptied');
        });

        // -- The period

        function customDates() {
            return $form.find('[data-report-custom] input');
        }

        $form.on('change', '#tssg-report-period', function () {
            var custom = $(this).val() === CUSTOM;

            $form.find('[data-report-custom]').toggle(custom);
            customDates().prop('disabled', !custom);

            if (custom) {
                customDates().first().trigger('focus');
                return;
            }

            submit();
        });

        $form.on('change', '[data-report-custom] input', function () {
            var ready = true;

            customDates().each(function () {
                if (!this.value) {
                    ready = false;
                }
            });

            if (ready) {
                submit();
            }
        });

        // -- The basis, the comparison and the filters

        $form.on('change', '[data-report-arg], #tssg-report-compare, .tssg-filter select', submit);
    });
})(jQuery);

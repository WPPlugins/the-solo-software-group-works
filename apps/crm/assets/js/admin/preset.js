// assets/js/admin/preset.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Page-level wiring for the preset edit screen.
 *
 * Responsibility:
 *   - Toggle the project tasks block vs the service schedule
 *     block when job_type changes (segmented toggle fires
 *     change on its hidden [data-field] input)
 *   - Toggle custom_interval_days visibility when frequency
 *     changes to/from "custom"
 *   - Toggle the plan billing interval when the recurring
 *     frequency changes to/from "custom"
 *   - Coordinate deposit flat vs percent inputs (mutual
 *     exclusion, autosave both deposit_amount and
 *     deposit_is_percent)
 *   - Keep the named tax rate and the percentage in step: a
 *     named rate shows its percentage, a percentage typed over
 *     one returns the choice to Other
 *
 * Section collapse behavior is handled by the shared
 * section-collapse.js. SegmentedToggle wiring is handled
 * by the shared segmented-toggle.js. Field autosave is
 * handled by model-save.js. Line item and task CRUD is
 * delegated to line-items-core.js (initialized below).
 */

jQuery(function ($) {
    'use strict';

    // ================================================================
    //  TAX RATE (a named rate and its percentage)
    //
    //  Each field saves itself and the server keeps the two in step
    //  (a named rate brings its percentage, a typed percentage drops
    //  the name); this only shows the same thing without a reload.
    // ================================================================

    var $taxRateRef = $('[data-field="tax_rate_ref"]');
    var $taxRate    = $('[data-field="tax_rate"]');

    if ($taxRateRef.length && $taxRate.length) {
        var taxPercents = $taxRateRef.data('percents') || {};

        $taxRateRef.on('change', function () {
            var percent = taxPercents[$(this).val()];
            if (percent !== undefined) {
                $taxRate.val(percent);
            }
        });

        $taxRate.on('change', function () {
            var percent = taxPercents[$taxRateRef.val()];
            if (percent !== undefined && parseFloat(percent) !== parseFloat($(this).val())) {
                $taxRateRef.val('');
            }
        });
    }

    // ================================================================
    //  JOB TYPE TOGGLE (project vs service)
    // ================================================================

    var $jobType       = $('input[data-field="job_type"]');
    var $projectFields = $('#tssg-preset-project-fields');
    var $serviceFields = $('#tssg-preset-service-fields');

    if ($jobType.length) {
        $jobType.on('change', function () {
            var val = $(this).val();

            if (val === 'service') {
                $projectFields.slideUp(150);
                $serviceFields.slideDown(150);
            } else {
                $serviceFields.slideUp(150);
                $projectFields.slideDown(150);
            }
        });
    }

    // ================================================================
    //  FREQUENCY -> CUSTOM INTERVAL
    // ================================================================
    //
    // A preset can carry both rhythms: the work frequency here and
    // the recurring (billing) frequency in Invoice Fields, which a
    // service plan reads together. Neither hides or clears the other.

    var $frequency       = $('[data-field="frequency"]');
    var $customInterval  = $('#tssg-preset-custom-interval');
    var $billingFreq     = $('select[data-field="recurring_frequency"]');
    var $billingInterval = $('#tssg-preset-billing-interval');

    function toggleOnCustom($wrap, val) {
        if (!$wrap.length) return;

        if (val === 'custom') {
            $wrap.slideDown(150);
        } else {
            $wrap.slideUp(150);
        }
    }

    $frequency.on('change', function () {
        toggleOnCustom($customInterval, $(this).val());
    });

    $billingFreq.on('change', function () {
        toggleOnCustom($billingInterval, $(this).val());
    });

    // ================================================================
    //  DEPOSIT: FLAT vs PERCENT (mutual exclusion)
    // ================================================================

    var $depositFlat = $('#tssg-preset-deposit-flat');
    var $depositPct  = $('#tssg-preset-deposit-pct');

    if ($depositFlat.length && $depositPct.length) {

        // Flat amount entered: clear pct, save as flat
        $depositFlat.on('input', function () {
            var val = $(this).val();
            if (val !== '') {
                $depositPct.val('');
            }
            saveDepositFields(val || '', 0);
        });

        // Percentage entered: clear flat, save as pct
        $depositPct.on('input', function () {
            var pctVal = parseFloat($(this).val()) || 0;
            if (pctVal > 0) {
                $depositFlat.val('');
            }
            saveDepositFields(pctVal || '', pctVal > 0 ? 1 : 0);
        });

        /**
         * Save both deposit_amount and deposit_is_percent together.
         * Uses TSSGSave directly to fire two autosave calls.
         */
        function saveDepositFields(amount, isPercent) {
            if (!window.TSSGSave) return;

            var payload = {
                model_class: $('#model-class').val(),
                model_id:    $('#model-id').val(),
            };

            TSSGSave.performSave('tssg_autosave_field', $.extend({}, payload, {
                field: 'deposit_amount',
                value: amount,
            }), $depositFlat);

            TSSGSave.performSave('tssg_autosave_field', $.extend({}, payload, {
                field: 'deposit_is_percent',
                value: isPercent,
            }), $depositPct);
        }
    }

    // ================================================================
    //  LINE ITEMS + TASKS (delegated to TSSGLineItems core)
    // ================================================================

    if ($('#tssg-preset-line-items-section').length) {
        TSSGLineItems.init('#tssg-preset-line-items-section');
    }

    if ($('#tssg-preset-tasks-section').length) {
        TSSGLineItems.init('#tssg-preset-tasks-section');
    }
});

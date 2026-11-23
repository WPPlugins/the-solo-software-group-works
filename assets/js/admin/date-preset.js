// assets/js/admin/date-preset.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGDatePreset - date offset picker (invoice due date, proposal expiry).
 *
 * init(opts):
 *   preset        select element / selector for the preset choices
 *   target        ISO date input the preset writes to
 *   customWrap    wrapper shown when preset = 'custom'
 *   hint          element to display the human-readable resolved date
 *   base          date input to anchor offsets to (e.g. issue_date, sent_at)
 *   focusCustom   when true, focus and open the date picker as soon as
 *                 'custom' is chosen (see note in the handler)
 *
 * Writes to the target fire 'change', not 'blur': save-core persists
 * date inputs on change only, and the preset select saves itself the
 * same way when it carries its own data-field.
 *
 * Preset option values:
 *   'custom'   show customWrap, do not auto-fill
 *   ''         clear target
 *   'receipt'  due on receipt (0 day offset)
 *   N          integer days; target = base + N
 *
 * Requires: jQuery, TSSGDom
 */

(function (window, $) {
    'use strict';

    function init(opts) {
        var $preset = $$(opts.preset);
        if (!$preset.length) return;

        var $target = $$(opts.target);
        if (!$target.length) return;

        var $customWrap = $$(opts.customWrap);
        var $hint       = $$(opts.hint);
        var $base       = $$(opts.base);

        $preset.on('change', function () {
            var val = $preset.val();

            if (val === 'custom') {
                $customWrap.show();
                $hint.hide();
                if (opts.focusCustom) {
                    openCustomPicker($customWrap);
                }
                return;
            }

            if (val === '') {
                $customWrap.hide();
                $hint.hide();
                $target.val('').trigger('change');
                return;
            }

            $customWrap.hide();

            var baseDate = resolveBaseDate($base, $preset);
            if (!baseDate) {
                if ($hint.length) $hint.text('Set a base date first').show();
                return;
            }

            var days = val === 'receipt' ? 0 : parseInt(val, 10);
            if (isNaN(days)) return;

            var d = new Date(baseDate + 'T00:00:00');
            d.setDate(d.getDate() + days);

            var iso   = window.TSSGDom.formatDateISO(d);
            var human = window.TSSGDom.formatDateHuman(d);

            $target.val(iso).trigger('change');

            if ($hint.length) $hint.text(human).show();
        });

        if ($base.length) {
            $base.on('change', function () {
                // A base date whose year is still being typed moves
                // nothing: thirty days from the year 202 is no due
                // date, and was saved as an empty one.
                if (window.TSSGDom.unfinishedYear($base.val())) return;

                var preset = $preset.val();
                if (preset && preset !== 'custom') $preset.trigger('change');
            });
        }
    }

    /**
     * Focus the custom date input and open its native picker.
     *
     * showPicker needs transient user activation and a browser that
     * supports it. The select change is a user gesture so this works on
     * desktop. Some mobile browsers consume the activation when the
     * select's own dropdown closes and will block the call; the focus
     * still lands so the field is ready to tap.
     */
    function openCustomPicker($customWrap) {
        var el = $customWrap.find('input[type="date"]').get(0);
        if (!el) return;

        el.focus();

        if (typeof el.showPicker === 'function') {
            try {
                el.showPicker();
            } catch (err) {
                // Activation lost or picker already open -- field stays
                // focused for a manual tap.
            }
        }
    }

    function resolveBaseDate($base, $preset) {
        if ($base && $base.length) {
            var v = $base.val();
            if (v) return v;
        }
        return $preset.data('base-date')
            || window.TSSGDom.formatDateISO(new Date());
    }

    function $$(sel) {
        if (!sel) return $();
        if (sel.jquery) return sel;
        return $(sel);
    }

    window.TSSGDatePreset = { init: init };

}(window, jQuery));

// assets/js/admin/save-as-preset.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Save as Preset modal controller.
 *
 * Opens from the sidebar "Save as Preset" button on proposal,
 * job, and invoice edit pages. Two modes:
 *   - New Preset: name input, creates fresh preset
 *   - Add to Existing: searchable-select, merges into preset
 *
 * On success, redirects to the preset edit page.
 *
 * Requires: jQuery, TSSGAjax, TSSGFormModal, TSSGSearchable
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-save-as-preset-modal');
    if (!$modal.length) return;

    var $panelNew      = $('#tssg-save-panel-new');
    var $panelExisting = $('#tssg-save-panel-existing');
    var $nameInput     = $('#tssg-save-preset-name');
    var $presetSelect  = $('#tssg-save-preset-select');

    var currentMode = 'new';
    var recordId    = null;
    var recordClass = null;

    var modal = TSSGFormModal.bind({
        modal:       $modal,
        backdrop:    $('#tssg-save-preset-backdrop'),
        closeBtn:    $('#tssg-save-preset-close'),
        cancelBtn:   $('#tssg-save-preset-cancel'),
        submitBtn:   $('#tssg-save-preset-submit'),
        feedback:    $('#tssg-save-preset-feedback'),
        focusOnOpen: $nameInput,
        resetForm:   resetModal,
        onSubmit:    submit,
    });

    // -- Open trigger

    $(document).on('click', '.tssg-save-as-preset-btn', function () {
        var $btn = $(this);
        recordId    = $btn.data('record-id');
        recordClass = $btn.data('record-class');
        var recordTitle = $btn.data('record-title') || 'Record';

        modal.open();
        $nameInput.val('Preset from ' + recordTitle).select();
    });

    function resetModal() {
        currentMode = 'new';
        $panelNew.show();
        $panelExisting.hide();

        $modal.find('.tssg-save-mode-btn').removeClass('is-active')
              .attr('aria-checked', 'false');
        $modal.find('.tssg-save-mode-btn[data-mode="new"]')
              .addClass('is-active').attr('aria-checked', 'true');

        if ($presetSelect.length) {
            $presetSelect.val('');
            var $input = $presetSelect.closest('.searchable-wrap').find('.searchable-input');
            if ($input.length) $input.val('');
        }
    }

    // -- Mode toggle

    $modal.on('click', '.tssg-save-mode-btn', function () {
        var $btn = $(this);
        var mode = $btn.data('mode');
        if (mode === currentMode) return;

        currentMode = mode;
        $modal.find('.tssg-save-mode-btn').removeClass('is-active')
              .attr('aria-checked', 'false');
        $btn.addClass('is-active').attr('aria-checked', 'true');

        if (mode === 'new') {
            $panelNew.show();
            $panelExisting.hide();
            $nameInput.focus().select();
        } else {
            $panelNew.hide();
            $panelExisting.show();
            if ($presetSelect.length && typeof TSSGSearchable !== 'undefined') {
                TSSGSearchable.init($presetSelect[0]);
            }
        }
    });

    // -- Submit

    function submit(api) {
        var payload = {
            record_class: recordClass,
            record_id:    recordId,
            mode:         currentMode,
        };

        if (currentMode === 'new') {
            var name = String($nameInput.val() || '').trim();
            if (!name) {
                api.feedback('Please enter a preset name.', 'error');
                $nameInput.focus();
                return;
            }
            payload.preset_name = name;
        } else {
            var presetId = parseInt($presetSelect.val(), 10);
            if (!presetId) {
                api.feedback('Please select a preset.', 'error');
                return;
            }
            payload.preset_id = presetId;
        }

        api.busy('Saving...');
        api.feedback('Saving...', 'info');

        TSSGAjax.post('tssg_save_as_preset', payload, { silentFail: true })
            .done(function (d) {
                if (!d.edit_url) {
                    api.feedback('Could not save preset.', 'error');
                    api.busy(false);
                    return;
                }
                api.feedback('Redirecting to preset editor...', 'info');
                window.location.href = d.edit_url;
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Could not save preset.')
                    : 'Network error. Please try again.';
                api.feedback(msg, 'error');
                api.busy(false);
            });
    }

    // -- Keyboard: Enter in name input submits

    $nameInput.on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#tssg-save-preset-submit').trigger('click');
        }
    });
});

// assets/js/admin/test-send.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Test Send button handler for messaging edit pages.
 *
 * Sends the current template to the admin's own email (or
 * phone for MMS) with sample merge tag values.
 *
 * Requires: jQuery, TSSGAjax; TSSGSave where the page has one
 */

(function (window, $) {
    'use strict';

    $(document).on('click', '.tssg-test-send-btn', function (e) {
        e.preventDefault();

        var $btn   = $(this);
        var $label = $btn.find('.tssg-test-send-label');
        var $msg   = $btn.closest('.tssg-test-send-wrap').find('.tssg-test-send-msg');

        var modelId    = $('#model-id').val();
        var modelClass = $('#model-class').val();

        if (!modelId || !modelClass) {
            flashMsg($msg, 'Save the template first.', 'is-error');
            return;
        }

        $btn.prop('disabled', true);
        window.TSSGAjax.busyLabel($label, 'Sending...');
        $msg.hide();

        // The test is of the record as stored, so what was typed a
        // moment ago is saved first: the press that leaves a field
        // starts its save, and the test waits for it.
        whenSaved(function () {
            TSSGAjax.post('tssg_test_send_template', {
                model_class: modelClass,
                model_id:    modelId,
            }, { silentFail: true })
                .done(function (d) {
                    flashMsg($msg, d.message || 'Test sent!', 'is-success');
                })
                .fail(function (res, textStatus) {
                    var m = textStatus === 'error'
                        ? TSSGAjax.message(res, 'Send failed.')
                        : 'Network error.';
                    flashMsg($msg, m, 'is-error');
                })
                .always(function () {
                    $btn.prop('disabled', false);
                    $label.text('Send Test');
                });
        });
    });

    function whenSaved(then) {
        if (window.TSSGSave && window.TSSGSave.whenIdle) {
            window.TSSGSave.whenIdle().always(then);
            return;
        }

        then();
    }

    function flashMsg($msg, text, cls) {
        $msg.text(text).removeClass('is-success is-error').addClass(cls).show();
    }

})(window, jQuery);

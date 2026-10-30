// assets/js/admin/reset-to-default.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Reset to Default handler for system templates.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal
 */

(function (window, $) {
    'use strict';

    $(document).on('click', '.tssg-reset-stock', function (e) {
        e.preventDefault();

        var $btn = $(this);
        var slug = $btn.data('slug');
        var type = $btn.data('type');
        var modelId    = $('#model-id').val();
        var modelClass = $('#model-class').val();

        TSSGAjax.confirmThen({
            title:        'Reset to Default',
            message:      'This will restore the original content for this system'
                          + ' notifier. Your edits will be lost.',
            confirmLabel: 'Reset',
            confirmClass: 'tssg-modal-btn-warning',
        }, function () {
            $btn.prop('disabled', true);

            TSSGAjax.post('tssg_reset_template_default', {
                model_class: modelClass,
                model_id:    modelId,
                slug:        slug,
                type:        type,
            }, { errorFallback: 'Reset failed.' })
                .done(function (d) {
                    if (d.reload) TSSGDom.reloadPage();
                })
                .fail(function () { $btn.prop('disabled', false); });
        });
    });

})(window, jQuery);

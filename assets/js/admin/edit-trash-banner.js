// assets/js/admin/edit-trash-banner.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Edit-page trash banner.
 *
 * Restore and hard-delete actions for soft-deleted records on their
 * edit pages, plus a hard JS lock on form controls so the read-only
 * state isn't just cosmetic.
 *
 * Reads model id, model class, and list URL from #tssg-trash-banner
 * data attributes. Both actions route through TSSGListOps.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps
 */

jQuery(document).ready(function ($) {
    'use strict';

    const $banner = $('#tssg-trash-banner');
    if (!$banner.length) return;

    const modelId    = $banner.data('model-id');
    const modelClass = $banner.data('model-class');
    const listUrl    = $banner.data('list-url') || 'admin.php';

    // -- Read-only lock
    // CSS handles the visual (opacity + pointer-events); the hard JS
    // lock prevents autosave or shortcuts from writing.

    $('#poststuff input, #poststuff textarea, #poststuff select, #poststuff button')
        .not('#tssg-trash-banner *')
        .prop('disabled', true)
        .attr('readonly', true);

    // Lock for accepted proposals (is-locked on #poststuff).
    if ($('#poststuff').hasClass('is-locked')) {
        $('#post-body-content input, #post-body-content textarea, #post-body-content select, #post-body-content button')
            .prop('disabled', true)
            .attr('readonly', true);
    }

    /**
     * Set the button into a loading state. Disables the button and
     * swaps the .btn-label content for "{text}... {spinner}", keeping
     * the rest of the button structure intact.
     */
    function setLoading($btn, text) {
        $btn.prop('disabled', true);
        $btn.find('.btn-label').html(
            text + '&hellip; <span class="dashicons dashicons-update tssg-spin"></span>'
        );
    }

    function resetButton($btn, text) {
        $btn.prop('disabled', false);
        $btn.find('.btn-label').text(text);
    }

    // -- Restore
    //
    // No confirm: restore is reversible and the form unlocking is the
    // feedback, since deleted_at is now NULL. The reload discards any
    // toast, so the flash flag leaves the result waiting for it.

    $('#trash-banner-restore').on('click', function () {
        const $btn = $(this);

        setLoading($btn, 'Restoring');

        TSSGListOps.restore(modelClass, [modelId], { flash: true })
            .done(function () { window.location.reload(); })
            .fail(function () { resetButton($btn, 'Restore'); });
    });

    // -- Hard delete
    // Redirects to list page so the edit page can't re-trigger preLoad()
    // and create a new blank draft in place of the deleted record.

    $('#trash-banner-hard-delete').on('click', function () {
        const $btn = $(this);

        TSSGAjax.confirmThen({
            title:        'Delete Permanently',
            message:      'Permanently delete this record? This cannot be undone.',
            confirmLabel: 'Delete Forever',
            confirmClass: 'tssg-modal-btn-danger',
        }, function () {
            setLoading($btn, 'Deleting');

            TSSGListOps.hardDelete(modelClass, [modelId])
                .done(function () { window.location.href = listUrl; })
                .fail(function () { resetButton($btn, 'Delete Permanently'); });
        });
    });
});

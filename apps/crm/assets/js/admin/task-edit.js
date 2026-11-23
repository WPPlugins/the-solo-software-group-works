// assets/js/admin/task-edit.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Task edit page actions.
 *
 * Handles:
 *   - Mark Complete (no notification)
 *   - Complete and Send to Client
 *   - Send to Client (post-completion)
 *   - Reopen
 *   - Auto-scroll to completion section on ?focus=completion
 *   - Remind toggle visibility
 *
 * Notes autosave is handled by the standard model-save.js
 * pipeline (data-field on the textarea). File uploads are
 * handled by file-upload.js. This script only manages the
 * sidebar action buttons and completion UX.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('#tssg-task-actions');
    if (!$panel.length) return;

    var taskId    = $panel.data('task-id');
    var $feedback = $('#tssg-task-action-feedback');

    // -- Auto-scroll to completion (from inline modal redirect)

    if (window.location.search.indexOf('focus=completion') !== -1) {
        var $completion = $('#tssg-task-completion');
        if ($completion.length) {
            setTimeout(function () {
                $('html, body').animate({
                    scrollTop: $completion.offset().top - 40,
                }, 400);
                $completion.addClass('tssg-section-highlight');
                setTimeout(function () {
                    $completion.removeClass('tssg-section-highlight');
                }, 2000);
            }, 300);
        }
    }

    // -- Action buttons

    var CONFIRMS = {
        complete_and_notify: {
            title:        'Complete and Notify',
            message:      'Mark this task as complete and send the notes and photos to the client?',
            confirmLabel: 'Complete and Notify',
        },
        send_to_client: {
            title:        'Send to Client',
            message:      'Send the completion notes and photos to the client?',
            confirmLabel: 'Send to Client',
        },
        reopen: {
            title:        'Reopen Task',
            message:      'Reopen this completed task? Completion notes will be preserved.',
            confirmLabel: 'Reopen',
        },
    };

    $panel.on('click', '.tssg-task-action-btn', function () {
        var $btn       = $(this);
        var actionType = $btn.data('action');
        if (!actionType || !taskId) return;

        var confirmOpts = CONFIRMS[actionType];

        if (confirmOpts) {
            TSSGAjax.confirmThen({
                title:        confirmOpts.title,
                message:      confirmOpts.message,
                confirmLabel: confirmOpts.confirmLabel,
                confirmClass: 'tssg-modal-btn-primary',
            }, function () { executeAction($btn, actionType); });
        } else {
            // Direct execution for "complete" (no notification)
            executeAction($btn, actionType);
        }
    });

    function executeAction($btn, actionType) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Saving...');

        TSSGAjax.post('tssg_job_task', {
            action_type: actionType,
            task_id:     taskId,
        }, { silentFail: true })
            .done(function (d) {
                TSSGDom.flashFeedback($feedback, d.message || 'Done.', 'success');
                setTimeout(TSSGDom.reloadPage, 800);
            })
            .fail(function (res, textStatus) {
                $btn.prop('disabled', false).html(originalHtml);
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Action failed.')
                    : 'Request failed. Please try again.';
                TSSGDom.flashFeedback($feedback, msg, 'error');
            });
    }

    // -- Remind toggle (mirrors inline row behavior)

    $(document).on('tssg:field-saved', function (e, detail) {
        if (!detail || !detail.$field) return;
        if (detail.$field.data('field') === 'remind') {
            $('.tssg-task-remind-days').toggle(detail.$field.is(':checked'));
        }
    });
});

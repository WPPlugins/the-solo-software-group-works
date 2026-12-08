// assets/js/admin/proposal-actions.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Proposal action buttons: duplicate, convert, addendum, create job,
 * and Mark as Declined.
 *
 * Each of the first four hits its AJAX endpoint, then redirects to
 * the new record's edit page on success. The addendum flow has two
 * interrupts before a draft is written: an existing pending change
 * order (open vs create-new) and a recurring agreement (permanent
 * amendment vs one-time charge). A one-time charge against a
 * recurring agreement is diverted to a fresh standalone proposal.
 *
 * Mark as Declined records an answer the client gave some other
 * way: its modal says what the mark does and takes the client's
 * reason, and the page reloads on the answer. Mark as Sent, the
 * other answer staff record by hand, is doc-send.js's.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal, TSSGFormModal
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('#tssg-proposal-actions-panel');
    if (!$panel.length) return;

    var proposalId = $panel.data('proposal-id');

    // -- Generic redirect-on-success action runner

    function runRedirectAction($btn, opts) {
        $btn.prop('disabled', true);

        TSSGAjax.post(opts.action, opts.payload, { silentFail: true })
            .done(function (d) {
                if (typeof opts.afterSuccess === 'function') {
                    if (opts.afterSuccess(d, $btn)) return;
                }
                if (d.edit_url) window.location.href = d.edit_url;
            })
            .fail(function (res, textStatus) {
                $btn.prop('disabled', false);
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, opts.errorFallback || 'Action failed.')
                    : 'Network error. Try again.';
                showFeedback(msg, 'error');
            });
    }

    // -- Duplicate

    $panel.on('click', '#tssg-proposal-duplicate', function () {
        var $btn = $(this);
        TSSGAjax.confirmThen({
            title:        'Duplicate Proposal',
            message:      'Create a copy of this proposal? The copy will start as a draft without a linked client.',
            confirmLabel: 'Duplicate',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            runRedirectAction($btn, {
                action:        'tssg_proposal_duplicate',
                payload:       { proposal_id: proposalId },
                errorFallback: 'Duplicate failed.',
            });
        });
    });

    // -- Convert (type matrix; the button carries the target)

    $panel.on('click', '.tssg-proposal-convert-btn', function () {
        var $btn   = $(this);
        var to     = String($btn.data('convert-to'));
        var label  = String($btn.data('convert-label') || 'Quote');

        TSSGAjax.confirmThen({
            title:        'Convert to ' + label,
            message:      'Create a new ' + label + ' from this document? '
                          + 'The original stays unchanged.',
            confirmLabel: 'Convert',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            runRedirectAction($btn, {
                action:        'tssg_proposal_convert',
                payload:       { proposal_id: proposalId, to: to },
                errorFallback: 'Conversion failed.',
            });
        });
    });

    // -- Create Addendum (Change Order)
    //
    //  afterSuccess handles two server interrupts before the redirect:
    //  a pending change order, and a recurring agreement. Both return
    //  true to suppress the default redirect and open a modal instead.

    $panel.on('click', '#tssg-proposal-addendum', function () {
        var $btn = $(this);
        TSSGAjax.confirmThen({
            title:        'Create Change Order',
            message:      'Create a change order for this proposal? Add only the new or modified items that differ from the original.',
            confirmLabel: 'Create',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () { doAddendum($btn, false, false, null); });
    });

    function doAddendum($btn, force, recurringConfirmed, carryFlatDiscount) {
        var payload = { proposal_id: proposalId };
        if (force)              payload.force = 1;
        if (recurringConfirmed) payload.recurring_confirmed = 1;
        if (carryFlatDiscount !== null && carryFlatDiscount !== undefined) {
            payload.carry_flat_discount = carryFlatDiscount ? 1 : 0;
        }

        runRedirectAction($btn, {
            action:        'tssg_proposal_addendum',
            payload:       payload,
            errorFallback: 'Addendum creation failed.',
            afterSuccess: function (d) {
                if (d.needs_confirm) {
                    handlePendingAddendum($btn, d);
                    return true;
                }
                if (d.needs_recurring_decision) {
                    handleRecurringDecision($btn, force);
                    return true;
                }
                if (d.needs_discount_decision) {
                    handleDiscountDecision($btn, force, recurringConfirmed, d);
                    return true;
                }
                return false;
            },
        });
    }

    function handlePendingAddendum($btn, d) {
        var status = d.draft_status === 'revised' ? 'Revised' : 'Draft';
        TSSGModal.confirm({
            title:        status + ' Change Order Exists',
            message:      d.message + ' Would you like to open it, or create a new change order?',
            confirmLabel: 'Open ' + status,
            cancelLabel:  'Create New',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () { window.location.href = d.draft_edit_url; },
            onCancel:  function () { doAddendum($btn, true, false, null); },
        });
    }

    // Recurring agreement: anything signed onto a change order here
    // becomes part of the recurring bill. Permanent re-runs the
    // addendum with the decision confirmed (preserving force, so this
    // also works after "Create New"); one-time diverts to a fresh
    // standalone proposal.
    function handleRecurringDecision($btn, force) {
        TSSGModal.confirm({
            title:        'Recurring Agreement',
            message:      'This agreement bills on a recurring schedule. Anything added through a change order becomes part of that recurring bill. Is this a permanent change to the service, or a one-time charge?',
            confirmLabel: 'Amends the service',
            cancelLabel:  'One-time charge',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () { doAddendum($btn, force, true, null); },
            onCancel:  function () { doStandalone($btn); },
        });
    }

    // A flat discount is a fixed sum agreed against the original bill,
    // not a rate, so nothing about a resized agreement says it still
    // applies. Ask before writing the draft. Percentages rescale on
    // their own and never reach here.
    function handleDiscountDecision($btn, force, recurringConfirmed, d) {
        TSSGModal.confirm({
            title:        'Flat Discount',
            message:      'This agreement carries a flat ' + d.discount_formatted
                          + ' discount. It was agreed against the original bill, so it '
                          + 'does not resize with the new one. Carry it onto this change '
                          + 'order, or drop it and price the new agreement at full rate? '
                          + 'Carried onto a smaller agreement it can reduce the total to zero.',
            confirmLabel: 'Carry it forward',
            cancelLabel:  'Drop it',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () { doAddendum($btn, force, recurringConfirmed, true); },
            onCancel:  function () { doAddendum($btn, force, recurringConfirmed, false); },
        });
    }

    function doStandalone($btn) {
        runRedirectAction($btn, {
            action:        'tssg_proposal_standalone',
            payload:       { proposal_id: proposalId },
            errorFallback: 'Could not create a standalone proposal.',
        });
    }

    // -- Create Job (dropdown toggle + action)

    var $jobBtn  = $('#tssg-create-job-btn');
    var $jobDrop = $('#tssg-create-job-dropdown');

    $jobBtn.on('click', function (e) {
        e.stopPropagation();
        if ($jobDrop.prop('hidden')) {
            $jobDrop.prop('hidden', false);
            $jobBtn.attr('aria-expanded', 'true');
        } else {
            closeJobDropdown();
        }
    });

    $(document).on('click.createJob', function (e) {
        if (!$jobDrop.prop('hidden')
            && !$(e.target).closest('.tssg-create-job-wrap').length
        ) {
            closeJobDropdown();
        }
    });

    function closeJobDropdown() {
        $jobDrop.prop('hidden', true);
        $jobBtn.attr('aria-expanded', 'false');
    }

    $panel.on('click', '.tssg-create-job-option', function () {
        var $btn    = $(this);
        var jobType = $btn.data('job-type');
        var label   = jobType === 'service' ? 'Service' : 'Project';
        closeJobDropdown();

        TSSGAjax.confirmThen({
            title:        'Create ' + label,
            message:      'Create a new ' + label.toLowerCase()
                          + ' from this proposal? It opens with the client, dates and description filled in.',
            confirmLabel: 'Create ' + label,
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            runRedirectAction($btn, {
                action:        'tssg_create_job',
                payload:       { proposal_id: proposalId, job_type: jobType },
                errorFallback: 'Job creation failed.',
            });
        });
    });

    // -- Mark as Declined
    //
    // The button sits in the send region, which is swapped in place,
    // so the click is delegated from the panel; the modal's shell is
    // outside it and bound once. The modal opens once the page's
    // saves are in, and the page reloads on the answer: the status,
    // the reason's notice and the actions all change with it.

    var $declineReason = $('#tssg-proposal-decline-reason');

    var declineModal = TSSGFormModal.bind({
        modal:       $('#tssg-proposal-decline-modal'),
        backdrop:    $('#tssg-proposal-decline-backdrop'),
        closeBtn:    $('#tssg-proposal-decline-close'),
        cancelBtn:   $('#tssg-proposal-decline-cancel'),
        submitBtn:   $('#tssg-proposal-decline-submit'),
        feedback:    $('#tssg-proposal-decline-feedback'),
        focusOnOpen: $declineReason,
        resetForm:   function () { $declineReason.val(''); },
        history:     true,
        id:          'proposal-decline-modal',
        onSubmit:    function (api) {
            api.busy('Marking...');

            TSSGAjax.post('tssg_proposal_send', {
                action_type: 'mark_declined',
                proposal_id: proposalId,
                reason:      String($declineReason.val() || '').trim(),
            }, { silentFail: true })
                .done(function () {
                    api.close().then(TSSGDom.reloadPage);
                })
                .fail(function (res, textStatus) {
                    api.busy(false);
                    api.feedback(
                        textStatus === 'error'
                            ? TSSGAjax.message(res, 'Could not mark as declined.')
                            : 'Network error. Try again.',
                        'error'
                    );
                });
        },
    });

    $panel.on('click', '#tssg-proposal-mark-declined', function () {
        if (window.TSSGSave && typeof window.TSSGSave.whenIdle === 'function') {
            window.TSSGSave.whenIdle().always(function () { declineModal.open(); });
        } else {
            declineModal.open();
        }
    });

    // -- Feedback
    //
    // The panel's own feedback line, by its class: the partial that
    // draws it gives it no id here.

    function showFeedback(msg, type) {
        TSSGDom.flashFeedback($panel.find('.tssg-send-feedback'), msg, type);
    }
});

// assets/js/admin/job.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Job edit page utilities: the project complete action, change
 * order, recurring billing (set up redirects to the source; stop
 * and skip refresh the billing region in place and offer an undo),
 * the one-off charge router modal (services), reminder toggles,
 * the jobsite address copy-from-client fill, task completion.
 *
 * The complete action sets the status field via autosave, then
 * reloads to reflect the new state.
 *
 * Task CRUD (add, delete, reorder, field autosave) is delegated
 * to line-items-core.js. This file handles the domain-specific
 * task lifecycle: completion toggle with modal prompt, due date
 * badge updates, and reminder visibility.
 *
 * The service schedule fields (frequency, custom interval, start
 * date, contract end) and the custom-interval reveal are owned by
 * service-schedule.js, not this file.
 *
 * The status change is a direct write rather than an autosave, so
 * it registers with TSSGSave.track(): Done or the back link pressed
 * while it is out waits for it.
 *
 * Requires: jQuery, TSSGAjax, TSSGDom, TSSGModal, TSSGLineItems,
 * TSSGToast; TSSGSave where loaded
 */

jQuery(function ($) {
    'use strict';

    var $actionsPanel = $('#tssg-job-actions-panel');
    if (!$actionsPanel.length) return;

    var modelId    = $('#model-id').val();
    var modelClass = $('#model-class').val();

    // Register a direct write with save-core, where it is loaded, so
    // leaving the page waits for it.
    function tracked(request) {
        return (window.TSSGSave && TSSGSave.track) ? TSSGSave.track(request) : request;
    }

    // ======================================================================
    // STATUS: MARK COMPLETE (projects only)
    // ======================================================================

    var statusMap = {
        complete: 'complete',
    };

    var confirmMessages = {
        complete: 'Mark this project as complete?',
    };

    $actionsPanel.on('click', '.tssg-job-status-btn', function () {
        var $btn   = $(this);
        var action = $btn.data('action');
        if (!action || !statusMap[action]) return;

        TSSGAjax.confirmThen({
            title:        'Confirm',
            message:      confirmMessages[action] || 'Proceed?',
            confirmLabel: 'Yes',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            doStatusChange($btn, action);
        });
    });

    function doStatusChange($btn, action) {
        var newStatus = statusMap[action];
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Saving...');

        tracked(TSSGAjax.post('tssg_autosave_field', {
            model_class: modelClass,
            model_id:    modelId,
            field:       'status',
            value:       newStatus,
        }, { silentFail: true }))
            .done(function () {
                showJobFeedback('Status updated.', 'success');
                setTimeout(TSSGDom.reloadPage, 600);
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Status change failed.')
                    : 'Network error. Try again.';
                showJobFeedback(msg, 'error');
                $btn.prop('disabled', false).html(originalHtml);
            });
    }

    // ======================================================================
    // CHANGE ORDER (create addendum on linked proposal)
    // ======================================================================

    $actionsPanel.on('click', '.tssg-job-change-order-btn', function () {
        var $btn       = $(this);
        var proposalId = $btn.data('proposal-id');
        if (!proposalId) return;

        TSSGAjax.confirmThen({
            title:        'Create Change Order',
            message:      'Create a change order (addendum) on the linked proposal?',
            confirmLabel: 'Create',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () { doChangeOrder($btn, proposalId, 0, 0, null); });
    });

    // The addendum endpoint can interrupt with three decision shapes
    // before a draft exists: a pending change order, a recurring
    // agreement, and a flat discount. The modals mirror the twin flow
    // in proposal-actions.js; a service reaches the same endpoint
    // through its linked proposal, so both pages must answer all
    // three or the server's question is silently dropped.
    function doChangeOrder($btn, proposalId, force, recurringConfirmed, carryFlatDiscount) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Creating...');

        var payload = { proposal_id: proposalId };
        if (force)              payload.force = 1;
        if (recurringConfirmed) payload.recurring_confirmed = 1;
        if (carryFlatDiscount !== null && carryFlatDiscount !== undefined) {
            payload.carry_flat_discount = carryFlatDiscount ? 1 : 0;
        }

        TSSGAjax.post('tssg_proposal_addendum', payload, { silentFail: true })
            .done(function (d) {
                $btn.prop('disabled', false).html(originalHtml);

                if (d.needs_confirm) {
                    TSSGModal.confirm({
                        title:        'Existing Change Order',
                        message:      d.message + ' Open it, or create a new one?',
                        confirmLabel: 'Create New',
                        confirmClass: 'tssg-modal-btn-primary',
                        cancelLabel:  'Open Existing',
                        onConfirm: function () { doChangeOrder($btn, proposalId, 1, recurringConfirmed, carryFlatDiscount); },
                        onCancel:  function () { window.location.href = d.draft_edit_url; },
                    });
                    return;
                }

                if (d.needs_recurring_decision) {
                    TSSGModal.confirm({
                        title:        'Recurring Agreement',
                        message:      'This agreement bills on a recurring schedule. Anything added through a change order becomes part of that recurring bill. Is this a permanent change to the service, or a one-time charge?',
                        confirmLabel: 'Amends the service',
                        cancelLabel:  'One-time charge',
                        confirmClass: 'tssg-modal-btn-primary',
                        onConfirm: function () { doChangeOrder($btn, proposalId, force, 1, carryFlatDiscount); },
                        onCancel:  function () { doStandaloneCharge($btn, proposalId); },
                    });
                    return;
                }

                if (d.needs_discount_decision) {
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
                        onConfirm: function () { doChangeOrder($btn, proposalId, force, recurringConfirmed, true); },
                        onCancel:  function () { doChangeOrder($btn, proposalId, force, recurringConfirmed, false); },
                    });
                    return;
                }

                if (d.edit_url) {
                    $btn.prop('disabled', true);
                    showJobFeedback('Change order created.', 'success');
                    setTimeout(function () { window.location.href = d.edit_url; }, 400);
                    return;
                }

                showJobFeedback(d.message || 'Done.', 'success');
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Could not create change order.')
                    : 'Network error. Try again.';
                showJobFeedback(msg, 'error');
                $btn.prop('disabled', false).html(originalHtml);
            });
    }

    // One-time charge against a recurring agreement: divert to a
    // fresh standalone proposal instead of amending the template.
    function doStandaloneCharge($btn, proposalId) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Creating...');

        TSSGAjax.post('tssg_proposal_standalone', {
            proposal_id: proposalId,
        }, { silentFail: true })
            .done(function (d) {
                if (d.edit_url) {
                    showJobFeedback('Proposal created.', 'success');
                    setTimeout(function () { window.location.href = d.edit_url; }, 400);
                    return;
                }
                $btn.prop('disabled', false).html(originalHtml);
                showJobFeedback(d.message || 'Done.', 'success');
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Could not create a standalone proposal.')
                    : 'Network error. Try again.';
                showJobFeedback(msg, 'error');
                $btn.prop('disabled', false).html(originalHtml);
            });
    }

    // ======================================================================
    // REMINDER TOGGLES
    // ======================================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data) return;
        if (data.field === 'remind_admin') {
            $('#tssg-admin-remind-days').toggle(String(data.value) === '1');
        }
    });

    $(document).on('change', '#remind_admin', function () {
        $('#tssg-admin-remind-days').toggle(this.checked);
    });

    // ======================================================================
    // OPTIONAL SCHEDULE FIELDS + PHOTO MESSAGE (service only)
    // ======================================================================

    $(document).on('click', '#tssg-set-time-btn', function () {
        $(this).hide();
        $('#tssg-time-block').slideDown(150);
        $('#service_time').trigger('focus');
    });

    $(document).on('click', '#tssg-set-duration-btn', function () {
        $(this).hide();
        $('#tssg-duration-block').slideDown(150);
        $('#duration_hours').trigger('focus');
    });

    $(document).on('change', '#include_servicer_photo', function () {
        if (this.checked) {
            $('#tssg-photo-message-block').slideDown(150);
        } else {
            $('#tssg-photo-message-block').slideUp(150);
        }
    });

    // ======================================================================
    // DYNAMIC CONTACT PICKER (reload on client_id change)
    // ======================================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'client_id') return;
        TSSGDom.reloadPage();
    });

    // ======================================================================
    // UNPAID DEPOSIT WARNING
    // ======================================================================

    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'proposal_id') return;

        var $banner = $('#tssg-deposit-warning');
        var proposalId = parseInt(data.value, 10);
        if (!proposalId) { $banner.hide(); return; }

        TSSGAjax.post('tssg_check_deposit', { proposal_id: proposalId }, {
            silentFail: true,
        }).done(function (d) {
            if (d.has_deposit) {
                $banner.empty()
                    .append(document.createTextNode(
                        'Deposit of ' + d.amount + ' has not been paid. '
                    ))
                    .append(
                        $('<a></a>').attr('href', d.edit_url).text('View deposit invoice')
                    )
                    .show();
            } else {
                $banner.hide();
            }
        });
    });

    // ======================================================================
    // JOBSITE ADDRESS
    // ======================================================================

    /** Seconds a copy refusal stays on screen before clearing. */
    var PREFILL_ERROR_MS = 5000;

    // The card replaces the reveal rather than sitting under it, so
    // the section holds one control at a time.
    $(document).on('click', '#tssg-add-jobsite-btn', function () {
        $(this).hide();
        $('#tssg-jobsite-block').slideDown(200);
    });

    // One-time fill from the client record. The server writes the
    // copy and returns what it stored, so the fields are filled in
    // place rather than by reloading the page.
    //
    // A refusal shows in the slot above the button instead of a
    // toast: the reason names something on this card, so it belongs
    // beside the control that asked.
    $(document).on('click', '.address-block__prefill', function () {
        var $btn    = $(this);
        var $card   = $btn.closest('.address-block');
        var $fields = $card.find('.address-block__fields').first();

        $btn.prop('disabled', true);

        TSSGAjax.post('tssg_address_copy_client', {
            parent_class: $btn.data('parent-class'),
            parent_id:    $btn.data('parent-id'),
            address_type: $btn.data('address-type'),
        }, { silentFail: true })
            .done(function (d) {
                $btn.prop('disabled', false);
                fillAddressFields($fields, (d && d.fields) || {});

                TSSGToast.show({
                    message: (d && d.message) || 'Address copied from the client.',
                });
            })
            .fail(function (res, textStatus) {
                $btn.prop('disabled', false);
                prefillError($card, textStatus === 'error'
                    ? TSSGAjax.message(res, 'Could not copy the address.')
                    : 'Request failed. Please try again.');
            });
    });

    /** Show why a copy was refused, above the button that asked. */
    function prefillError($card, message) {
        TSSGDom.flashFeedback(
            $card.find('.address-block__prefill-feedback').first(),
            message,
            'error',
            PREFILL_ERROR_MS
        );
    }

    /**
     * Write returned address values into a card's inputs.
     *
     * Order matters twice over. Country is set and its change fired
     * first, because address-validation.js rebuilds the state list
     * from that country and the state option does not exist until it
     * has. State is set last for the same reason.
     *
     * Country and state are searchable comboboxes: the native select
     * is hidden behind a generated input, so setting a value leaves
     * the visible control showing the old label until the widget is
     * rebuilt. TSSGSearchable.init tears down and re-enhances, so
     * calling it again is how the display catches up.
     *
     * The values are already saved server-side; nothing here posts.
     */
    function fillAddressFields($fields, fields) {
        if (!$fields.length) return;

        var $country = $fields.find('.address-country-select');
        if ($country.length && fields.country) {
            $country.val(fields.country).trigger('change');
            resyncSearchable($country);
        }

        $.each(['street', 'street_2', 'city', 'zip'], function (i, name) {
            $fields.find('[data-address-field="' + name + '"]')
                .val(fields[name] || '');
        });

        var state = fields.state || '';
        $fields.find('.address-state-select').val(state);
        $fields.find('.address-state-input').val(state);

        // Only the select is enhanced, and only while the country
        // actually has states. Re-enhancing the hidden one would
        // reveal a control that should stay out of the way.
        if ($fields.find('.address-state-field').hasClass('state-select-mode')) {
            resyncSearchable($fields.find('.address-state-select'));
        }

        // The apartment line is collapsed until it has content.
        if (fields.street_2) {
            $fields.find('.address-street2-wrap').addClass('is-open');
        }
    }

    /** Rebuild a searchable combobox so it shows its current value. */
    function resyncSearchable($select) {
        if ($select.length && window.TSSGSearchable) {
            window.TSSGSearchable.init($select);
        }
    }

    // ======================================================================
    // CONTRACT RENEWAL
    // ======================================================================

    // The renewal reminder only has meaning once a term is chosen,
    // so it follows the term dropdown. No renewals hides it rather
    // than clearing it, so re-selecting a term restores the value.
    $(document).on('change', '#renewal_term', function () {
        $('#tssg-renewal-reminder-wrap').toggle($(this).val() !== 'none');
    });

    // Renew the contract on the client's behalf. Confirmed first,
    // because it moves the contract end and generates the next
    // term's visits.
    $(document).on('click', '.tssg-service-renew-btn', function () {
        var $btn      = $(this);
        var serviceId = $btn.data('service-id');
        if (!serviceId) return;

        window.TSSGModal.confirm({
            title:        'Renew this contract?',
            message:      'This extends the contract end date and schedules '
                        + 'the next term of visits. The client is notified.',
            confirmLabel: 'Renew',
            cancelLabel:  'Cancel',
            confirmClass: 'tssg-modal-btn-primary',
            onConfirm: function () {
                $btn.prop('disabled', true);

                TSSGAjax.post('tssg_service_renew', {
                    service_id: serviceId,
                }, { silentFail: true })
                    .done(function () {
                        TSSGDom.reloadPage();
                    })
                    .fail(function (res, textStatus) {
                        $btn.prop('disabled', false);
                        TSSGToast.show({
                            message: textStatus === 'error'
                                ? TSSGAjax.message(res, 'Could not renew the contract.')
                                : 'Request failed. Please try again.',
                            wrap:    true,
                        });
                    });
            },
        });
    });

    // ======================================================================
    // BILLING ACTIONS (services only)
    // ======================================================================
    //
    // Set Up creates the source and redirects to it. Skip and Stop
    // refresh the billing region in place and raise an undo toast that
    // reverses the action. The handler returns the re-rendered
    // service-billing-panel as d.html, or a d.redirect for Set Up.

    // Set up recurring billing. When an eligible invoice exists to
    // adopt, the button carries it and the adopt-vs-fresh choice is
    // made here; otherwise we create fresh directly.
    $(document).on('click', '#tssg-billing-setup-btn', function () {
        var $btn      = $(this);
        var serviceId = $btn.data('service-id');
        if (!serviceId || $btn.prop('disabled')) return;

        var adoptId  = $btn.data('adopt-id');
        var adoptRef = $btn.data('adopt-ref');

        if (adoptId) {
            TSSGModal.confirm({
                title:        'Set up Billing',
                message:      'Use ' + adoptRef + ' as the recurring template, or create a fresh one?',
                confirmLabel: 'Use ' + adoptRef,
                confirmClass: 'tssg-modal-btn-primary',
                cancelLabel:  'Create Fresh',
                onConfirm: function () {
                    postBilling('tssg_invoice_recurring_adopt', { service_id: serviceId, invoice_id: adoptId }, $btn);
                },
                onCancel: function () {
                    postBilling('tssg_invoice_recurring_set_up', { service_id: serviceId }, $btn);
                },
            });
        } else {
            postBilling('tssg_invoice_recurring_set_up', { service_id: serviceId }, $btn);
        }
    });

    $(document).on('click', '#tssg-billing-skip-btn', function () {
        var $btn      = $(this);
        var invoiceId = $btn.data('invoice-id');
        if (!invoiceId || $btn.prop('disabled')) return;

        postBillingWithUndo(
            'tssg_invoice_recurring_skip',
            { invoice_id: invoiceId },
            $btn,
            'Automatic billing will skip the next invoice for this service',
            'tssg_invoice_recurring_skip_undo',
            { invoice_id: invoiceId }
        );
    });

    $(document).on('click', '#tssg-billing-stop-btn', function () {
        var $btn      = $(this);
        var serviceId = $btn.data('service-id');
        if (!serviceId || $btn.prop('disabled')) return;

        postBillingWithUndo(
            'tssg_invoice_recurring_stop',
            { service_id: serviceId },
            $btn,
            'Billing stopped: future invoices will no longer be generated for this service',
            'tssg_invoice_recurring_stop_undo',
            { service_id: serviceId }
        );
    });

    // Shared post for the billing buttons: disable, post, then either
    // follow a redirect (Set Up) or swap the billing region in place
    // with the re-rendered panel (adopt). Buttons are delegated, so the
    // fresh markup is live without re-binding; the one-off modal inside
    // the region is re-bound after each swap.
    function postBilling(action, data, $btn) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Working...');

        TSSGAjax.post(action, data, { silentFail: true })
            .done(function (d) {
                if (d.redirect) {
                    window.location.href = d.redirect;
                    return;
                }
                if (d.html) {
                    $('#tssg-region-service-billing').html(d.html);
                    bindOneOff();
                }
                showJobFeedback(d.message || 'Done.', 'success');
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Action failed.')
                    : 'Network error. Try again.';
                showJobFeedback(msg, 'error');
                $btn.prop('disabled', false).html(originalHtml);
            });
    }

    // Post a billing action that swaps the region, then offer an undo
    // toast that posts the matching reverse action and swaps again.
    function postBillingWithUndo(action, data, $btn, undoMessage, undoAction, undoData) {
        var originalHtml = $btn.html();
        window.TSSGAjax.busyLabel($btn.prop('disabled', true), 'Working...');

        TSSGAjax.post(action, data, { silentFail: true })
            .done(function (d) {
                if (d.html) {
                    $('#tssg-region-service-billing').html(d.html);
                    bindOneOff();
                }

                if (window.TSSGToast && TSSGToast.undo) {
                    TSSGToast.undo({
                        message: undoMessage,
                        // The Undo button fires once and then disables, so
                        // the toast is ours to close from here; without the
                        // dismiss it sits on screen with a dead button until
                        // the page changes.
                        onUndo: function ($toast) {
                            TSSGAjax.post(undoAction, undoData, { silentFail: true })
                                .done(function (u) {
                                    if (u.html) {
                                        $('#tssg-region-service-billing').html(u.html);
                                        bindOneOff();
                                    }
                                    showJobFeedback(u.message || 'Reverted.', 'success');
                                })
                                .fail(function () {
                                    showJobFeedback('Could not undo. Reload the page.', 'error');
                                })
                                .always(function () {
                                    TSSGToast.dismiss($toast);
                                });
                        },
                    });
                } else {
                    showJobFeedback(d.message || 'Done.', 'success');
                }
            })
            .fail(function (res, textStatus) {
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Action failed.')
                    : 'Network error. Try again.';
                showJobFeedback(msg, 'error');
                $btn.prop('disabled', false).html(originalHtml);
            });
    }

    // ----------------------------------------------------------------------
    // One-off charge router modal
    // ----------------------------------------------------------------------
    //
    // No fields: the modal offers up to three choices. "Add and resend"
    // and "Add to next" are plain links to existing invoices (handled by
    // the browser). "Create a separate invoice" posts and redirects to a
    // fresh service-linked invoice. The modal lives inside the billing
    // region, so it is re-bound after each region swap.

    var oneOffApi = null;

    function bindOneOff() {
        var $oneOff = $('#tssg-oneoff-modal');
        if (!$oneOff.length || !window.TSSGFormModal) {
            oneOffApi = null;
            return;
        }

        oneOffApi = TSSGFormModal.bind({
            modal:     $oneOff,
            backdrop:  $('#tssg-oneoff-backdrop'),
            closeBtn:  $('#tssg-oneoff-close'),
            cancelBtn: $('#tssg-oneoff-cancel'),
            feedback:  $('#tssg-oneoff-feedback'),
        });
    }

    bindOneOff();

    $(document).on('click', '#tssg-add-oneoff-btn', function () {
        if (oneOffApi) oneOffApi.open();
    });

    $(document).on('click', '#tssg-oneoff-separate', function () {
        var $btn      = $(this);
        var serviceId = $btn.data('service-id');
        if (!serviceId || $btn.prop('disabled')) return;

        $btn.prop('disabled', true);

        TSSGAjax.post('tssg_invoice_one_off', { service_id: serviceId }, { silentFail: true })
            .done(function (d) {
                if (d.redirect) {
                    window.location.href = d.redirect;
                    return;
                }
                if (oneOffApi) oneOffApi.feedback(d.message || 'Done.', 'success');
            })
            .fail(function (res, textStatus) {
                $btn.prop('disabled', false);
                var msg = textStatus === 'error'
                    ? TSSGAjax.message(res, 'Could not create the invoice.')
                    : 'Network error. Try again.';
                if (oneOffApi) oneOffApi.feedback(msg, 'error');
            });
    });

    // ======================================================================
    // TASKS (CRUD delegated to TSSGLineItems, lifecycle here)
    // ======================================================================

    var $taskSection = $('#tssg-tasks-section');

    if ($taskSection.length && window.TSSGLineItems) {
        TSSGLineItems.init('#tssg-tasks-section');

        $taskSection.on('tssg:li-saved', function (e, detail, $row) {
            if (!detail || !detail.$field) return;
            var field = detail.$field.data('li-field');

            if (field === 'due_date') {
                var val    = detail.$field.val();
                var $badge = $row.find('.tssg-task-due-badge');
                if (val) {
                    var formatted = TSSGDom.formatDateShort(val);
                    if ($badge.length) {
                        $badge.text(formatted);
                    } else {
                        $row.find('.tssg-line-item__title-preview')
                            .after('<span class="tssg-task-due-badge">'
                                + TSSGDom.escapeHtml(formatted) + '</span>');
                    }
                } else {
                    $badge.remove();
                }
            }

            if (field === 'remind') {
                $row.find('.tssg-task-remind-days').toggle(
                    detail.$field.is(':checked')
                );
            }
        });

        // -- Completion toggle (modal prompt on complete)

        $taskSection.on('change', '.tssg-task-toggle', function () {
            var $cb    = $(this);
            var $row   = $cb.closest('.tssg-line-item');
            var taskId = $row.data('item-id');
            if (!taskId) return;

            var isChecking = $cb.prop('checked');

            if (!isChecking) {
                $row.removeClass('is-completed');
                doTaskToggle($cb, $row, taskId);
                return;
            }

            if (window.TSSGModal) {
                $cb.prop('checked', false);
                TSSGModal.confirm({
                    title:        'Task Complete',
                    message:      'Would you like to add completion details (notes, photos, client notification)?',
                    confirmLabel: 'Complete with Details',
                    confirmClass: 'tssg-modal-btn-primary',
                    cancelLabel:  'Quick Complete',
                    onConfirm: function () {
                        window.location.href = 'admin.php?page=tssg-task-edit&id='
                            + taskId + '&focus=completion';
                    },
                    onCancel: function () {
                        $cb.prop('checked', true);
                        $row.addClass('is-completed');
                        doTaskToggle($cb, $row, taskId);
                    },
                });
            } else {
                doTaskToggle($cb, $row, taskId);
            }
        });
    }

    function doTaskToggle($cb, $row, taskId) {
        $cb.prop('disabled', true);
        var prevChecked = $cb.prop('checked');

        TSSGAjax.post('tssg_job_task', {
            action_type: 'toggle',
            task_id:     taskId,
        }, { silentFail: true })
            .done(function (d) {
                $cb.prop('checked', d.is_completed);
                $row.toggleClass('is-completed', d.is_completed);
            })
            .fail(function () {
                $cb.prop('checked', !prevChecked);
                $row.toggleClass('is-completed', !prevChecked);
            })
            .always(function () { $cb.prop('disabled', false); });
    }

    function showJobFeedback(msg, type) {
        TSSGDom.flashFeedback($('#tssg-job-feedback'), msg, type);
    }
});

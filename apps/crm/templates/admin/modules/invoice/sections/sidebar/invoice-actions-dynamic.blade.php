<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-actions-dynamic.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The money-state-sensitive subset of the actions panel: the
    buttons whose visibility depends on payment, refund, and
    credit state. This is the only part of the actions panel that
    is AJAX-refreshed after a money operation, which is why it
    holds no embedded modals or init-based widgets (those stay in
    the stable outer panel). Every trigger here is delegated.

    The wrapper in invoice-actions carries the tier classes
    (module tier), so this partial renders bare grid units:
    buttons, action-item button/hint pairs, and the Recurring
    divider.

    Data: $model plus InvoiceEditController::regionData() keys
    (refundableAmount, hasStripePayments, stripeCardDetail,
    lineItems, availableCredits, availableCreditFormatted,
    onAccountSources, applyCreditAvailableFormatted,
    stripeConfigured, showRecurring, sourceInvoice, recurringId,
    serviceLinked, creditNotesAvailable, creditNotesLocked,
    applicableDeposits, canCancelInvoice).
--}}

{{-- Record Payment --}}
@if($model->canRecordPayment())
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-btn-money tssg-record-payment-btn"
                data-invoice-id="{{ $model->id }}"
                data-balance-due="{{ $model->balance_due ?? 0 }}">
            <span class="dashicons dashicons-money-alt"></span>
            Record Payment
        </button>
        <span class="field-hint">Record a payment received outside of Stripe (cash, check, etc.)</span>
    </div>
@endif

{{-- Accept Card Payment (Stripe, in person) --}}
@if($model->canRecordPayment() && ($stripeConfigured ?? false))
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-btn-money tssg-accept-card-btn"
                data-invoice-id="{{ $model->id }}"
                data-balance-due="{{ $model->balance_due ?? 0 }}">
            <span class="dashicons dashicons-money"></span>
            Accept Card Payment
        </button>
        <span class="field-hint">Take a card payment now through Stripe Checkout</span>
    </div>
@endif

{{-- Issue Refund --}}
@if($model->canRefund())
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-btn-refund tssg-issue-refund-btn"
                data-invoice-id="{{ $model->id }}"
                data-refundable="{{ $refundableAmount ?? 0 }}"
                data-has-stripe="{{ $hasStripePayments ? '1' : '' }}"
                data-card-detail="{{ $stripeCardDetail ?? '' }}">
            <span class="dashicons dashicons-undo"></span>
            Issue Refund
        </button>
        <span class="field-hint">Refund all or part of a payment to the client</span>
    </div>
@endif

{{-- Adjust Invoice --}}
@if($model->canAdjust() && !empty($lineItems))
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-adjust-invoice-btn"
                id="tssg-adjust-invoice-btn"
                data-invoice-id="{{ $model->id }}"
                data-has-stripe="{{ $hasStripePayments ? '1' : '' }}"
                data-card-detail="{{ $stripeCardDetail ?? '' }}">
            <span class="dashicons dashicons-edit"></span>
            Adjust Invoice
        </button>
        <span class="field-hint">Remove line items and process refund for the difference</span>
    </div>
@endif

{{-- Duplicate --}}
@if($model->id)
    <button type="button"
            class="tssg-send-btn"
            id="tssg-invoice-duplicate-btn"
            data-invoice-id="{{ $model->id }}">
        <span class="dashicons dashicons-admin-page"></span>
        Duplicate
    </button>
@endif

{{-- Credit note actions. On the paid build a license without
     credit notes gets the inline lock instead of buttons whose
     handler would refuse; a build that does not carry the module
     draws neither. --}}
@if($model->id && $model->client_id && !$model->isTerminal() && ($creditNotesLocked ?? false))
    @includeIf('admin.partials.license-locked-slot', ['feature' => 'credit_notes'])
@elseif($model->id && $model->client_id && !$model->isTerminal() && ($creditNotesAvailable ?? false))
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-create-credit-btn"
                data-client-id="{{ $model->client_id }}"
                data-invoice-id="{{ $model->id }}">
            <span class="dashicons dashicons-plus-alt2"></span>
            Create Credit Note
        </button>
        <span class="field-hint">Issue a credit to this client for future use</span>
    </div>

    @if(!empty($availableCredits) || !empty($onAccountSources))
        <div class="tssg-action-item">
            <button type="button"
                    class="tssg-send-btn tssg-open-apply-credit-btn"
                    data-invoice-id="{{ $model->id }}">
                <span class="dashicons dashicons-yes-alt"></span>
                Apply Credit
            </button>
            <span class="field-hint">{{ $applyCreditAvailableFormatted ?? ($availableCreditFormatted ?? '$0.00') }} available</span>
        </div>
    @endif
@endif

{{-- Apply Deposit: a deposit this client already has, applied here.
     Outside the credit-note block, since deposits ship in every build;
     the rows exist only when the invoice can take one. --}}
@if(!empty($applicableDeposits))
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-open-apply-deposit-btn"
                data-invoice-id="{{ $model->id }}">
            <span class="dashicons dashicons-vault"></span>
            Apply Deposit
        </button>
        <span class="field-hint">Use a deposit invoice this client already has</span>
    </div>
@endif

{{-- Cancel Invoice: a sent invoice with nothing paid on it, called
     off (InvoiceService::cancel()). invoice.js asks the server for
     the confirm's sentence as the button is pressed, or for the
     sentence that says why this one cannot be cancelled. --}}
@if($canCancelInvoice ?? false)
    <div class="tssg-action-item">
        <button type="button"
                class="tssg-send-btn tssg-btn-danger"
                id="tssg-invoice-cancel-btn"
                data-invoice-id="{{ $model->id }}">
            <span class="dashicons dashicons-dismiss"></span>
            Cancel Invoice
        </button>
        <span class="field-hint">Calls off an invoice that was sent and never paid. It leaves what the client owes and every report, and cannot be undone.</span>
    </div>
@endif

{{-- Recurring actions (source or child proxy) --}}
@if($showRecurring && !$serviceLinked)
    <div class="tssg-action-divider">Recurring</div>

    @if($model->canSkipAsChild())
        <div class="tssg-action-item">
            <button type="button"
                    class="tssg-send-btn tssg-btn-secondary"
                    id="tssg-child-skip-btn"
                    data-invoice-id="{{ $model->id }}">
                <span class="dashicons dashicons-controls-skipforward"></span>
                Skip This Invoice
            </button>
            <span class="field-hint">Cancels this generated invoice without sending it. The next cycle is unaffected.</span>
        </div>
    @endif

    @if($sourceInvoice && $sourceInvoice->canSkip())
        <div class="tssg-action-item">
            <button type="button"
                    class="tssg-send-btn tssg-btn-secondary"
                    id="tssg-recurring-skip-btn"
                    data-invoice-id="{{ $recurringId }}">
                <span class="dashicons dashicons-controls-skipforward"></span>
                Skip Next Cycle
            </button>
            <span class="field-hint">Cancels any unsent upcoming invoice and advances the schedule by one cycle</span>
        </div>
    @endif

    @if($sourceInvoice && $sourceInvoice->canDisableRecurring())
        <div class="tssg-action-item">
            <button type="button"
                    class="tssg-send-btn tssg-btn-danger"
                    id="tssg-recurring-disable-btn"
                    data-invoice-id="{{ $recurringId }}">
                <span class="dashicons dashicons-no"></span>
                Disable Recurring
            </button>
            <span class="field-hint">Stops all future invoice generation. Existing invoices are not affected.</span>
        </div>
    @endif
@endif

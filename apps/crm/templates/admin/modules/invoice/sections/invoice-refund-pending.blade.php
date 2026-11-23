<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-refund-pending.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Pending refund request banner.
    Shown on the invoice edit page for each client refund request
    awaiting approval. A credit refund and a general refund are
    independent requests, so more than one can be open at once and
    each gets its own banner.

    Variables from InvoiceEditController / InvoiceViewRefreshHandler:
      $model             Invoice  the invoice (for the refresh target)
      $pendingRefundRows array    each ['payment' => Payment, 'credit' => ?CreditNote]
      $hasStripePayments bool     whether original payments were Stripe

    The approve/deny buttons carry data-payment-id so refund-modal.js
    resolves the request it belongs to, and data-invoice-id so it can
    refresh the page regions in place.
--}}

@foreach($pendingRefundRows as $row)
    <div class="tssg-notice tssg-notice-refund-pending">
        <span class="dashicons dashicons-warning"></span>
        <div class="tssg-notice-content">
            <strong>Refund Request Pending</strong>
            <p>
                Client requested a refund of {{ $row['payment']->formattedAmount() }}.
                @if($row['credit'])
                    This is an account credit refund ({{ $row['credit']->reference_number }}).
                @endif
                @if($row['payment']->refund_reason)
                    Reason: "{{ $row['payment']->shortReason(100) }}"
                @endif
            </p>
            <div class="tssg-btn-row tssg-refund-pending-actions">
                <button type="button"
                        class="tssg-btn-primary tssg-approve-refund-btn"
                        data-payment-id="{{ $row['payment']->id }}"
                        data-invoice-id="{{ $model->id }}"
                        data-skip-stripe="0">
                    Approve
                </button>
                @if($hasStripePayments)
                    <button type="button"
                            class="tssg-btn-secondary tssg-approve-refund-btn"
                            data-payment-id="{{ $row['payment']->id }}"
                            data-invoice-id="{{ $model->id }}"
                            data-skip-stripe="1">
                        Approve (Outside Stripe)
                    </button>
                @endif
                <button type="button"
                        class="tssg-btn-danger tssg-deny-refund-btn"
                        data-payment-id="{{ $row['payment']->id }}"
                        data-invoice-id="{{ $model->id }}">
                    Deny
                </button>
            </div>
        </div>
    </div>
@endforeach

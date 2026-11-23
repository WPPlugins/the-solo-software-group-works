<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/invoice/invoice-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client-facing invoice page. All formatted strings and
    computed flags come from InvoiceViewController. Payment
    history rows are pre-built as $paymentRows. $carriedInto
    (reference, url) names the later invoice this one's balance
    moved to, where the client pays it; null for any other. A
    cancelled invoice says so in the status bar and above the
    document, so its link never reads as an invoice still due.
--}}

@extends('public.layouts.public')

@section('title', $title)

@section('content')

<div class="iv-wrapper">

    @if($paymentStatus === 'success' && !empty($paymentSettled))
        <div class="iv-payment-banner is-success">
            Thank you! Your payment was received. A receipt is on its way.
        </div>
    @elseif($paymentStatus === 'success')
        <div class="iv-payment-banner is-success">
            Thank you! Your payment is being processed. You will receive a receipt shortly.
        </div>
    @elseif($paymentStatus === 'cancelled')
        <div class="iv-payment-banner is-cancelled">
            Payment was cancelled. You can try again below.
        </div>
    @endif

    <div class="iv-status-bar">
        <span>Invoice from {{ $companyName }}</span>
        @if(!empty($carriedInto))
            <span class="iv-status-badge">Carried to {{ $carriedInto['reference'] }}</span>
        @elseif($invoice->status === 'paid')
            <span class="iv-status-badge is-paid">Paid</span>
        @elseif($invoice->status === 'refunded')
            <span class="iv-status-badge is-refunded">Refunded</span>
        @elseif($invoice->status === 'cancelled')
            <span class="iv-status-badge">Cancelled</span>
        @elseif($invoice->status === 'superseded')
            <span class="iv-status-badge">Replaced</span>
        @elseif($invoice->status === 'partial')
            <span class="iv-status-badge is-partial">Partially Paid</span>
        @elseif($invoice->isOverdue())
            <span class="iv-status-badge is-overdue">Overdue</span>
        @elseif($invoice->due_date)
            <span class="iv-status-badge">Due {{ $dueDateFormatted }}</span>
        @endif
    </div>

    @if(!empty($carriedInto))
        <div class="iv-payment-banner">
            The balance of this invoice is on invoice {{ $carriedInto['reference'] }} now, and is paid there.
            <a href="{!! esc_url($carriedInto['url']) !!}">Open {{ $carriedInto['reference'] }}</a>
        </div>
    @endif

    @if($invoice->status === 'cancelled')
        <div class="iv-payment-banner">
            This invoice was cancelled. Nothing is owed on it.
        </div>
    @endif

    {{-- A superseded invoice's link leads to the invoice that took
         it over (InvoiceViewController). This is the one whose
         successor is gone, which would otherwise read Due. --}}
    @if($invoice->status === 'superseded')
        <div class="iv-payment-banner">
            This invoice was replaced by another. Nothing is owed on it.
        </div>
    @endif

    <div class="iv-document" id="iv-document">
        {{ $documentHtml }}
    </div>

    @if(!empty($paymentRows))
        <div class="iv-payment-history">
            <h3 class="iv-section-title">Payment History</h3>
            @foreach($paymentRows as $row)
                <div class="iv-payment-row {{ $row['isRefund'] ? 'is-refund' : '' }}">
                    <div class="iv-payment-row-left">
                        <span class="iv-payment-amount {{ $row['isRefund'] ? 'is-refund-amount' : '' }}">
                            {{ $row['amountDisplay'] }}
                        </span>
                        <span class="iv-payment-method">
                            {{ $row['methodLabel'] }}
                        </span>
                    </div>
                    <div class="iv-payment-row-right">
                        <span class="iv-payment-date">{{ $row['paidAtFormatted'] }}</span>
                        @if($row['receiptUrl'])
                            <a href="{!! esc_url($row['receiptUrl']) !!}"
                               class="iv-receipt-link"
                               target="_blank">
                                View Receipt
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($canPay && !$invoice->isDeposit())
        @includeIf('public.invoice.partials.invoice-promo')
    @endif

    @if($canPay)
        @if($stripeConfigured)
            <div class="iv-pay-section" id="tssg-invoice-pay-form"
                 data-invoice-id="{{ $invoice->id }}"
                 data-balance-due="{{ $invoice->balance_due }}"
                 data-currency="{{ $invoice->effectiveCurrency() }}"
                 data-ajax-url="{!! esc_url($ajaxUrl) !!}"
                 data-public-token="{{ $invoice->public_token }}">

                <h3 class="iv-section-title">Make a Payment</h3>

                <div class="iv-pay-field">
                    <label for="tssg-pay-amount" class="iv-pay-label">Amount to Pay</label>
                    <div class="iv-pay-amount-wrap">
                        <span class="iv-pay-currency">{{ $currencySymbol }}</span>
                        <input type="number"
                               id="tssg-pay-amount"
                               class="iv-pay-input"
                               placeholder="0.00"
                               step="0.01"
                               min="0.01"
                               max="{{ $invoice->balance_due }}"
                               value="{{ $balanceDueInput }}">
                    </div>
                    <span class="iv-pay-hint" id="tssg-pay-hint">
                        Balance due: {{ $invoice->formattedBalance() }}
                    </span>
                </div>

                <button type="button"
                        class="iv-pay-btn"
                        id="tssg-pay-btn">
                    Pay Invoice
                </button>

                <div class="iv-pay-feedback" id="tssg-pay-feedback" style="display:none"></div>
            </div>

            @if($paymentInstructions !== '')
                <div class="iv-pay-section iv-pay-instructions-section">
                    <h3 class="iv-section-title">Payment Instructions</h3>
                    <p class="iv-pay-instructions">{{ $paymentInstructions }}</p>
                </div>
            @endif
        @else
            <div class="iv-pay-section iv-pay-contact">
                <h3 class="iv-section-title">Payment</h3>
                @if($paymentInstructions !== '')
                    <p class="iv-pay-instructions">{{ $paymentInstructions }}</p>
                @else
                    <p class="iv-pay-contact-msg">
                        To make a payment, please contact {{ $companyName }} directly
                        for available payment options.
                    </p>
                @endif
            </div>
        @endif
    @endif

    @if($showRefundRequest)
        <div class="iv-refund-section">
            <h3 class="iv-section-title">Refund</h3>
            <p class="iv-refund-hint">
                If you need a refund, you can submit a request below.
            </p>
            <button type="button"
                    class="iv-refund-btn"
                    id="tssg-refund-request-trigger"
                    data-invoice-id="{{ $invoice->id }}"
                    data-public-token="{{ $invoice->public_token }}"
                    data-refundable="{{ $refundableAmount }}"
                    data-allow-partial="{{ $allowPartial ? '1' : '0' }}"
                    data-ajax-url="{!! esc_url($ajaxUrl) !!}">
                Request a Refund
            </button>
        </div>

        <div class="iv-modal" id="tssg-refund-modal">
            <div class="iv-modal-backdrop" id="tssg-refund-modal-backdrop"></div>
            <div class="iv-modal-card">
                <div class="iv-modal-header">
                    <span class="iv-modal-title">Request a Refund</span>
                    <button type="button" class="iv-modal-close" id="tssg-refund-modal-close">&times;</button>
                </div>
                <div class="iv-modal-body">
                    @if($allowPartial)
                        <div class="iv-pay-field">
                            <label for="tssg-refund-modal-amount" class="iv-pay-label">Refund Amount</label>
                            <div class="iv-pay-amount-wrap">
                                <span class="iv-pay-currency">{{ $currencySymbol }}</span>
                                <input type="number"
                                       id="tssg-refund-modal-amount"
                                       class="iv-pay-input"
                                       placeholder="0.00"
                                       step="0.01"
                                       min="0.01"
                                       max="{{ $refundableAmount }}"
                                       value="{{ $refundableAmountInput }}">
                            </div>
                            <span class="iv-pay-hint">
                                Maximum refundable: {{ $refundableAmountLabel }}
                            </span>
                        </div>
                    @endif

                    <div class="iv-pay-field">
                        <label for="tssg-refund-modal-reason" class="iv-pay-label">Reason for Refund (optional)</label>
                        <textarea id="tssg-refund-modal-reason"
                                  class="iv-refund-textarea"
                                  rows="3"
                                  placeholder="Please describe why you are requesting a refund..."
                                  maxlength="1000"></textarea>
                    </div>

                    <div class="iv-modal-feedback" id="tssg-refund-modal-feedback" style="display:none"></div>
                </div>
                <div class="iv-modal-footer">
                    <div class="tssg-btn-row">
                        <button type="button" class="iv-modal-btn iv-modal-btn-cancel" id="tssg-refund-modal-cancel">
                            Cancel
                        </button>
                        <button type="button" class="iv-modal-btn iv-modal-btn-submit" id="tssg-refund-modal-submit">
                            Submit Request
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @elseif($showRefundPending)
        <div class="iv-refund-section iv-refund-pending">
            <h3 class="iv-section-title">Refund Request</h3>
            <p class="iv-refund-pending-msg">
                Your refund request has been submitted and is pending review.
                You will be notified of the outcome.
            </p>
        </div>
    @endif

    @if($hasOverpaymentCredit)
        @includeIf('public.invoice.partials.invoice-credit-refund')
    @endif

    {{-- SMS consent, in a partial the free build strips. --}}
    @includeIf('public.partials.sms-consent-slot')

</div>

@endsection

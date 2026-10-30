<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-payment-history.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Payment history panel. The PaymentHistory component
    builds $paymentRows in PHP with every value pre-typed
    and pre-formatted; this blade just renders the markup.

    Only rendered when at least one row exists (the
    component's shouldRender() gates display).
--}}

<x-tssg.sidebar-panel title="Payment History" id="tssg-payment-history-panel">

    <div class="tssg-payment-history">
        @foreach($paymentRows as $row)
            <div class="tssg-payment-entry {{ $row['isRefund'] ? 'is-refund' : '' }}">
                <div class="tssg-payment-entry-row">
                    <span class="tssg-payment-amount {{ $row['isRefund'] ? 'is-negative' : '' }}">
                        {{ $row['amountDisplay'] }}
                    </span>
                    <span class="tssg-payment-method-badge tssg-badge-method-{{ $row['methodKey'] }}">
                        {{ $row['methodLabel'] }}
                    </span>
                </div>

                <div class="tssg-payment-entry-meta">
                    <span class="tssg-payment-date">{{ $row['paidAtFormatted'] }}</span>

                    @if($row['receipt'])
                        <span class="tssg-receipt-actions">
                            <a href="{!! esc_url($row['receipt']['publicUrl']) !!}"
                               target="_blank"
                               class="tssg-link tssg-receipt-link">
                                {{ $row['receipt']['reference'] }}
                            </a>
                            <button type="button"
                                    class="tssg-resend-receipt-btn"
                                    data-receipt-id="{{ $row['receipt']['id'] }}"
                                    title="Resend receipt to client">
                                <span class="dashicons dashicons-controls-repeat"></span>
                                Resend
                            </button>
                        </span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

</x-tssg.sidebar-panel>

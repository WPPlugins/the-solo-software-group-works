<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-overpayment.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Overpayment credit banner.
    Shown on the invoice edit page when this invoice raised account
    credit that is still available to act on. One row per credit, so
    the owner refunds the one they mean rather than whichever is
    oldest. Credits the client has already asked back are dropped by
    the controller; their pending request banner covers those.

    Variables from InvoiceEditController / InvoiceViewRefreshHandler:
      $model                     Invoice  the invoice (refresh target)
      $showOverpaymentBanner     bool     gate
      $overpaymentTotalFormatted string   total available sourced credit
      $overpaymentRows           array    id, reference, amountFormatted, viewUrl

    The row links to the credit rather than carrying its own refund
    button: the credit detail view already owns refund and void, and
    two entry points for the same money invite acting twice.
--}}

@if(!empty($showOverpaymentBanner))
    <div class="tssg-notice tssg-notice-overpayment">
        <span class="dashicons dashicons-money-alt"></span>
        <div class="tssg-notice-content">
            <strong>Account Credit Available</strong>
            <p>
                This invoice raised {{ $overpaymentTotalFormatted }} in account credit.
                Apply it to another invoice, or open it to refund or void it.
                Refunds are recorded only; move the money outside the CRM.
            </p>
            @foreach($overpaymentRows as $row)
                <div class="tssg-overpayment-actions">
                    <a href="{!! esc_url($row['viewUrl']) !!}" class="tssg-linked-record-ref">
                        {{ $row['reference'] }}
                    </a>
                    <span class="tssg-linked-record-amount">{{ $row['amountFormatted'] }}</span>
                    <button type="button"
                            class="tssg-overpayment-manage-btn"
                            data-nav-href="{!! esc_url($row['viewUrl']) !!}">
                        Manage Credit
                    </button>
                </div>
            @endforeach
        </div>
    </div>
@endif

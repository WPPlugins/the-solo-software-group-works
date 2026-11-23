<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-recent-payments.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Payments and credits panel (modules/vendors.md 4): the five
    latest payments, each with its date, amount, method and reference,
    then the five latest credits, each with where it stands, and Void
    on each for a Works Manager through the Expenses module's void
    modal; a voided one stays, marked, since it is history.

    Variables: $recentPayments, $recentCredits (the formatted rows),
    $canVoid
--}}

<x-tssg.sidebar-panel title="Payments and credits" id="tssg-vendor-recent-payments" description="The latest five of each.">
    @forelse($recentPayments as $payment)
        <div class="tssg-vendor-line {{ $payment['voided'] ? 'is-voided' : '' }}" data-payment-id="{{ $payment['id'] }}">
            <span class="tssg-vendor-line-ref">{{ $payment['reference'] }}</span>
            <span class="tssg-vendor-line-date">{{ $payment['date'] }}</span>
            <span class="tssg-vendor-line-amount">
                {{ $payment['amount'] }}
                @if($payment['voided'])
                    <span class="tssg-badge tssg-badge-archived">Voided</span>
                @endif
            </span>
            @if($payment['method'] !== '' || $payment['note'] !== '')
                <span class="tssg-vendor-line-desc">{{ trim($payment['method'] . ' ' . $payment['note']) }}</span>
            @endif
            @if($canVoid && !$payment['voided'])
                <button type="button" class="tssg-bill-void-btn tssg-vendor-line-void" data-kind="payment" data-id="{{ $payment['id'] }}" data-reference="{{ $payment['reference'] }}">Void</button>
            @endif
        </div>
    @empty
        @if($recentCredits === [])
            <p class="tssg-sidebar-empty-state">No payments or credits yet.</p>
        @endif
    @endforelse

    @foreach($recentCredits as $credit)
        <div class="tssg-vendor-line {{ $credit['voided'] ? 'is-voided' : '' }}" data-credit-id="{{ $credit['id'] }}">
            <span class="tssg-vendor-line-ref">{{ $credit['reference'] }}</span>
            <span class="tssg-vendor-line-date">{{ $credit['date'] }}</span>
            <span class="tssg-vendor-line-amount">
                Credit {{ $credit['amount'] }}
                @if($credit['voided'])
                    <span class="tssg-badge tssg-badge-archived">Voided</span>
                @endif
            </span>
            @if($credit['state'] !== '')
                <span class="tssg-vendor-line-desc">{{ $credit['state'] }}</span>
            @endif
            @if($canVoid && !$credit['voided'])
                <button type="button" class="tssg-bill-void-btn tssg-vendor-line-void" data-kind="credit" data-id="{{ $credit['id'] }}" data-reference="{{ $credit['reference'] }}">Void</button>
            @endif
        </div>
    @endforeach
</x-tssg.sidebar-panel>

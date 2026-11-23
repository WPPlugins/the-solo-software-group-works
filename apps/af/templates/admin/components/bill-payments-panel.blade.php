<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/bill-payments-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Payments and credits panel on the bill editor
    (BillPaymentsPanel): what has been put on the bill, Void for a
    Works Manager, and Apply for what the vendor has waiting while the
    bill is open. expenses.js posts the applies and opens the void
    modal; the panel redraws through core's app panel refresh.
--}}

<x-tssg.sidebar-panel title="Payments and credits"
                      id="tssg-bill-payments-panel"
                      :data-attrs="['panel-refresh' => $refreshAction(), 'model-id' => $billId]"
                      description="What has been put on this bill.">
    @forelse($payments as $payment)
        <div class="tssg-bill-line" data-payment-id="{{ $payment['id'] }}">
            <span class="tssg-bill-line-ref">{{ $payment['reference'] }}</span>
            <span class="tssg-bill-line-date">{{ $payment['date'] }}</span>
            <span class="tssg-bill-line-amount">{{ $payment['amount'] }}</span>
            <span class="tssg-bill-line-desc">{{ trim($payment['method'] . ' ' . $payment['note']) }}</span>
            @if($canVoid)
                <button type="button" class="tssg-link tssg-bill-void-btn" data-kind="payment" data-id="{{ $payment['id'] }}" data-reference="{{ $payment['reference'] }}">Void</button>
            @endif
        </div>
    @empty
        @if($credits === [])
            <p class="tssg-sidebar-empty-state">No payments yet.</p>
        @endif
    @endforelse

    @foreach($credits as $credit)
        <div class="tssg-bill-line" data-credit-id="{{ $credit['id'] }}">
            <span class="tssg-bill-line-ref">{{ $credit['reference'] }}</span>
            <span class="tssg-bill-line-date">{{ $credit['date'] }}</span>
            <span class="tssg-bill-line-amount">Credit {{ $credit['amount'] }}</span>
            @if($credit['reason'] !== '')
                <span class="tssg-bill-line-desc">{{ $credit['reason'] }}</span>
            @endif
            @if($canVoid)
                <button type="button" class="tssg-link tssg-bill-void-btn" data-kind="credit" data-id="{{ $credit['id'] }}" data-reference="{{ $credit['reference'] }}">Void</button>
            @endif
        </div>
    @endforeach

    @if($outstanding && ($unapplied !== [] || $available !== []))
        <p class="tssg-bill-apply-heading">Waiting with this vendor</p>
        @foreach($unapplied as $row)
            <div class="tssg-bill-line tssg-bill-apply">
                <span class="tssg-bill-line-ref">{{ $row['label'] }}</span>
                <button type="button" class="tssg-btn tssg-btn-secondary tssg-bill-apply-btn"
                        data-kind="payment" data-id="{{ $row['id'] }}" data-amount="{{ $row['amount'] }}" data-bill-id="{{ $billId }}">Apply</button>
            </div>
        @endforeach
        @foreach($available as $row)
            <div class="tssg-bill-line tssg-bill-apply">
                <span class="tssg-bill-line-ref">{{ $row['label'] }}</span>
                <button type="button" class="tssg-btn tssg-btn-secondary tssg-bill-apply-btn"
                        data-kind="credit" data-id="{{ $row['id'] }}" data-bill-id="{{ $billId }}">Apply</button>
                @if($row['note'] !== '')
                    <span class="tssg-bill-line-desc">{{ $row['note'] }}</span>
                @endif
            </div>
        @endforeach
    @endif
</x-tssg.sidebar-panel>

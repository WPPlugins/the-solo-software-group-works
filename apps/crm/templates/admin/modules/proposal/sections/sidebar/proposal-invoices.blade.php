<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-invoices.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Sidebar panel showing invoices linked to this proposal.
    Displays full invoice and deposit invoice if they exist.
    Data: $linkedInvoices (array of Invoice models) from controller.
--}}

@if(!empty($linkedInvoices))
    <x-tssg.sidebar-panel title="Linked Invoices" id="tssg-proposal-invoices-panel">
        @foreach($linkedInvoices as $inv)
            <div class="tssg-linked-record">
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $inv->id)) !!}"
                   class="tssg-linked-record-ref">
                    {{ $inv->reference_number }}
                </a>
                <span class="tssg-linked-record-meta">
                    @if($inv->isDeposit())
                        Deposit
                    @else
                        Full Invoice
                    @endif
                    <span class="tssg-badge tssg-badge-status-{{ $inv->status }}">{{ $inv->statusLabel() }}</span>
                </span>
                <span class="tssg-linked-record-amount">{{ $inv->formattedTotal() }}</span>
            </div>
        @endforeach
    </x-tssg.sidebar-panel>
@endif

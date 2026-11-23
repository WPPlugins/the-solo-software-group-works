<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-related.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Sidebar panel showing records tied to this invoice.

    Three contexts:
      Deposit chain   -- parent (when deposit) and deposit children (when parent).
      Recurring chain -- source invoice and all generated children.
      Credits         -- every credit note this invoice raised, in any state.

    The credits section is the always-on record. The overpayment banner
    only covers available credits and clears once they are refunded, so
    without this the invoice carries no trace of where the money went.

    Data from controller:
      $parentInvoice      (Invoice|null)  deposit parent
      $depositInvoices    (array)         deposit children
      $recurringSource    (Invoice|null)  recurring source (when viewing a child)
      $recurringChildren  (array)         all children from this recurring chain
      $sourcedCredits     (array)         reference, status, statusLabel,
                                          goodwill, amountFormatted, viewUrl
--}}

@if($parentInvoice || !empty($depositInvoices) || !empty($recurringSource) || !empty($recurringChildren) || !empty($sourcedCredits))
    <x-tssg.sidebar-panel title="Related Records" id="tssg-invoice-related-panel">

        {{-- Deposit chain --}}
        @if($parentInvoice)
            <div class="tssg-linked-record">
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $parentInvoice->id)) !!}"
                   class="tssg-linked-record-ref">
                    {{ $parentInvoice->reference_number }}
                </a>
                <span class="tssg-linked-record-meta">
                    Parent Invoice
                    <span class="tssg-badge tssg-badge-status-{{ $parentInvoice->status }}">{{ $parentInvoice->statusLabel() }}</span>
                </span>
                <span class="tssg-linked-record-amount">{{ $parentInvoice->formattedTotal() }}</span>
            </div>
        @endif

        @foreach($depositInvoices as $dep)
            <div class="tssg-linked-record">
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $dep->id)) !!}"
                   class="tssg-linked-record-ref">
                    {{ $dep->reference_number }}
                </a>
                <span class="tssg-linked-record-meta">
                    Deposit
                    <span class="tssg-badge tssg-badge-status-{{ $dep->status }}">{{ $dep->statusLabel() }}</span>
                </span>
                <span class="tssg-linked-record-amount">{{ $dep->formattedTotal() }}</span>
            </div>
        @endforeach

        {{-- Recurring chain --}}
        @if(!empty($recurringSource) || !empty($recurringChildren))
            @if($parentInvoice || !empty($depositInvoices))
                <div class="tssg-action-divider">Recurring Chain</div>
            @endif

            @if($recurringSource)
                <div class="tssg-linked-record">
                    <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $recurringSource->id)) !!}"
                       class="tssg-linked-record-ref">
                        {{ $recurringSource->reference_number }}
                    </a>
                    <span class="tssg-linked-record-meta">
                        Source
                        <span class="tssg-badge tssg-badge-recurring">Recurring</span>
                    </span>
                </div>
            @endif

            @foreach($recurringChildren as $child)
                <div class="tssg-linked-record {{ $child->id === $model->id ? 'is-current' : '' }}">
                    <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $child->id)) !!}"
                       class="tssg-linked-record-ref">
                        {{ $child->reference_number }}
                    </a>
                    <span class="tssg-linked-record-meta">
                        {{ $child->formattedIssueDate() }}
                        <span class="tssg-badge tssg-badge-status-{{ $child->status }}">{{ $child->statusLabel() }}</span>
                    </span>
                    <span class="tssg-linked-record-amount">{{ $child->formattedTotal() }}</span>
                </div>
            @endforeach
        @endif

        {{-- Credits raised by this invoice --}}
        @if(!empty($sourcedCredits))
            <div class="tssg-action-divider">Credits From This Invoice</div>

            @foreach($sourcedCredits as $credit)
                <div class="tssg-linked-record">
                    <a href="{!! esc_url($credit['viewUrl']) !!}" class="tssg-linked-record-ref">
                        {{ $credit['reference'] }}
                    </a>
                    <span class="tssg-linked-record-meta">
                        <span class="tssg-badge tssg-badge-credit-{{ $credit['status'] }}">{{ $credit['statusLabel'] }}</span>
                        @if(!empty($credit['goodwill']))
                            <span class="tssg-badge tssg-badge-credit-goodwill">Goodwill</span>
                        @endif
                    </span>
                    <span class="tssg-linked-record-amount">{{ $credit['amountFormatted'] }}</span>
                </div>
            @endforeach
        @endif

    </x-tssg.sidebar-panel>
@endif

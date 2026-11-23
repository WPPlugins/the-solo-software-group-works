<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/invoice-ledger-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Ledger panel on the invoice edit page (InvoiceLedgerPanel), on
    core's sidebar, info and activity classes only: the CRM's page
    loads no Books stylesheet.
--}}

<x-tssg.sidebar-panel title="Ledger" id="tssg-invoice-ledger-panel"
                      :data-attrs="['panel-refresh' => 'tssg_af_invoice_ledger_panel', 'model-id' => $invoiceId]">
    @if(!$ready)
        <p class="tssg-sidebar-empty-state">Books isn't set up yet, so nothing has posted.</p>
    @else
        <div class="tssg-info-grid">
            <x-tssg.info-item label="State" type="badge" :badge-class="$stateBadgeClass()" :value="$state" />
            <x-tssg.info-item :label="$receivableLabel" :value="$receivable" />
        </div>

        <p class="tssg-sidebar-description">
            {{ $stateNote }}
            @if($isWaiting())
                Anything Books can't finish shows under Accounting's Posting issues
                @if($unpostedUrl !== '')
                    (<a href="{!! esc_url($unpostedUrl) !!}" class="tssg-activity-link">open it</a>).
                @else
                    .
                @endif
            @endif
        </p>

        {{-- A deposit no live invoice uses: Customer Deposits holds it
             until Apply Deposit moves it to the invoice it pays. --}}
        @if($depositNote !== '')
            <div class="tssg-notice tssg-notice-warning">
                <p>{{ $depositNote }}</p>
            </div>
        @endif

        {{-- A balance carried from one invoice to the next: where the
             receivable went, or what this invoice holds of another's. --}}
        @if($carriedNote !== '')
            <p class="tssg-sidebar-description">{{ $carriedNote }}</p>
        @endif

        @if($entries !== [])
            <div class="tssg-activity-timeline">
                @foreach($entries as $row)
                    <div class="tssg-activity-entry">
                        <div class="tssg-activity-dot"></div>
                        <div class="tssg-activity-content">
                            <span class="tssg-activity-desc">
                                @if($canOpen)
                                    <a href="{!! esc_url($row['url']) !!}" class="tssg-activity-link">{{ $row['reference'] }}</a>
                                @else
                                    {{ $row['reference'] }}
                                @endif
                                {{ $row['kind'] }}
                            </span>
                            <span class="tssg-activity-meta">{{ $row['source'] }} &middot; {{ $row['date'] }}</span>
                            @if($row['deposit'] !== '')
                                <span class="tssg-activity-meta">{{ $row['deposit'] }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="tssg-sidebar-empty-state">No entries yet.</p>
        @endif
    @endif
</x-tssg.sidebar-panel>

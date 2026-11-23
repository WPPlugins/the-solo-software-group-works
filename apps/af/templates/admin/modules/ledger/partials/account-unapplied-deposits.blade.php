<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/account-unapplied-deposits.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Customer Deposits account's list of deposits no live invoice
    uses (modules/ledger.md 4, Unapplied deposits), in the sidebar so it
    stays live while the page is read-only for a Works Manager. The
    Accounting page's pill opens it by its id. Each row links to the CRM
    invoice, where Apply Deposit moves the deposit to the invoice it pays.

    Variables: $deposits, rows of LedgerQuery::unappliedDeposits()
--}}

<x-tssg.sidebar-panel title="Unapplied deposits"
                      id="tssg-account-unapplied-deposits"
                      description="Deposits no invoice uses. Customer Deposits holds each one until it is applied to the invoice it pays: open that invoice in the CRM and use Apply Deposit.">
    @forelse($deposits as $deposit)
        <div class="tssg-ledger-line">
            <a class="tssg-ledger-line-ref tssg-activity-link" href="{!! esc_url($deposit['url']) !!}">{{ $deposit['reference'] }}</a>
            <span class="tssg-ledger-line-date">{{ $deposit['client'] }}</span>
            <span class="tssg-ledger-line-amount">{{ $deposit['amount'] }}</span>
            <span class="tssg-ledger-line-desc">{{ $deposit['reason'] }}</span>
        </div>
    @empty
        <p class="tssg-sidebar-empty-state">Every deposit is applied to an invoice.</p>
    @endforelse
</x-tssg.sidebar-panel>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-recent-expenses.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Expenses panel (modules/vendors.md 4): the five latest expenses
    paid to the vendor, each linking to its expense with its date, its
    category (or Split with the count) and its amount; View all opens
    the Expenses tab filtered to the vendor. Bills and payments have
    their own panels above, so the vendor's whole history is a glance
    down the sidebar. Not drawn on a staff vendor's page, whose money
    is the expenses they fronted, listed by the payment modal.

    Variables: $recentExpenses (the formatted rows), $expenseCount,
    $expensesUrl
--}}

<x-tssg.sidebar-panel title="Expenses" id="tssg-vendor-recent-expenses" description="Paid to them at the time, the latest five.">
    @forelse($recentExpenses as $expense)
        <div class="tssg-vendor-line">
            <a class="tssg-vendor-line-ref tssg-activity-link" href="{!! esc_url($expense['url']) !!}">{{ $expense['reference'] }}</a>
            <span class="tssg-vendor-line-date">{{ $expense['date'] }}</span>
            <span class="tssg-vendor-line-amount">{{ $expense['amount'] }}</span>
            @if($expense['category'] !== '')
                <span class="tssg-vendor-line-desc">{{ $expense['category'] }}</span>
            @endif
        </div>
    @empty
        <p class="tssg-sidebar-empty-state">No expenses yet.</p>
    @endforelse
    @if($expenseCount > count($recentExpenses))
        <p class="tssg-vendor-panel-foot">
            <a class="tssg-link" href="{!! esc_url($expensesUrl) !!}">View all {{ $expenseCount }}</a>
        </p>
    @endif
</x-tssg.sidebar-panel>

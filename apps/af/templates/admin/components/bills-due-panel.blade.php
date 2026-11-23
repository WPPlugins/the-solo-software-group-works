<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/bills-due-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Bills due panel (BillsDuePanel): the bills already overdue and
    then the ones due in the next fourteen days, each group a short
    list under its own total, the sum of both at the foot, on the
    shelf the dashboard's widgets share, and the Bills tab a tap away.
    A group is drawn only while it holds a bill.

    Variables: $canShow, $summary, $overdueRows, $overdueCount,
    $overdueMore, $overdueTotal, $overdueUrl, $rows, $count, $more,
    $upcomingTotal, $upcomingUrl, $total, $billsUrl
--}}

@if($canShow)
    <section class="tssg-bills-due" aria-label="Bills due">
        <header class="tssg-bills-due__header">
            <h2 class="tssg-bills-due__heading">Bills due</h2>
            <p class="tssg-bills-due__subheading">{{ $summary }}</p>
        </header>

        @if($overdueCount > 0)
            <h3 class="tssg-bills-due__group is-late">
                <span>Overdue</span>
                <span class="tssg-bills-due__group-total">{{ $overdueTotal }}</span>
            </h3>
            <ul class="tssg-bills-due__list">
                @foreach($overdueRows as $row)
                    <li class="tssg-bills-due__row is-late">
                        <a href="{!! esc_url($row['url']) !!}" class="tssg-bills-due__link">
                            <span class="tssg-bills-due__vendor">{{ $row['vendor'] }}</span>
                            <span class="tssg-bills-due__reference">{{ $row['reference'] }}</span>
                            <span class="tssg-bills-due__due">{{ $row['due'] }}</span>
                            <span class="tssg-bills-due__balance">{{ $row['balance'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($overdueMore > 0)
                <p class="tssg-bills-due__more">
                    <a href="{!! esc_url($overdueUrl) !!}" class="tssg-link">{{ $overdueMore }} more overdue</a>
                </p>
            @endif
        @endif

        @if($count > 0)
            <h3 class="tssg-bills-due__group">
                <span>Due in the next 14 days</span>
                <span class="tssg-bills-due__group-total">{{ $upcomingTotal }}</span>
            </h3>
            <ul class="tssg-bills-due__list">
                @foreach($rows as $row)
                    <li class="tssg-bills-due__row {{ $row['tone'] === 'today' ? 'is-today' : '' }}">
                        <a href="{!! esc_url($row['url']) !!}" class="tssg-bills-due__link">
                            <span class="tssg-bills-due__vendor">{{ $row['vendor'] }}</span>
                            <span class="tssg-bills-due__reference">{{ $row['reference'] }}</span>
                            <span class="tssg-bills-due__due">{{ $row['due'] }}</span>
                            <span class="tssg-bills-due__balance">{{ $row['balance'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($more > 0)
                <p class="tssg-bills-due__more">
                    <a href="{!! esc_url($upcomingUrl) !!}" class="tssg-link">{{ $more }} more due soon</a>
                </p>
            @endif
        @endif

        <footer class="tssg-bills-due__footer">
            @if($overdueCount + $count > 0)
                <span class="tssg-bills-due__total">
                    <span class="tssg-info-label">Total due</span>
                    <strong>{{ $total }}</strong>
                </span>
            @endif
            <a href="{!! esc_url($billsUrl) !!}" class="tssg-link tssg-link-go tssg-bills-due__all">Open the Bills tab</a>
        </footer>
    </section>
@endif

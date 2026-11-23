<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/bill-status.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill's state above the form: its status once it is counted,
    the badge the Bills tab gives a bill dated before the Books start
    date (modules/setup.md 4), so the bill reads on its own page as it
    does in the list, the payments sentence while payments hold its
    lines, dates and tax, the lock sentence, and the void note. The
    content of #tssg-region-bill-status, swapped by
    BillViewRefreshHandler, which is how the badge comes and goes as
    the bill date crosses the start date.

    Variables: $status, $statusLabel, $fromBefore, $isDraftNow,
    $isVoid, $paymentsNote, $lockNote
--}}

@if($fromBefore || (!$isDraftNow && $statusLabel !== ''))
    <p class="tssg-bill-status">
        @if(!$isDraftNow && $statusLabel !== '')
            <span class="tssg-badge tssg-badge-bill-{{ $status }}">{{ $statusLabel }}</span>
        @endif
        @if($fromBefore)
            <span class="tssg-badge tssg-badge-inactive">From before Books started</span>
        @endif
    </p>
@endif

@if($isVoid)
    <div class="tssg-notice tssg-notice-warning">
        <p>This bill is void. Its entry was reversed, and nothing more posts from it.</p>
    </div>
@elseif($lockNote !== '')
    <div class="tssg-notice tssg-notice-warning">
        <p>{{ $lockNote }}</p>
    </div>
@elseif($paymentsNote !== '')
    <div class="tssg-notice tssg-notice-warning">
        <p>{{ $paymentsNote }}</p>
    </div>
@endif

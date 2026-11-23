<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/month-end-checklist.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Periods tab's month-end section (modules/month-end.md 4): the
    month just ended with every item of Ledger\MonthEnd\Checklist, done
    or with its detail and the link that settles it, then Lock October
    at the end, a Works Admin's. ledger.js posts tssg_af_month_lock,
    asking first through the lock question when anything is open or an
    earlier month would lock with it. Once the month is locked, and
    before the books' first month has ended, the section is one line
    saying when the next checklist opens. The notes press is the
    assistant's and paid, reached through @includeIf.

    Variables: $monthEnd (state 'open', 'locked' or 'none'; with
    'open': month, label, toLabel, alsoLocks, items, open, summary),
    $canLockMonth
--}}

<div class="section tssg-ledger-step" id="tssg-ledger-month-end">
    @if($monthEnd['state'] !== 'open')
        <div class="section-header">
            <h3 class="section-title">Month end</h3>
            <p class="section-hint">{{ $monthEnd['line'] }}</p>
        </div>
    @else
        <div class="section-header">
            <h3 class="section-title">Close {{ $monthEnd['label'] }}</h3>
            <p class="section-hint">{{ $monthEnd['summary'] }} Each line opens the page that settles it.</p>
        </div>

        <ul class="tssg-checklist">
            @foreach($monthEnd['items'] as $item)
                <li class="tssg-check {{ $item['done'] ? 'is-done' : 'is-open' }}">
                    <span class="tssg-badge {{ $item['done'] ? 'tssg-badge-check-done' : 'tssg-badge-check-open' }}">{{ $item['done'] ? 'Done' : 'To do' }}</span>
                    <span class="tssg-check-text">
                        <a class="tssg-check-label" href="{!! esc_url($item['url']) !!}">{{ $item['label'] }}</a>
                        @if($item['detail'] !== '')
                            <span class="tssg-check-detail">{{ $item['detail'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>

        @includeIf('admin.modules.ledger.partials.month-notes', ['month' => $monthEnd['month'], 'label' => $monthEnd['label']])

        @if($canLockMonth)
            <div class="tssg-btn-row tssg-month-lock-row">
                <button type="button"
                        class="tssg-btn tssg-btn-primary tssg-month-lock-btn"
                        data-month="{{ $monthEnd['month'] }}"
                        data-ask="{{ $monthEnd['open'] !== [] || $monthEnd['alsoLocks'] !== '' ? '1' : '0' }}">
                    <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                    Lock {{ $monthEnd['label'] }}
                </button>
            </div>
            <p class="tssg-btn-row-hint">Once it is locked, nothing can be posted on or before {{ $monthEnd['toLabel'] }}. A Works Admin can move the lock date back.</p>
            <p class="tssg-month-lock-feedback field-hint" aria-live="polite"></p>
        @else
            <p class="field-hint">A Works Admin locks {{ $monthEnd['label'] }}.</p>
        @endif
    @endif
</div>

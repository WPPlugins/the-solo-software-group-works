<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/month-end-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Month end panel (MonthEndPanel): the month just ended with only
    the checklist's open items, each a line in the checklist's own look
    linking to the page that settles it, the line that says who locks
    the month for a Works Manager, and the way to the full list on the
    Periods tab, which reads Lock October for a Works Admin once
    nothing is open. On the shelf the dashboard's widgets share.

    Variables: $canShow, $label, $summary, $items, $whoLocks,
    $footLabel, $checklistUrl
--}}

@if($canShow)
    <section class="tssg-month-end" aria-label="Month end">
        <header class="tssg-month-end__header">
            <h2 class="tssg-month-end__heading">Month end: {{ $label }}</h2>
            <p class="tssg-month-end__subheading">{{ $summary }}</p>
        </header>

        @if($items !== [])
            <ul class="tssg-checklist tssg-month-end__list">
                @foreach($items as $item)
                    <li class="tssg-check is-open">
                        <span class="tssg-badge tssg-badge-check-open">To do</span>
                        <span class="tssg-check-text">
                            <a class="tssg-check-label" href="{!! esc_url($item['url']) !!}">{{ $item['label'] }}</a>
                            <span class="tssg-check-detail">{{ $item['detail'] }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        <footer class="tssg-month-end__footer">
            @if($whoLocks !== '')
                <span class="tssg-month-end__who">{{ $whoLocks }}</span>
            @endif
            <a href="{!! esc_url($checklistUrl) !!}" class="tssg-link tssg-link-go tssg-month-end__all">{{ $footLabel }}</a>
        </footer>
    </section>
@endif

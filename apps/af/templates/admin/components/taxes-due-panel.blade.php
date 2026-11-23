<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/taxes-due-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Taxes due panel (TaxesDuePanel): the sales tax returns that
    owe money as a short list, each with its agency, its period, the
    day it is due and what it owes; the returns with nothing to pay
    folded into one line that leads to the Sales tax tab, where they
    file in one step; the total under them, on the shelf the
    dashboard's widgets share. Only a return that is late and owes
    money is drawn in the danger tone.

    Variables: $canShow, $summary, $rows, $owing, $more, $nothing,
    $nothingLine, $total, $taxesUrl
--}}

@if($canShow)
    <section class="tssg-taxes-due" aria-label="Taxes due">
        <header class="tssg-taxes-due__header">
            <h2 class="tssg-taxes-due__heading">Taxes due</h2>
            <p class="tssg-taxes-due__subheading">{{ $summary }}</p>
        </header>

        @if($owing > 0)
            <ul class="tssg-taxes-due__list">
                @foreach($rows as $row)
                    <li class="tssg-taxes-due__row {{ $row['late'] ? 'is-overdue' : '' }}">
                        <a href="{!! esc_url($row['url']) !!}" class="tssg-taxes-due__link">
                            <span class="tssg-taxes-due__agency">{{ $row['agency'] }}</span>
                            <span class="tssg-taxes-due__period">{{ $row['period'] }}</span>
                            <span class="tssg-taxes-due__due">{{ $row['due'] }}</span>
                            <span class="tssg-taxes-due__amount">{{ $row['netDue'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($more > 0)
                <p class="tssg-taxes-due__more">
                    <a href="{!! esc_url($taxesUrl) !!}" class="tssg-link">{{ $more }} more that owe money</a>
                </p>
            @endif
        @endif

        @if($nothing > 0)
            <p class="tssg-taxes-due__nothing">
                {{ $nothingLine }}
                <a href="{!! esc_url($taxesUrl) !!}" class="tssg-link">File them on the Sales tax tab</a>
            </p>
        @endif

        <footer class="tssg-taxes-due__footer">
            @if($owing > 0)
                <span class="tssg-taxes-due__total">
                    <span class="tssg-info-label">Net due</span>
                    <strong>{{ $total }}</strong>
                </span>
            @endif
            <a href="{!! esc_url($taxesUrl) !!}" class="tssg-link tssg-link-go tssg-taxes-due__all">Open the Sales tax tab</a>
        </footer>
    </section>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/chart-donut.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A donut (ChartDonut): four slices at most, each an arc of one
     circle's stroke starting at twelve o'clock, the total in the
     hole and the legend beside the ring. A slice is its own hover
     target. --}}

@if(!$isEmpty())
    <figure class="tssg-chart tssg-chart--donut tssg-chart--{{ $size }}" data-report-chart>
        <svg class="tssg-chart__svg" role="img" width="{{ $box }}" height="{{ $box }}"
             aria-labelledby="{{ $id }}-title {{ $id }}-desc">
            <title id="{{ $id }}-title">{{ $title }}</title>
            <desc id="{{ $id }}-desc">{{ $desc }}</desc>

            <g transform="rotate(-90 {{ $centre }} {{ $centre }})">
                @foreach($slices as $slice)
                    <circle class="tssg-chart__slice {{ $slice['class'] }}" cx="{{ $centre }}" cy="{{ $centre }}" r="{{ $radius }}"
                            stroke-width="{{ $stroke }}" stroke-dasharray="{{ $slice['dash'] }}" stroke-dashoffset="{{ $slice['offset'] }}"
                            aria-label="{{ $slice['aria'] }}"
                            data-chart-label="{{ $slice['tipLabel'] }}" data-chart-tip="{{ $slice['tip'] }}" />
                @endforeach
            </g>

            <text class="tssg-chart__total" x="{{ $centre }}" y="{{ $centre }}" text-anchor="middle">{{ $total }}</text>
            @if(!$isWidget())
                <text class="tssg-chart__total-label" x="{{ $centre }}" y="{{ $centre }}" dy="18" text-anchor="middle">{{ $totalLabel }}</text>
            @endif
        </svg>

        @include('admin.components.partials.chart-legend', ['keyShape' => 'box'])
    </figure>
@endif

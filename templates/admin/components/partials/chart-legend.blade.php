<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/chart-legend.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A chart's legend, drawn for two or more series: a key in the
     series colour beside its name in text ink, so identity never
     rests on colour alone. $keyShape is line for a line chart and
     box for fills. --}}

@if($hasLegend())
    <ul class="tssg-chart__legend">
        @foreach($legend as $entry)
            <li class="tssg-chart__legend-item">
                <span class="tssg-chart__key tssg-chart__key--{{ $keyShape }} {{ $entry['class'] }}" aria-hidden="true"></span>
                {{ $entry['label'] }}
            </li>
        @endforeach
    </ul>
@endif

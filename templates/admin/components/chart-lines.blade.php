<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/chart-lines.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One to four lines over time (ChartLines). The lines sit in a plot
     that stretches to the chart's width while their stroke keeps its
     weight; the end markers and every label sit outside that stretch.
     Each position has a band the pointer only has to be nearest to,
     and report-chart.js moves the crosshair to it. The value scale's
     labels sit in a gutter at the left, which report.css opens. --}}

@if(!$isEmpty())
    <figure class="tssg-chart tssg-chart--lines tssg-chart--{{ $size }} {{ $isScaled() ? 'tssg-chart--scaled' : '' }}" data-report-chart>
        <svg class="tssg-chart__svg" role="img" width="100%" height="{{ $height }}"
             aria-labelledby="{{ $id }}-title {{ $id }}-desc">
            <title id="{{ $id }}-title">{{ $title }}</title>
            <desc id="{{ $id }}-desc">{{ $desc }}</desc>

            @foreach($ticks as $tick)
                <line class="tssg-chart__grid" x1="0" x2="100%" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" />
                <text class="tssg-chart__tick" x="-8" y="{{ $tick['labelY'] }}" text-anchor="end">{{ $tick['label'] }}</text>
            @endforeach
            <line class="tssg-chart__axis" x1="0" x2="100%" y1="{{ $axisY }}" y2="{{ $axisY }}" />

            @foreach($bands as $band)
                <rect class="tssg-chart__hit" x="{{ $band['x'] }}" y="0" width="{{ $band['width'] }}" height="{{ $height }}"
                      data-chart-label="{{ $band['tipLabel'] }}" data-chart-tip="{{ $band['tip'] }}" data-chart-x="{{ $band['centre'] }}" />
                @if(!$isWidget() && !$band['skip'])
                    <text class="tssg-chart__tick {{ $band['thin'] ? 'tssg-chart__tick--thin' : '' }}"
                          x="{{ $band['centre'] }}" y="{{ $band['tickY'] }}" text-anchor="middle">{{ $band['label'] }}</text>
                @endif
            @endforeach

            <line class="tssg-chart__crosshair" x1="0" x2="0" y1="{{ $plotTop }}" y2="{{ $plotTop + $plotHeight }}" style="display:none" />

            <svg x="0" y="{{ $plotTop }}" width="100%" height="{{ $plotHeight }}"
                 viewBox="0 0 {{ $plotUnits }} {{ $plotHeight }}" preserveAspectRatio="none" overflow="visible">
                @foreach($lines as $line)
                    <polyline class="tssg-chart__line {{ $line['class'] }}" points="{{ $line['points'] }}"
                              vector-effect="non-scaling-stroke" aria-label="{{ $line['aria'] }}" />
                @endforeach
            </svg>

            @foreach($lines as $line)
                <circle class="tssg-chart__dot {{ $line['class'] }}" cx="{{ $line['endX'] }}" cy="{{ $line['endY'] }}" r="5" />
                @if($line['short'] !== '')
                    <text class="tssg-chart__value" x="{{ $line['endX'] }}" y="{{ $line['shortY'] }}" text-anchor="end">{{ $line['short'] }}</text>
                @endif
            @endforeach
        </svg>

        @include('admin.components.partials.chart-legend', ['keyShape' => 'line'])
    </figure>
@endif

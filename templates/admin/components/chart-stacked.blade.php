<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/chart-stacked.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Stacked bars (ChartStacked): columns by default, one bar a name
     with horizontal set. The segments are parted by a 2px stroke in
     the surface colour, which is the gap. The band behind a bar is
     the hover target and lists every part. Columns keep a gutter at
     their left for the value scale, which report.css opens. --}}

@if(!$isEmpty())
    <figure class="tssg-chart tssg-chart--stacked tssg-chart--{{ $size }} {{ $isScaled() ? 'tssg-chart--scaled' : '' }}" data-report-chart>
        <svg class="tssg-chart__svg" role="img" width="100%" height="{{ $height }}"
             aria-labelledby="{{ $id }}-title {{ $id }}-desc">
            <title id="{{ $id }}-title">{{ $title }}</title>
            <desc id="{{ $id }}-desc">{{ $desc }}</desc>

            @if($horizontal)
                @foreach($stacks as $stack)
                    <rect class="tssg-chart__hit" x="0" y="{{ $stack['top'] }}" width="100%" height="{{ $stack['row'] }}"
                          data-chart-label="{{ $stack['tipLabel'] }}" data-chart-tip="{{ $stack['tip'] }}" />
                    <text class="tssg-chart__label tssg-chart__label--whole" x="{{ $labelX }}" y="{{ $stack['middle'] }}"
                          text-anchor="end" dominant-baseline="central">{{ $stack['label'] }}</text>
                    <text class="tssg-chart__label tssg-chart__label--clipped" x="{{ $labelX }}" y="{{ $stack['middle'] }}"
                          text-anchor="end" dominant-baseline="central" aria-hidden="true">{{ $stack['clipped'] }}</text>
                @endforeach

                <svg x="{{ $plotX }}" y="0" width="{{ $plotWidth }}" height="{{ $height }}" overflow="visible">
                    @foreach($stacks as $stack)
                        <g class="tssg-chart__mark" aria-label="{{ $stack['aria'] }}">
                            @foreach($stack['segments'] as $segment)
                                <rect class="tssg-chart__segment {{ $segment['class'] }}" x="{{ $segment['x'] }}" y="{{ $stack['y'] }}"
                                      width="{{ $segment['width'] }}" height="{{ $thickness }}" />
                            @endforeach
                        </g>
                        @if($stack['short'] !== '')
                            <text class="tssg-chart__value" x="{{ $stack['shortX'] }}" y="{{ $stack['middle'] }}" dx="6"
                                  dominant-baseline="central">{{ $stack['short'] }}</text>
                        @endif
                    @endforeach
                    <line class="tssg-chart__axis" x1="{{ $zero }}" x2="{{ $zero }}" y1="0" y2="{{ $height }}" />
                </svg>
            @else
                @foreach($ticks as $tick)
                    <line class="tssg-chart__grid" x1="0" x2="100%" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" />
                    <text class="tssg-chart__tick" x="-8" y="{{ $tick['labelY'] }}" text-anchor="end">{{ $tick['label'] }}</text>
                @endforeach

                @foreach($stacks as $stack)
                    <rect class="tssg-chart__hit" x="{{ $stack['bandX'] }}" y="0" width="{{ $stack['bandW'] }}" height="{{ $height }}"
                          data-chart-label="{{ $stack['tipLabel'] }}" data-chart-tip="{{ $stack['tip'] }}" />
                    <g class="tssg-chart__mark" aria-label="{{ $stack['aria'] }}" transform="translate({{ $stack['shift'] }} 0)">
                        @foreach($stack['segments'] as $segment)
                            <rect class="tssg-chart__segment {{ $segment['class'] }}" x="{{ $stack['centre'] }}" y="{{ $segment['y'] }}"
                                  width="{{ $thickness }}" height="{{ $segment['height'] }}" />
                        @endforeach
                    </g>
                    @if($stack['short'] !== '')
                        <text class="tssg-chart__value {{ $stack['dense'] ? 'tssg-chart__value--dense' : '' }}"
                              x="{{ $stack['centre'] }}" y="{{ $stack['shortY'] }}" text-anchor="middle">{{ $stack['short'] }}</text>
                    @endif
                    @if(!$isWidget() && !$stack['skip'])
                        <text class="tssg-chart__tick {{ $stack['thin'] ? 'tssg-chart__tick--thin' : '' }}"
                              x="{{ $stack['centre'] }}" y="{{ $stack['tickY'] }}" text-anchor="middle">{{ $stack['label'] }}</text>
                    @endif
                @endforeach

                {{-- The baseline last, so it runs unbroken under every bar. --}}
                <line class="tssg-chart__axis" x1="0" x2="100%" y1="{{ $axisY }}" y2="{{ $axisY }}" />
            @endif
        </svg>

        @include('admin.components.partials.chart-legend', ['keyShape' => 'box'])
    </figure>
@endif

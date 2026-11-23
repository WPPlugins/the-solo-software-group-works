<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/chart-bars.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Bars from a zero baseline (ChartBars). Every horizontal position
     is a percentage and every vertical one a pixel, so the drawing
     never scales its text. Each bar is a rounded bar with its
     baseline half squared over; the band behind it is the hover
     target and carries the tooltip's data, and is a link where the
     chart's options name what the bar opens. Columns keep a gutter
     at their left for the value scale, which report.css opens. --}}

@if(!$isEmpty())
    <figure class="tssg-chart tssg-chart--bars tssg-chart--{{ $size }} {{ $isScaled() ? 'tssg-chart--scaled' : '' }}" data-report-chart>
        <svg class="tssg-chart__svg" role="img" width="100%" height="{{ $height }}"
             aria-labelledby="{{ $id }}-title {{ $id }}-desc">
            <title id="{{ $id }}-title">{{ $title }}</title>
            <desc id="{{ $id }}-desc">{{ $desc }}</desc>

            @if($horizontal)
                @foreach($bars as $bar)
                    @if($bar['href'] !== '')
                        <a class="tssg-chart__link" href="{!! esc_url($bar['href']) !!}" aria-label="{{ $bar['aria'] }}">
                            <rect class="tssg-chart__hit" x="0" y="{{ $bar['top'] }}" width="100%" height="{{ $bar['row'] }}"
                                  data-chart-label="{{ $bar['tipLabel'] }}" data-chart-tip="{{ $bar['tip'] }}" />
                        </a>
                    @else
                        <rect class="tssg-chart__hit" x="0" y="{{ $bar['top'] }}" width="100%" height="{{ $bar['row'] }}"
                              data-chart-label="{{ $bar['tipLabel'] }}" data-chart-tip="{{ $bar['tip'] }}" />
                    @endif
                    {{-- The name whole on a desk and cut on a phone,
                         where the column that holds it is a third of
                         a narrow screen. --}}
                    <text class="tssg-chart__label tssg-chart__label--whole" x="{{ $labelX }}" y="{{ $bar['middle'] }}"
                          text-anchor="end" dominant-baseline="central">{{ $bar['label'] }}</text>
                    <text class="tssg-chart__label tssg-chart__label--clipped" x="{{ $labelX }}" y="{{ $bar['middle'] }}"
                          text-anchor="end" dominant-baseline="central" aria-hidden="true">{{ $bar['clipped'] }}</text>
                @endforeach

                <svg x="{{ $plotX }}" y="0" width="{{ $plotWidth }}" height="{{ $height }}" overflow="visible">
                    <line class="tssg-chart__axis" x1="{{ $zero }}" x2="{{ $zero }}" y1="0" y2="{{ $height }}" />
                    @foreach($bars as $bar)
                        <g class="tssg-chart__mark {{ $bar['class'] }}" aria-label="{{ $bar['aria'] }}">
                            <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $thickness }}" rx="4" />
                            <rect x="{{ $bar['squareX'] }}" y="{{ $bar['y'] }}" width="{{ $bar['squareW'] }}" height="{{ $thickness }}" />
                        </g>
                        @if($bar['short'] !== '')
                            <text class="tssg-chart__value" x="{{ $bar['shortX'] }}" y="{{ $bar['middle'] }}" dx="{{ $bar['shortDx'] }}"
                                  text-anchor="{{ $bar['anchor'] }}" dominant-baseline="central">{{ $bar['short'] }}</text>
                        @endif
                    @endforeach
                </svg>
            @else
                @foreach($ticks as $tick)
                    <line class="tssg-chart__grid" x1="0" x2="100%" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" />
                    <text class="tssg-chart__tick" x="-8" y="{{ $tick['labelY'] }}" text-anchor="end">{{ $tick['label'] }}</text>
                @endforeach

                @foreach($bars as $bar)
                    @if($bar['href'] !== '')
                        <a class="tssg-chart__link" href="{!! esc_url($bar['href']) !!}" aria-label="{{ $bar['aria'] }}">
                            <rect class="tssg-chart__hit" x="{{ $bar['bandX'] }}" y="0" width="{{ $bar['bandW'] }}" height="{{ $height }}"
                                  data-chart-label="{{ $bar['tipLabel'] }}" data-chart-tip="{{ $bar['tip'] }}" />
                        </a>
                    @else
                        <rect class="tssg-chart__hit" x="{{ $bar['bandX'] }}" y="0" width="{{ $bar['bandW'] }}" height="{{ $height }}"
                              data-chart-label="{{ $bar['tipLabel'] }}" data-chart-tip="{{ $bar['tip'] }}" />
                    @endif
                    <g class="tssg-chart__mark {{ $bar['class'] }}" aria-label="{{ $bar['aria'] }}"
                       transform="translate({{ $bar['shift'] }} 0)">
                        <rect x="{{ $bar['centre'] }}" y="{{ $bar['y'] }}" width="{{ $thickness }}" height="{{ $bar['height'] }}" rx="4" />
                        <rect x="{{ $bar['centre'] }}" y="{{ $bar['squareY'] }}" width="{{ $thickness }}" height="{{ $bar['squareH'] }}" />
                    </g>
                    @if($bar['short'] !== '')
                        <text class="tssg-chart__value {{ $bar['dense'] ? 'tssg-chart__value--dense' : '' }}"
                              x="{{ $bar['centre'] }}" y="{{ $bar['shortY'] }}" text-anchor="middle">{{ $bar['short'] }}</text>
                    @endif
                    @if(!$isWidget() && !$bar['skip'])
                        <text class="tssg-chart__tick {{ $bar['thin'] ? 'tssg-chart__tick--thin' : '' }}"
                              x="{{ $bar['centre'] }}" y="{{ $bar['tickY'] }}" text-anchor="middle">{{ $bar['label'] }}</text>
                    @endif
                @endforeach

                {{-- The baseline last, so it runs unbroken under every bar. --}}
                <line class="tssg-chart__axis" x1="0" x2="100%" y1="{{ $axisY }}" y2="{{ $axisY }}" />
            @endif
        </svg>
    </figure>
@endif

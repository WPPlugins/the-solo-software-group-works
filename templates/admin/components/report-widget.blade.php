<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/report-widget.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A report on the dashboard (ReportWidget), on the shelf the
     dashboard's widgets share: the panel's name, the period its
     figures are for, the report's headline figures as stat cards that
     each open the report, its chart at widget size where the panel
     asked for one, and at its foot the link to the report itself, as
     every panel on the shelf ends on one. Nothing is drawn for a
     person who may not open the report.

     Variables: $canShow, $title, $subheading, $url, $reportTitle,
     $stats, $chartForm, $series, $chartOptions, $currency --}}

@if($canShow)
    <section class="tssg-report-widget" aria-label="{{ $title }}">
        <header class="tssg-report-widget__header">
            <h2 class="tssg-report-widget__heading">
                <a href="{!! esc_url($url) !!}">{{ $title }}</a>
            </h2>
            <p class="tssg-report-widget__subheading">{{ $subheading }}</p>
        </header>

        <x-tssg.stat-strip :stats="$stats" />

        @if($chartForm === 'bars')
            <x-tssg.chart-bars :series="$series" :options="$chartOptions" :title="$title" :currency="$currency" size="widget" />
        @elseif($chartForm === 'lines')
            <x-tssg.chart-lines :series="$series" :options="$chartOptions" :title="$title" :currency="$currency" size="widget" />
        @elseif($chartForm === 'stacked')
            <x-tssg.chart-stacked :series="$series" :options="$chartOptions" :title="$title" :currency="$currency" size="widget" />
        @elseif($chartForm === 'donut')
            <x-tssg.chart-donut :series="$series" :options="$chartOptions" :title="$title" :currency="$currency" size="widget" />
        @endif

        <footer class="tssg-report-widget__foot">
            <a href="{!! esc_url($url) !!}" class="tssg-link tssg-link-go">Open {{ $reportTitle }}</a>
        </footer>
    </section>
@endif

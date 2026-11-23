<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/reports/report-page.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One report (REPORTS.md): the back link to its tab, the toolbar,
    the headline figures as stat cards, the chart, the table and the
    notes. Every figure comes from
    the ReportRun the controller was handed by ReportRunner; the page
    works nothing out.

    Variables from ReportsController::report():
      $run        (ReportRun) the report as run: class, request, result
      $backUrl    (string)    the index on this report's tab
      $backLabel  (string)    that tab's name
      $stats      (array)     the headline figures, as StatStrip's stats
      $chartForm  (string)    bars, lines, stacked or donut; '' for a table alone
      $notes      (array)     the report's one-line footnotes
      $downloads  (array)     the downloads the report offers: label, icon, url
      $printUrl   (string)    the same view as a printed sheet; '' for a package
      $explain    (?array)    what the Explain region is drawn with; null for none
      $panel      (?array)    a panel of the report's own app: view, data; null for none
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', $pageTitle)

@section('content')

    <div class="tssg-report">

        <div class="tssg-report-head">
            <a href="{!! esc_url($backUrl) !!}" class="tssg-view-tab-link">
                <x-tssg.icon name="back" />
                {{ $backLabel }}
            </a>

            {{-- A download is a link on the export nonce: whoever
                 may open the report may take its file. Each action
                 wears its icon, and report.css draws them all at the
                 width of the widest. --}}
            <div class="tssg-report-actions">
                @foreach($downloads as $download)
                    <a href="{!! esc_url($download['url']) !!}" class="tssg-btn tssg-btn-secondary">
                        <span class="dashicons {{ $download['icon'] }}" aria-hidden="true"></span>
                        {{ $download['label'] }}
                    </a>
                @endforeach
                {{-- The sheet opens in a tab of its own and brings up
                     the browser's print dialog, which saves the PDF. --}}
                @if($printUrl !== '')
                    <a href="{!! esc_url($printUrl) !!}" class="tssg-btn tssg-btn-secondary" target="_blank" rel="noopener">
                        <span class="dashicons dashicons-printer" aria-hidden="true"></span>
                        Print
                    </a>
                @endif
            </div>
        </div>

        <hr class="wp-header-end">

        <x-tssg.report-toolbar :run="$run" />

        <x-tssg.stat-strip :stats="$stats" />

        {{-- The chart, where the report declares a form. The table
             under it holds every value the chart draws. --}}
        @if($chartForm === 'bars')
            <x-tssg.chart-bars :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'lines')
            <x-tssg.chart-lines :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'stacked')
            <x-tssg.chart-stacked :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'donut')
            <x-tssg.chart-donut :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @endif

        <x-tssg.report-table :result="$run->result" :currency="$run->request->currency" />

        @if($notes !== [])
            <ul class="tssg-report-notes">
                @foreach($notes as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif

        {{-- Explain is paid: the partial ships with the AI tree, so
             the free build's report ends at its notes. --}}
        @if($explain !== null)
            @includeIf('admin.modules.reports.partials.report-explain', ['explain' => $explain])
        @endif

        {{-- A report's own panel (AbstractReport::panel()), the
             app's view under the app's own name: reached the same
             way, since a panel may be paid where its report is not. --}}
        @if($panel !== null)
            @includeIf($panel['view'], $panel['data'])
        @endif

    </div>

@endsection

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/reports/report-print.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One report as a printed sheet (REPORTS.md, Export): the business,
    the report's title, its period and basis, the day it was printed,
    the headline figures, the chart, the table and the notes. The same
    ReportRun as the page, with no toolbar, no action and no link.

    Variables from ReportsController::printSheet():
      $run           (ReportRun) the report as run
      $businessName  (string)    the company's name, else the site's
      $periodLine    (string)    the period, the basis and what it is compared with
      $printedOn     (string)    today, in words
      $stats         (array)     the headline figures, with no links
      $chartForm     (string)    bars, lines, stacked or donut; '' for a table alone
      $notes         (array)     the report's one-line footnotes
      $wide          (bool)      seven columns or more: printed across the sheet
--}}

@extends('admin.layouts.print')

@section('title', $pageTitle)

@section('content')

    <main class="tssg-report tssg-report-sheet{{ $wide ? ' tssg-report-sheet--wide' : '' }}">

        <header class="tssg-report-sheet__head">
            <p class="tssg-report-sheet__business">{{ $businessName }}</p>
            <h1 class="tssg-report-sheet__title">{{ $pageTitle }}</h1>
            <p class="tssg-report-sheet__period">{{ $periodLine }}</p>
            <p class="tssg-report-sheet__printed">Printed {{ $printedOn }}</p>
        </header>

        <x-tssg.stat-strip :stats="$stats" />

        @if($chartForm === 'bars')
            <x-tssg.chart-bars :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'lines')
            <x-tssg.chart-lines :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'stacked')
            <x-tssg.chart-stacked :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @elseif($chartForm === 'donut')
            <x-tssg.chart-donut :series="$run->result->chart" :options="$run->result->chartOptions" :title="$pageTitle" :currency="$run->request->currency" />
        @endif

        <x-tssg.report-table :result="$run->result" :currency="$run->request->currency" :links="false" />

        @if($notes !== [])
            <ul class="tssg-report-notes">
                @foreach($notes as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif

    </main>

@endsection

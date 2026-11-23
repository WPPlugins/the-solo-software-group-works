<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/reports/reports-index.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Reports page with no report chosen (REPORTS.md): the active
    app's reports the person may open, under the tabs their groups
    make, each a card with its icon, its title, the one line that
    says what it answers and, under that, what it takes: how it is
    dated, the two bases, a comparison. Tab switching is a page
    reload with ?tab=, through the shared x-tssg.list-nav, as on the
    Logs hub. No pills and no Add New: nothing here is a record.

    Variables from ReportsController::index():
      $tabs       (array)  tab key => [label], only the tabs that hold a report the person may open
      $tabCounts  (array)  tab key => how many reports it holds
      $activeTab  (string) the open tab, '' when there is none
      $cards      (array)  the open tab's reports: title, description, icon, facts, url
--}}

@extends('admin.layouts.admin-list')

@section('pageTitle', 'Reports')

@section('content')

    <x-tssg.list-nav
        page-slug="tssg-reports"
        :tabs="$tabs"
        :active-tab="$activeTab"
        :tab-counts="$tabCounts"
        aria-label="Report group" />

    <hr class="wp-header-end">

    @if($cards === [])
        <p class="tssg-report-empty">Nothing to report on here yet.</p>
    @else
        <div class="tssg-report-index">
            @foreach($cards as $card)
                <a href="{!! esc_url($card['url']) !!}" class="tssg-report-card">
                    <span class="tssg-report-card__icon" aria-hidden="true">
                        <x-tssg.icon :name="$card['icon']" />
                    </span>
                    <span class="tssg-report-card__text">
                        <span class="tssg-report-card__title">{{ $card['title'] }}</span>
                        @if($card['description'] !== '')
                            <span class="tssg-report-card__line">{{ $card['description'] }}</span>
                        @endif
                        @if($card['facts'] !== [])
                            <span class="tssg-report-card__facts">
                                @foreach($card['facts'] as $fact)
                                    <span class="tssg-report-card__fact">{{ $fact }}</span>
                                @endforeach
                            </span>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>
    @endif

@endsection

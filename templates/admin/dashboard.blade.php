<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/dashboard.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The dashboard. Extends admin.blade.php so the header, modal, and
    image lightbox are rendered exactly like every other admin page.

    The calendar widget opens the content, so on a phone the day's
    schedule is the first thing under the header. The notices above
    it (what's new, license, setup checklist, profile pointer) each go
    quiet once dealt with, so on a set-up site nothing sits between
    the two. The
    header carries the brand, so the page draws no lockup or
    greeting of its own.

    Under the widget, the active app's panels (the CRM's Feedback
    widget, Testimonials + Surveys at a glance, in a partial the free
    build strips). Then the module launcher: the app's card groups
    and core's Tools group, each card linking into a module with that
    module's line icon, matching the header. On a phone everything is
    one column; from 1100px the launcher moves into a narrow column
    beside the widget.

    The groups arrive already filtered to the account's tier and to
    the modules this build carries, the way the header nav is, so a
    card is never drawn for a page WordPress would refuse. A card
    the license does not cover is drawn locked and still opens the
    module's locked page; its padlock lives in a partial the free
    build strips, since a lock can only happen on a paid install.
    The free build's Pro card carries a star instead. An account
    with no group at all gets the main column alone, and the empty
    launcher stays hidden.

    Variables from DashboardController::render():
      $pageTitle  (string) 'Dashboard'
      $panels     (array)  the active app's panel views, in order
      $tileGroups (array)  [label, tiles: [slug, label, icon, url,
                            locked, pro, primary, feature, tier]]
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="dashboard"
        title="Dashboard"
    />
@endsection

@section('notices')
    <x-tssg.whats-new />
    @includeIf('admin.partials.dashboard-license-notice')
    <x-tssg.setup-checklist />
    <x-tssg.profile-pointer />
@endsection

@section('content')

    <div class="tssg-dashboard{{ $tileGroups === [] ? ' tssg-dashboard--solo' : '' }}">

        <div class="tssg-dashboard__main">

            <x-tssg.calendar-dashboard-widget />

            {{-- The active app's panels; a view the build strips
                 (the CRM's feedback widget on the free build) prints
                 nothing. --}}
            @foreach($panels as $panel)
                @includeIf($panel)
            @endforeach

        </div>

        <aside class="tssg-dashboard__modules" aria-label="Modules" @if($tileGroups === []) hidden @endif>
            @foreach($tileGroups as $group)
                <div class="tssg-dashboard__group">
                    <h2 class="tssg-dashboard__group-label">{{ $group['label'] }}</h2>
                    <div class="tssg-dashboard__grid">
                        @foreach($group['tiles'] as $tile)
                            <a href="{!! esc_url($tile['url']) !!}"
                               class="tssg-dashboard-card{{ $tile['primary'] ? ' tssg-dashboard-card--primary' : '' }}{{ $tile['locked'] ? ' tssg-dashboard-card--locked' : '' }}{{ $tile['pro'] ? ' tssg-dashboard-card--pro' : '' }}">
                                @if($tile['locked'])
                                    @includeIf('admin.partials.dashboard-tile-locked', ['tile' => $tile])
                                @endif
                                @if($tile['pro'])
                                    <span class="tssg-dashboard-card__star dashicons dashicons-star-filled" aria-hidden="true"></span>
                                @endif
                                <x-tssg.icon :name="$tile['icon']" />
                                <span class="tssg-dashboard-card__label">{{ $tile['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </aside>

    </div>

@endsection

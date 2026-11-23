<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/dashboard.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The dashboard. Extends admin.blade.php so the header, modal, and
    image lightbox are rendered exactly like every other admin page.

    The notices (what's new, license, setup checklist, an app waiting
    to be set up, profile pointer) each go quiet once dealt with, so
    on a set-up site nothing sits between the header and the first
    panel. The header carries the brand, so the page draws no lockup
    or greeting of its own.

    Then the active app's panels, core's calendar widget among them,
    in the order the person keeps (DashboardLayout, APPS.md
    Dashboard): a pinned panel first (Books' setup card), then the
    rest, each drawn by x-tssg.dashboard-panel, which leaves out a
    panel with nothing for the person and a view the build strips.
    Arrange stands at the right of the title bar, through the
    header's actions slot, and dashboard-arrange.js shows it where
    two or more panels are drawn: it folds each panel to its bar,
    turns into Done, moves the bars the way line items move and
    saves each move. Reset joins it while the order is the person's
    own, and a line over the folded list says how. Nothing of it
    sits at the foot of the page, under the assistant's button.

    Then the module launcher: the app's card groups and core's Tools
    group, each card linking into a module with that module's line
    icon, matching the header. On a phone everything is one column;
    from 1100px the launcher moves into a narrow column beside the
    panels.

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
      $pageTitle   (string) 'Dashboard'
      $app         (string) the active app's slug, posted with a move
      $pinned      (array)  the pinned panels, in the app's order
      $panels      (array)  the movable panels, in the person's order
                            [key, label, view, pinned, default]
      $customOrder (bool)   whether that order is the person's own
      $tileGroups  (array)  [label, tiles: [slug, label, icon, url,
                            locked, pro, primary, feature, tier]]
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="dashboard"
        title="Dashboard"
    >
        {{-- The context bar's own action buttons, as Export and Import
             stand on a list. Arrange carries both of its faces, each an
             icon and its word, in one cell, so it keeps one width as it
             turns into Done and either face sits centered. --}}
        <x-slot:actions>
            <button type="button"
                    class="tssg-list-action-btn tssg-arrange-btn"
                    data-arrange-reset
                    title="{{ __('Reset to default', 'the-solo-software-group-works') }}"
                    aria-label="{{ __('Reset to default', 'the-solo-software-group-works') }}"
                    hidden>
                <span class="dashicons dashicons-undo" aria-hidden="true"></span>
                <span class="tssg-list-action-label">{{ __('Reset', 'the-solo-software-group-works') }}</span>
            </button>
            <button type="button"
                    class="tssg-list-action-btn tssg-arrange-btn tssg-arrange-toggle"
                    data-arrange-toggle
                    hidden>
                <span class="tssg-arrange-toggle__face">
                    <span class="dashicons dashicons-move" aria-hidden="true"></span>
                    <span class="tssg-list-action-label">{{ __('Arrange', 'the-solo-software-group-works') }}</span>
                </span>
                <span class="tssg-arrange-toggle__face">
                    <span class="dashicons dashicons-yes" aria-hidden="true"></span>
                    <span class="tssg-list-action-label">{{ __('Done', 'the-solo-software-group-works') }}</span>
                </span>
            </button>
        </x-slot:actions>
    </x-tssg.admin-header>
@endsection

@section('notices')
    <x-tssg.whats-new />
    @includeIf('admin.partials.dashboard-license-notice')
    <x-tssg.setup-checklist />
    <x-tssg.app-setup-offer />
    <x-tssg.profile-pointer />
@endsection

@section('content')

    <div class="tssg-dashboard{{ $tileGroups === [] ? ' tssg-dashboard--solo' : '' }}">

        <div class="tssg-dashboard__main">

            @foreach($pinned as $panel)
                <x-tssg.dashboard-panel :panel="$panel" />
            @endforeach

            <p class="tssg-dashboard__arrange-hint">{{ __('Drag a panel by its handle. Each move is saved as you make it, for you alone.', 'the-solo-software-group-works') }}</p>

            <div class="tssg-dashboard__panels" data-app="{{ $app }}" data-custom="{{ $customOrder ? '1' : '0' }}">
                @foreach($panels as $panel)
                    <x-tssg.dashboard-panel :panel="$panel" />
                @endforeach
            </div>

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

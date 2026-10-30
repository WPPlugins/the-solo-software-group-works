<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/app-grid.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The panel of the app grid: the Dashboard, then one tile per app
    the person may enter. The disclosure that opens it belongs to
    the including template (the brand tile, or the first row of the
    mobile nav menu); this is only its contents, so both open the
    same grid. On phones the panel is a bottom sheet behind a
    backdrop, which header.js closes on tap.

    Variables (from AppGrid):
      $placement    (string) brand or menu, tagged on the panel for header.css
      $dashboardUrl (string)
      $tiles        (array)  [slug, label, icon, pitch, state, url, tier]
--}}

<div class="tssg-app-grid-backdrop" data-app-grid-close aria-hidden="true"></div>

<div class="tssg-app-grid tssg-app-grid-{{ $placement }}" role="menu" aria-label="Apps">
    <span class="tssg-app-grid-handle" aria-hidden="true"></span>

    <a href="{!! esc_url($dashboardUrl) !!}" class="tssg-app-tile tssg-app-tile-home" role="menuitem">
        <x-tssg.icon name="dashboard" />
        <span class="tssg-app-tile-label">Dashboard</span>
        <span class="tssg-app-tile-pitch">Your day, across every app.</span>
    </a>

    @foreach($tiles as $tile)
        <a href="{!! esc_url($tile['url']) !!}"
           class="tssg-app-tile is-{{ $tile['state'] }}"
           role="menuitem"
           @if($tile['state'] === 'active') aria-current="true" @endif>
            @if($tile['state'] === 'locked')
                @includeIf('admin.partials.dashboard-tile-locked', ['tile' => $tile])
            @endif
            <x-tssg.icon :name="$tile['icon']" />
            <span class="tssg-app-tile-label">{{ $tile['label'] }}</span>
            <span class="tssg-app-tile-pitch">{{ $tile['pitch'] }}</span>
        </a>
    @endforeach
</div>

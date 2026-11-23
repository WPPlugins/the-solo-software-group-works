<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/stat-strip.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Compact stat cards row. Cards link or stay static
    depending on whether `href` was provided. Tone class
    drives the accent color (gold/teal/red/grey).
--}}

@if($hasStats())
    <div class="tssg-stat-strip" role="group" aria-label="Summary statistics">
        @foreach($stats as $stat)

            @if($stat['href'])
                <a href="{!! esc_url($stat['href']) !!}"
                   class="tssg-stat-card tssg-stat-tone-{{ $stat['tone'] }} is-link">
                    @include('admin.components.stat-strip-card', ['stat' => $stat])
                </a>
            @else
                <div class="tssg-stat-card tssg-stat-tone-{{ $stat['tone'] }}">
                    @include('admin.components.stat-strip-card', ['stat' => $stat])
                </div>
            @endif

        @endforeach
    </div>
@endif

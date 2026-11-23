<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/stat-strip-card.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Inner contents of a single stat card. Shared by
    the link and div variants in stat-strip.blade.php
    so the markup stays single-source.
--}}

@if($stat['icon'])
    <span class="tssg-stat-icon dashicons {{ $stat['icon'] }}" aria-hidden="true"></span>
@endif

<span class="tssg-stat-text">
    <span class="tssg-stat-label">{{ $stat['label'] }}</span>
    <span class="tssg-stat-value">{{ $stat['value'] }}</span>
    @if($stat['sub'])
        <span class="tssg-stat-sub">{{ $stat['sub'] }}</span>
    @endif
</span>

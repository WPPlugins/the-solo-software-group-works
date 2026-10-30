<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/info-item.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A non-empty $link wraps the rendered value in an anchor so
     callers can pass a possibly-empty URL without branching. --}}

@if($value !== null && $value !== '')
<div class="tssg-info-item {{ $fullWidth ? 'tssg-info-full' : '' }}">
    <span class="tssg-info-label">{{ $label }}</span>

    @if($hasLink())<a href="{!! esc_url($link) !!}" class="tssg-info-link">@endif

    @if($type === 'badge')
        <span class="tssg-badge {{ $badgeClass }}"
              @if($valueId) id="{{ $valueId }}" @endif>{{ $value }}</span>

    @elseif($type === 'date')
        <span class="tssg-info-value {{ $dangerIf ? 'tssg-text-danger' : '' }}"
              @if($valueId) id="{{ $valueId }}" @endif>
            {{ $formattedDate() }}
        </span>

    @elseif($type === 'code')
        <code class="tssg-info-slug">{{ $value }}</code>

    @elseif($type === 'currency')
        <span class="tssg-info-value"
              @if($valueId) id="{{ $valueId }}" @endif>{{ $formattedCurrency() }}</span>

    @else
        <span class="tssg-info-value"
              @if($valueId) id="{{ $valueId }}" @endif>{{ $value }}</span>

    @endif

    @if($hasLink())</a>@endif
</div>
@endif

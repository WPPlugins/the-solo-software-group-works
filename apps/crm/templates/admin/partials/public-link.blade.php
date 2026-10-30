<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/public-link.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Public link panel. Renders the wrap unconditionally so doc-send.js can
    populate href/text and remove the hidden attribute when a send returns
    a URL for the first time, instead of building HTML in JS.
--}}

<div class="tssg-public-link-wrap" @if(empty($url ?? null)) hidden @endif>
    <span class="tssg-info-label">Public Link</span>
    <div class="tssg-public-link-row">
        <a href="{!! esc_url($url ?? '#') !!}" target="_blank" class="tssg-public-link">
            {{ $url ?? '' }}
        </a>
        <button type="button"
                class="tssg-copy-link-btn"
                data-url="{!! esc_url($url ?? '') !!}"
                title="Copy link">
            <span class="dashicons dashicons-admin-page"></span>
        </button>
    </div>
</div>

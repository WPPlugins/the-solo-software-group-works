<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/flash-notice.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One-shot result notice after a redirect.

    $flashNotice is the payload from FlashNotices::pull(), or an
    empty array when nothing is pending. Carries no wp-admin
    classes: this plugin suppresses core notice styling, so a
    .notice here would render as an invisible 8px gap.

    dismissible.js fades it after a hold, and cancels the timer
    while the pointer or focus is inside so a long result stays
    readable.
--}}

@if(!empty($flashNotice['headline'] ?? ''))
    <div class="tssg-flash-notice tssg-flash-notice--{{ $flashNotice['tone'] ?? 'success' }}"
         role="status"
         aria-live="polite">

        <p class="tssg-flash-notice__headline">{{ $flashNotice['headline'] }}</p>

        @if(!empty($flashNotice['details']))
            <ul class="tssg-flash-notice__details">
                @foreach($flashNotice['details'] as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        @endif

        @if(!empty($flashNotice['link']))
            <a class="tssg-flash-notice__link"
               href="{!! esc_url($flashNotice['link']['url']) !!}">
                {{ $flashNotice['link']['label'] }}
            </a>
        @endif
    </div>
@endif

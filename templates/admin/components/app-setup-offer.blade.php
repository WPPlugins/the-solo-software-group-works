<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/app-setup-offer.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered by TSSG\Works\Components\AppSetupOffer: one card for
    each app that waits to be set up, in the shared notice shell.
    Set up opens the app's wizard. Not now is posted by
    app-setup-offer.js, which then follows the address the handler
    answers; it is the whole site's answer, so the button says what
    it does in a line of its own.
--}}

@foreach($offers as $offer)
    <div class="tssg-notice tssg-notice-info tssg-app-setup-offer"
         data-app-setup-offer="{{ $offer['slug'] }}">

        <div class="tssg-notice-title">
            <span class="dashicons dashicons-admin-plugins"></span>
            <strong>{{ sprintf(__('%s is ready to set up', 'the-solo-software-group-works'), $offer['name']) }}</strong>
        </div>

        @if($offer['line'] !== '')
            <p class="tssg-notice-body">{{ $offer['line'] }}</p>
        @endif

        <p class="tssg-notice-actions">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($offer['url']) !!}">
                {{ sprintf(__('Set up %s', 'the-solo-software-group-works'), $offer['label']) }}
            </a>
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    data-app-setup-decline>
                {{ __('Not now', 'the-solo-software-group-works') }}
            </button>
        </p>

        <p class="description">
            {{ sprintf(__('Not now takes this card away for everyone. %s stays in the app grid, and opening it starts setup.', 'the-solo-software-group-works'), $offer['label']) }}
        </p>
    </div>
@endforeach

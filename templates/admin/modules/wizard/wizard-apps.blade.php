<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-apps.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4: apps. One card per installed app with its pitch, so a
    new site learns there is more than the CRM, and a link into
    the app's own setup where it has one. Informational: it writes
    nothing, so the footer offers no separate Skip.

    Variables:
      $apps (array) [slug, label, pitch, icon, setupUrl, setupDone]
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">{{ __('Your apps', 'the-solo-software-group-works') }}</h2>
    <p class="tssg-wizard-step-lead">
        {{ __('Works is a suite. Each app has its own place in the header; switch between them from the brand tile.', 'the-solo-software-group-works') }}
    </p>

    @foreach($apps as $app)
        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">
                <x-tssg.icon :name="$app['icon']" />
                {{ $app['label'] }}
            </h3>
            <p>{{ $app['pitch'] }}</p>
            @if($app['setupUrl'] !== '')
                <p>
                    <a href="{!! esc_url($app['setupUrl']) !!}" class="tssg-btn tssg-btn-secondary">
                        @if($app['setupDone'])
                            {{ __('Review setup', 'the-solo-software-group-works') }}
                        @else
                            {{ __('Set up now', 'the-solo-software-group-works') }}
                        @endif
                    </a>
                </p>
            @endif
        </div>
    @endforeach

    <footer class="tssg-wizard-footer">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-wizard-back>
            {{ __('Back', 'the-solo-software-group-works') }}
        </button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>

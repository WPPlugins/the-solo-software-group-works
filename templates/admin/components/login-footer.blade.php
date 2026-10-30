<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/login-footer.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Below the branded login card, outside #login: core closes that
    div before the login_footer hook fires.

    Variables from LoginFooter::viewData():
      $helpText   (string) who to ask, '' on the reset screens
      $siteLabel  (string) "Visit {site}"
      $siteUrl    (string) this site's home
      $privacyUrl (string) '' when the site has no privacy page
--}}

<div class="tssg-login-footer">
    @if($helpText !== '')
        <p class="tssg-login-help">{{ $helpText }}</p>
    @endif

    <p class="tssg-login-links">
        <a href="{!! esc_url($siteUrl) !!}">{{ $siteLabel }}</a>

        @if($privacyUrl !== '')
            <span class="tssg-login-sep" aria-hidden="true">&middot;</span>
            <a href="{!! esc_url($privacyUrl) !!}">{{ __('Privacy', 'the-solo-software-group-works') }}</a>
        @endif
    </p>
</div>

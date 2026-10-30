<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/login-brand.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Top of the branded login card. Carries the page's only h1, since
    core's is hidden by login.css.

    Variables from LoginBrand::viewData():
      $logoUrl   (string) company logo, '' when none is set
      $brandName (string) company name, falling back to site title
      $heading   (string) task line for the current wp-login action
--}}

<div class="tssg-login-brand">
    @if($logoUrl !== '')
        <img class="tssg-login-logo"
             src="{!! esc_url($logoUrl) !!}"
             alt="{{ $brandName }}" />
    @else
        <span class="tssg-login-wordmark">{{ $brandName }}</span>
    @endif

    <h1 class="tssg-login-heading">{{ $heading }}</h1>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/partials/result-card.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Shared result card for public confirmation/error pages.

    Used by: verify-result, proposal-accepted, proposal-rejected,
    proposal-error, and any future public result pages.

    Variables:
      $icon      -- literal icon character (✓, ✗ or !), printed escaped
      $iconClass -- 'success' | 'error' | 'neutral'
      $heading   -- card heading text
      $message   -- card body text
      $actionUrl   -- optional link the card leads to (a pay page)
      $actionLabel -- that link's button text
      $companyName -- auto-injected by layout, used for footer
--}}

<div class="tssg-result-card">
    <div class="tssg-result-icon tssg-result-icon--{{ $iconClass ?? 'neutral' }}">
        {{ $icon }}
    </div>
    <h1 class="tssg-result-heading">{{ $heading }}</h1>
    <p class="tssg-result-message">{{ $message }}</p>
    @if(!empty($actionUrl))
        <a href="{!! esc_url($actionUrl) !!}" class="tssg-result-btn">{{ $actionLabel }}</a>
    @endif
    @if(!empty($companyName))
        <div class="tssg-result-footer">{{ $companyName }}</div>
    @endif
</div>

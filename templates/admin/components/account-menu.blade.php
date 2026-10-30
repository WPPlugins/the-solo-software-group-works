<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/account-menu.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<details class="tssg-account-wrap tssg-account-{{ $placement }}">
    <summary class="tssg-account-btn" aria-label="Account">
        <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
        <span class="tssg-account-label">Account</span>
        <span class="tssg-account-caret dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
    </summary>

    <div class="tssg-account-dropdown" role="menu">
        <div class="tssg-account-identity">
            <span class="tssg-account-name">{{ $displayName }}</span>
            @if($tierLabel !== '')
                <span class="tssg-tier-badge" title="Your CRM access level">{{ $tierLabel }}</span>
            @endif
        </div>

        <a href="{!! esc_url($profileUrl) !!}" class="tssg-account-item" role="menuitem">
            <span class="dashicons dashicons-id" aria-hidden="true"></span>
            My Profile
        </a>

        <a href="{!! esc_url($logoutUrl) !!}" class="tssg-account-item" role="menuitem">
            <span class="dashicons dashicons-exit" aria-hidden="true"></span>
            Log Out
        </a>
    </div>
</details>

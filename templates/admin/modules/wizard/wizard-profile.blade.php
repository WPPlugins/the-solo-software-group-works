<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-profile.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4, self mode: the operator's CRM profile via the
    shared user-profile-fields component (no signature pad in
    the wizard). Advancing with Next also designates the
    current user as owner when none exists; the handler owns
    that write.

    Paired with wizard-owner in the same step section; the
    root's audience class shows one panel or the other.

    Variables:
      $userSettings    (array) user_* values with WP prefills
      $profilePrefills (array) user_* key => bool
--}}

<div class="tssg-wizard-panel w-panel-self">

    <h2 class="tssg-wizard-step-title">{{ __('Your profile', 'the-solo-software-group-works') }}</h2>
    <p class="tssg-wizard-step-lead">
        {{ __('How you appear to clients in messages and on documents.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        <x-tssg.user-profile-fields
            :values="$userSettings"
            :prefills="$profilePrefills"
        />
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-wizard-back>
            {{ __('Back', 'the-solo-software-group-works') }}
        </button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn-inline tssg-wizard-skip-step"
                data-wizard-skip>
            {{ __('Skip', 'the-solo-software-group-works') }}
        </button>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>

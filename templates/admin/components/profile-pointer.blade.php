<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/profile-pointer.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered by TSSG\Works\Components\ProfilePointer. The
    component computes visibility; this view renders nothing
    once any profile field is set or the pointer is
    dismissed. Uses the shared notice shell and the generic
    dismissible hook (key: profile_pointer).
--}}

@if($visible)
    <div class="tssg-notice tssg-notice-info tssg-profile-pointer"
         data-dismissible-root
         data-dismissible-key="profile_pointer">

        <div class="tssg-notice-title">
            <span class="dashicons dashicons-admin-users"></span>
            <strong>{{ __('Set up your CRM profile', 'the-solo-software-group-works') }}</strong>
        </div>

        <p class="tssg-notice-body">
            {{ __('Add the name clients see, the phone that receives your notifications, and a photo on', 'the-solo-software-group-works') }}
            <a href="{!! esc_url($profileUrl) !!}">{{ __('Settings > My Profile', 'the-solo-software-group-works') }}</a>.
            {{ __('Leave anything blank and your WordPress profile fills in.', 'the-solo-software-group-works') }}
        </p>

        <button type="button"
                class="tssg-notice-dismiss"
                data-dismissible-action="dismiss">
            {{ __('Dismiss', 'the-solo-software-group-works') }}
        </button>
    </div>
@endif

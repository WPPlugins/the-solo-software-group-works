<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/whats-new.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered by TSSG\Works\Components\WhatsNew. The component
    decides visibility and reads the notes; this view renders
    nothing on a fresh install or once the person has dismissed
    this version. Uses the shared notice shell and the generic
    dismissible hook (key: whats_new).
--}}

@if($visible)
    <div class="tssg-notice tssg-notice-info tssg-whats-new"
         data-dismissible-root
         data-dismissible-key="whats_new">

        <div class="tssg-notice-title">
            <span class="dashicons dashicons-megaphone"></span>
            <strong>{{ sprintf(__("What's new in %s", 'the-solo-software-group-works'), $version) }}</strong>
        </div>

        <ul class="tssg-whats-new-rows">
            @foreach($notes as $note)
                <li class="tssg-whats-new-row">{{ $note }}</li>
            @endforeach
        </ul>

        <button type="button"
                class="tssg-notice-dismiss"
                data-dismissible-action="dismiss">
            {{ __('Got it, dismiss', 'the-solo-software-group-works') }}
        </button>
    </div>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-preview-send.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Send button for the preview modal action bar, gated on the same
    state as the sidebar's. Kept in its own region so attaching a
    client reveals it without a reload, while Print and Get Signature
    stay put with their bindings intact.

    Data: $model.
--}}

@if($model->canSend() || $model->canResend())
    <button type="button"
            class="tssg-actionbar-btn tssg-actionbar-btn-primary"
            id="tssg-preview-send">
        <span class="dashicons dashicons-yes-alt"></span>
        <span>Looks Good, Send!</span>
    </button>
@endif

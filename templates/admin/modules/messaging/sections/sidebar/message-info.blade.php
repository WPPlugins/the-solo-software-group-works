<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/sections/sidebar/message-info.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Info panel --}}
<x-tssg.info-panel>
    <x-tssg.info-item label="Type" type="badge"
        badge-class="tssg-badge-{{ $model->type }}"
        :value="$model->typeLabel()" />
    <x-tssg.info-item label="Source" type="badge"
        :badge-class="$model->isSystem() ? 'tssg-badge-system' : 'tssg-badge-custom'"
        :value="$model->isSystem() ? 'System' : 'Custom'" />
    <x-tssg.info-item label="Slug" type="code"
        :value="$model->slug" :full-width="true" />
    <x-tssg.info-item label="Created" type="date"
        :value="$model->created_at" />
    <x-tssg.info-item label="Updated" type="date"
        :value="$model->updated_at" />
</x-tssg.info-panel>

{{-- Actions panel --}}
<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    :tip="$model->type === 'email'
        ? 'Check your spam folder if not received. Emails from new senders often land there until your domain reputation builds.'
        : null">

    <div class="tssg-action-tier tssg-action-tier-module">
        <div class="tssg-action-item tssg-test-send-wrap">
            <button type="button"
                    class="tssg-send-btn tssg-btn-primary tssg-test-send-btn">
                <span class="dashicons dashicons-{{ $model->type === 'email' ? 'email-alt' : 'smartphone' }}"></span>
                <span class="tssg-test-send-label">Send Test</span>
            </button>
            <span class="field-hint">
                @if($model->type === 'email')
                    Sends a test email to your admin address using dummy data so you can preview how it looks in a real inbox.
                @else
                    Sends a test MMS to your profile phone using dummy data so you can preview how it looks on a real phone.
                @endif
            </span>
            <span class="tssg-test-send-msg" style="display: none;"></span>
        </div>
    </div>

</x-tssg.sidebar-panel>

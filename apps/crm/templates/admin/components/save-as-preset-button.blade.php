<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/save-as-preset-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@if($shouldShow())
    <div class="tssg-save-as-preset-wrap">
        <button type="button"
                class="tssg-send-btn tssg-save-as-preset-btn"
                data-record-id="{{ $model->id }}"
                data-record-class="{{ get_class($model) }}"
                data-record-title="{{ $model->displayTitle() }}">
            <span class="dashicons dashicons-database-add"></span>
            Save as Preset
        </button>
    </div>

    @include('admin.modules.preset.save-as-preset-modal', [
        'presets' => $presets,
    ])
@endif

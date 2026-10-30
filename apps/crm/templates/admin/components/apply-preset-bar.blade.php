<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/apply-preset-bar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@if($shouldShow())
<div class="tssg-apply-preset-bar"
    data-record-id="{{ $model->id }}"
    data-record-class="{{ get_class($model) }}">

    <select class="tssg-apply-preset-select"
            data-role="apply"
            data-searchable="true">
        <option value="">Prefill with a preset...</option>
        @foreach($options as $opt)
            <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
        @endforeach
    </select>
</div>
@endif

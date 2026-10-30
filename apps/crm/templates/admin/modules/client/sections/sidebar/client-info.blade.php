<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/sidebar/client-info.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.info-panel>
    <x-tssg.info-item label="Type" type="badge"
        badge-class="tssg-badge-{{ $model->type ?? 'residential' }}"
        :value="ucfirst($model->type ?? 'Residential')" />
    <x-tssg.info-item label="Status" type="badge"
        badge-class="tssg-badge-{{ $model->status ?? 'active' }}"
        :value="ucfirst($model->status ?? 'Active')" />
    <x-tssg.info-item label="Created" type="date"
        :value="$model->created_at" />
    <x-tssg.info-item label="Updated" type="date"
        :value="$model->updated_at" />
</x-tssg.info-panel>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-info.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.info-panel>
    <x-tssg.info-item label="Type" type="badge"
        badge-class="tssg-badge-{{ $model->type }}"
        :value="$model->typeLabel()" />
    <x-tssg.info-item label="Status" type="badge"
        badge-class="tssg-badge-status-{{ $model->status }}"
        :value="$model->statusLabel()"
        value-id="tssg-info-status" />
    <x-tssg.info-item label="Reference" type="code"
        :value="$model->reference_number" :full-width="true" />
    <x-tssg.info-item label="Prepared By"
        :value="$model->preparerName()" />
    <x-tssg.info-item label="Addendum"
        :value="$model->isAddendum() ? $model->version : null" />
    <x-tssg.info-item :label="$model->totalInfoLabel()" type="currency"
        :value="$model->total > 0 ? $model->total : null"
        :currency="$model->effectiveCurrency()"
        value-id="tssg-info-total" />
    <x-tssg.info-item label="Sent" type="date" :value="$model->sent_at" />
    <x-tssg.info-item label="Viewed" type="date" :value="$model->viewed_at" />
    <x-tssg.info-item label="Accepted" type="date" :value="$model->accepted_at" />
    <x-tssg.info-item label="Rejected" type="date" :value="$model->rejected_at" />
    <x-tssg.info-item label="Expires" type="date"
        :value="$model->expiry_date"
        :danger-if="$model->isExpired()" />
    <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
    <x-tssg.info-item label="Updated" type="date" :value="$model->updated_at" />
</x-tssg.info-panel>

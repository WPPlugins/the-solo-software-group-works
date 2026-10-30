<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/sidebar/job-info.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.info-panel>
    <x-tssg.info-item label="Type" type="badge"
        badge-class="tssg-badge-{{ $model->type }}"
        :value="$model->typeLabel()" />
    <x-tssg.info-item label="Status" type="badge"
        badge-class="tssg-badge-status-{{ $model->status }}"
        :value="$model->statusLabel()" />
    <x-tssg.info-item label="Reference" type="code"
        :value="$model->reference_number" :full-width="true" />
    <x-tssg.info-item label="Client"
        :value="$model->clientName() ?: null" />
    <x-tssg.info-item label="Assigned"
        :value="$model->assignedName() ?: null" />

    {{-- Linked proposal --}}
    @if($linkedProposal)
        <x-tssg.info-item label="Proposal" type="link"
            :value="$linkedProposal->reference_number ?: ('Proposal #' . $linkedProposal->id)"
            :href="$linkedProposal->adminEditUrl()" />
    @endif

    {{-- Frequency (service only), with the day it falls on when the
         service page passes it ("Monthly, on the 1st") --}}
    @if($model->type === 'service' && $model->frequencyLabel())
        <x-tssg.info-item label="Frequency"
            :value="($scheduleRepeats ?? '') !== '' ? $scheduleRepeats : $model->frequencyLabel()" />
    @endif

    <x-tssg.info-item label="Start" type="date" :value="$model->start_date" />

    @if($model->type === 'project')
        <x-tssg.info-item label="Due" type="date" :value="$model->due_date" />
    @else
        <x-tssg.info-item label="Contract End" type="date" :value="$model->contract_end" />
        <x-tssg.info-item label="Next Service" type="date" :value="$model->next_service_date" />
    @endif

    <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
    <x-tssg.info-item label="Updated" type="date" :value="$model->updated_at" />
</x-tssg.info-panel>

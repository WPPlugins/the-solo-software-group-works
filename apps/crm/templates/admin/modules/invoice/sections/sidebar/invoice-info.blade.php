<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/sidebar/invoice-info.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.info-panel>
    <x-tssg.info-item label="Status" type="badge"
        badge-class="tssg-badge-status-{{ $model->status }}"
        :value="$model->statusLabel()"
        value-id="tssg-info-status" />
    @if($model->isOverdue())
        <x-tssg.info-item label="" type="badge"
            badge-class="tssg-badge-overdue"
            value="Overdue" />
    @endif
    {{-- Sits beside the status so a parent reading Paid never implies
         the engagement is settled while its deposit is outstanding.
         The money is not lost, it is owed on the deposit invoice. --}}
    @if(!empty($unpaidDeposit))
        <x-tssg.info-item label="" type="badge"
            badge-class="tssg-badge-deposit-due"
            value="Deposit Unpaid" />
    @endif
    @if($model->isRecurring())
        <x-tssg.info-item label="" type="badge"
            badge-class="tssg-badge-recurring"
            value="Recurring" />
    @endif
    @if($model->isRecurringChild())
        <x-tssg.info-item label="" type="badge"
            badge-class="tssg-badge-recurring-child"
            value="Auto-Generated" />
    @endif
    <x-tssg.info-item label="Reference" type="code"
        :value="$model->reference_number" :full-width="true" />
    <x-tssg.info-item label="Prepared By"
        :value="$model->preparerName()" />
    <x-tssg.info-item label="Total" type="currency"
        :value="($model->total ?? 0) > 0 ? $model->total : null"
        :currency="$model->effectiveCurrency()"
        value-id="tssg-info-total" />
    <x-tssg.info-item label="Balance Due" type="currency"
        :value="($model->balance_due ?? 0) > 0 ? $model->balance_due : null"
        :currency="$model->effectiveCurrency()"
        value-id="tssg-info-balance" />
    <x-tssg.info-item label="Issued" type="date" :value="$model->issue_date" />
    <x-tssg.info-item label="Due" type="date"
        :value="$model->due_date"
        :danger-if="$model->isOverdue()" />
    @if($model->isRecurring() && $model->recurring_frequency)
        <x-tssg.info-item label="Frequency"
            :value="$model->frequencyLabel()" />
    @endif
    @if($model->isRecurring() && $model->next_generation_date)
        <x-tssg.info-item label="Next Generate" type="date"
            :value="$model->next_generation_date" />
    @endif
    <x-tssg.info-item label="Sent" type="date" :value="$model->sent_at" />
    <x-tssg.info-item label="Viewed" type="date" :value="$model->viewed_at" />
    <x-tssg.info-item label="Created" type="date" :value="$model->created_at" />
    <x-tssg.info-item label="Updated" type="date" :value="$model->updated_at" />
</x-tssg.info-panel>

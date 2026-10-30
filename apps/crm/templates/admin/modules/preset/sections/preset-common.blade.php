<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/sections/preset-common.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section title="Common Fields" id="tssg-preset-section-common"
    hint="Fields that apply across modules. Description is used by proposals and jobs; personal note, terms, and tax apply to proposals and invoices. Leave fields blank to skip them."
    :collapsible="true"
    :initial-collapsed="!($sectionExpanded['common'] ?? false)">

    <x-tssg.textarea
        :model="$model"
        name="description"
        label="Description"
        placeholder="Standard description body for proposals and jobs"
        :rows="3" />

    <x-tssg.textarea
        :model="$model"
        name="personal_note"
        label="Personal note"
        placeholder="Custom message to include on the proposal or invoice"
        :rows="3" />

    <x-tssg.textarea
        :model="$model"
        name="terms_override"
        label="Terms override"
        placeholder="Override the global terms for records using this preset"
        :rows="3" />

    <x-tssg.input-number
        :model="$model"
        name="tax_rate"
        label="Tax rate"
        step="0.01"
        min="0"
        max="100"
        hint="Percent, e.g. 8.25 for 8.25%. Leave blank or 0 to skip tax on apply." />

    <x-tssg.line-item-section
        title="Line Items"
        section-id="tssg-preset-line-items-section"
        ajax-action="tssg_preset_line_item"
        parent-id-name="preset_id"
        :parent-id="(int) $model->id"
        add-label="Line Item"
        :empty="empty($lineItems)"
        :hint="$showPlanSection
            ? 'These items copy to the proposal or invoice on apply. Rate basis matters on a service plan: Per visit multiplies the rate by the visits in each billing period; Per period bills the amount every period.'
            : 'These items copy to the proposal or invoice on apply.'"
    >
        @foreach($lineItems as $item)
            <x-tssg.line-item-row
                :item="$item"
                :show-financials="true"
                :show-rate-basis="$showPlanSection"
                :all-rate-bases="true"
                placeholder="e.g. Standard mow" />
        @endforeach
    </x-tssg.line-item-section>

</x-tssg.section>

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

    {{-- Where rates are named the preset may name one, which brings
         its percentage; Other takes the percentage typed under it.
         preset.js keeps the two in step and the model has the last
         word (DocumentTax::reconcile()). --}}
    @if($taxRateOptions !== [])
        <x-tssg.select
            :model="$model"
            name="tax_rate_ref"
            label="Tax rate"
            header="Other"
            :options="$taxRateOptions"
            data-percents="{{ $taxRatePercents }}" />
    @endif

    <x-tssg.amount-field
        :model="$model"
        name="tax_rate"
        fixed="percent"
        :label="$taxRateOptions !== [] ? 'Percentage' : 'Tax rate'"
        placeholder="0.00"
        hint="Percent, e.g. 8.25 for 8.25%. Leave blank or 0 to skip tax on apply." />

</x-tssg.section>

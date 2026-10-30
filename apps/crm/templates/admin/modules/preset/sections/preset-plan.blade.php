<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/sections/preset-plan.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Applied only when this preset hits a service plan. The plan's
     two rhythms live in the sections that already hold them: the
     work rhythm is Job Fields > Frequency, the billing rhythm is
     Invoice Fields > Recurring / billing frequency. These are the
     agreement terms nothing else on a preset carries.
     PresetService::applyServicePlanFields() maps them; preset.js
     shows the billing interval only for a custom billing rhythm. --}}

<x-tssg.section title="Service Plan Fields" id="tssg-preset-section-plan"
    hint="Applied when this preset is used on a service plan. The work rhythm comes from Job Fields (Service, then Frequency) and the billing rhythm from Invoice Fields (Recurring / billing frequency). Leave blank to skip."
    :collapsible="true"
    :initial-collapsed="!($sectionExpanded['plan'] ?? false)">

    <x-tssg.input-number
        :model="$model"
        name="term_months"
        label="Term (months)"
        min="1"
        :max="$maxTermMonths"
        hint="Sets the plan's end date from its start date: a plan starting Apr 1 with a 7-month term ends Oct 31." />

    <x-tssg.segmented-toggle
        :model="$model"
        name="billing_timing"
        label="Billing timing"
        :options="$billingTimingOptions"
        :allow-clear="false"
        hint="In advance bills each period at its start; in arrears bills it after. Default leaves the plan's own setting, in advance on a new plan." />

    <x-tssg.segmented-toggle
        :model="$model"
        name="billing_method"
        label="Billing method"
        :options="$billingMethodOptions"
        :allow-clear="false"
        hint="Level bills the same amount every period. Metered bills the visits actually performed, always in arrears, so it sets the plan's timing to arrears too." />

    <div id="tssg-preset-billing-interval"
         @if(($model->recurring_frequency ?? '') !== 'custom') style="display:none" @endif>
        <x-tssg.input-number
            :model="$model"
            name="billing_interval_days"
            label="Custom billing interval (days)"
            min="1"
            max="365"
            hint="Days between bills when the billing frequency is Custom. A custom billing frequency without it is not applied to a plan." />
    </div>

    <x-tssg.amount-field
        :model="$model"
        name="setup_fee"
        fixed="flat"
        label="Setup fee"
        hint="A one-time fee the client pays at signing, invoiced on its own." />

</x-tssg.section>

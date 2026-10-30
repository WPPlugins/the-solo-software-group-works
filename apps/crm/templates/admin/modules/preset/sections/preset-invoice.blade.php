<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/sections/preset-invoice.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Applied when this preset hits an invoice. The recurring
     frequency doubles as a service plan's billing rhythm, so it
     sits beside the Job Fields frequency (the plan's work rhythm)
     rather than being hidden by it. Service-linked invoices never
     take it: PresetService::invoiceFieldsFor() blocks them, and so
     does a build without recurring invoices, which draws no
     Recurring subsection either. --}}

<x-tssg.section title="Invoice Fields" id="tssg-preset-section-invoice"
    :hint="$showPlanSection
        ? 'Applied when this preset is used on an invoice. The recurring frequency is also a service plan\'s billing rhythm. Leave blank to skip.'
        : 'Applied when this preset is used on an invoice. Leave blank to skip.'"
    :collapsible="true"
    :initial-collapsed="!($sectionExpanded['invoice'] ?? false)">

    <x-tssg.select
        :model="$model"
        name="invoice_due_preset"
        label="Due date preset"
        :options="$duePresetOptions"
        hint="Computed to a real due date at apply time, based on the invoice's issue date." />

    {{-- Recurring subsection (standalone invoice cadence, or a
         service plan's billing rhythm) --}}
    @if($showRecurring || $showPlanSection)
    <x-tssg.section title="Recurring" id="tssg-preset-recurring"
        :collapsible="true"
        :initial-collapsed="($model->recurring_frequency ?? '') === ''"
        class="tssg-subsection">

        <x-tssg.select
            :model="$model"
            name="recurring_frequency"
            :label="$showPlanSection ? 'Recurring / billing frequency' : 'Recurring frequency'"
            :options="$recurringFrequencyOptions"
            :hint="$showPlanSection
                ? 'On a standalone invoice, makes it recur at this frequency. On a service plan, sets how often the client is billed.'
                : 'Forwarded to the invoice. The invoice module handles full recurring config from there.'" />

    </x-tssg.section>
    @endif

</x-tssg.section>

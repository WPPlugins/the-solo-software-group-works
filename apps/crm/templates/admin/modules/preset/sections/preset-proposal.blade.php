<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/sections/preset-proposal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Applied only when this preset hits a proposal. --}}

<x-tssg.section title="Proposal Fields" id="tssg-preset-section-proposal"
    hint="Applied when this preset is used on a proposal. Leave blank to skip."
    :collapsible="true"
    :initial-collapsed="!($sectionExpanded['proposal'] ?? false)">

    {{-- Deposit subsection: two-input mutual exclusion (flat vs percent) --}}
    <x-tssg.section title="Deposit" id="tssg-preset-deposit"
        :collapsible="true"
        :initial-collapsed="true"
        class="tssg-subsection">

        <div class="form-row">
            <div class="form-col">
                <div class="field">
                    <label class="field-label" for="tssg-preset-deposit-flat">Deposit Amount ($)</label>
                    <input type="number"
                           class="widefat tssg-preset-deposit-flat"
                           id="tssg-preset-deposit-flat"
                           data-field="deposit_amount"
                           value="{{ (!$model->deposit_is_percent && $model->deposit_amount) ? $model->deposit_amount : '' }}"
                           step="any"
                           min="0"
                           placeholder="e.g. 500.00">
                    <p class="field-hint">Fixed dollar amount. Leave both blank for no deposit.</p>
                </div>
            </div>
            <div class="form-col">
                <div class="field">
                    <label class="field-label" for="tssg-preset-deposit-pct">Or Percentage of Total</label>
                    <div class="tssg-deposit-pct-row">
                        <input type="number"
                               class="widefat tssg-deposit-pct-input tssg-preset-deposit-pct"
                               id="tssg-preset-deposit-pct"
                               data-field="deposit_amount"
                               value="{{ ($model->deposit_is_percent && $model->deposit_amount) ? $model->deposit_amount : '' }}"
                               step="any"
                               min="0"
                               max="100"
                               placeholder="e.g. 50">
                        <span class="tssg-deposit-pct-symbol">%</span>
                    </div>
                    <p class="field-hint">Overrides fixed amount when filled.</p>
                </div>
            </div>
        </div>

        <x-tssg.select
            :model="$model"
            name="deposit_due"
            label="Deposit due"
            header="Select"
            :options="$depositDueOptions" />

    </x-tssg.section>

    <x-tssg.input-number
        :model="$model"
        name="expiry_days"
        label="Expiry days"
        min="1"
        hint="Computed to an expiry date at apply time (today + N days)." />

    <x-tssg.input-number
        :model="$model"
        name="expiry_reminder_days"
        label="Reminder days before expiry"
        min="1" />

    <x-tssg.input-number
        :model="$model"
        name="followup_days"
        label="Follow-up days after send"
        min="1" />

</x-tssg.section>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/settings-expenses.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Accounting tab's Expenses section (modules/expenses.md 13), on
    the tab's own rows: the account a trip's amount posts to, the
    income account a billable cost crosses to the invoice through, the
    markup the editors offer first, and how many days before its due
    date a bill's reminder goes out (round D). Each autosaves through
    the settings save with its validator (AfSettings::keys()).

    Variables from AfSettings::tabData('af_accounting'):
      $expenseSettings, $mileageAccountOptions, $billableIncomeOptions
--}}

<x-tssg.section
    title="Expenses"
    hint="Where expenses and trips post. A change moves nothing already posted.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-select
                name="settings[af_mileage_account_id]"
                label="Mileage account"
                :options="$mileageAccountOptions"
                :value="$expenseSettings['af_mileage_account_id']"
                autosaveKey="af_mileage_account_id"
                :searchable="true"
                description="The expense account a trip's amount posts to, against Owner's Investment. The chart's Vehicle Expenses account at setup."
            />

            <x-tssg.setting-select
                name="settings[af_billable_income_account_id]"
                label="Billable income account"
                :options="$billableIncomeOptions"
                :value="$expenseSettings['af_billable_income_account_id']"
                autosaveKey="af_billable_income_account_id"
                :searchable="true"
                description="Where a billable cost posts once its invoice line is billed. Sales when unset."
            />

            <x-tssg.setting-input
                name="settings[af_billable_markup_percent]"
                label="Default markup %"
                :value="$expenseSettings['af_billable_markup_percent']"
                autosaveKey="af_billable_markup_percent"
                placeholder="0.00"
                class="small-text"
                inputmode="decimal"
                description="The markup a new billable expense or bill line starts with, 0.00 to 100.00. Blank means none; each line can still change it."
            />

            <x-tssg.setting-input
                name="settings[af_bill_reminder_days]"
                label="Bill reminder"
                :value="$expenseSettings['af_bill_reminder_days']"
                autosaveKey="af_bill_reminder_days"
                placeholder="3"
                class="small-text"
                inputmode="numeric"
                description="Days before a bill's due date its reminder is sent to whoever entered it, 0 to 365. Blank means 3; 0 turns the reminder off."
            />
        </tbody>
    </table>
</x-tssg.section>

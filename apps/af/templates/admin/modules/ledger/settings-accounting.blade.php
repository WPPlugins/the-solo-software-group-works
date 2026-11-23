<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/settings-accounting.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Accounting settings tab (AfSettings::tabs(), modules/ledger.md
    13), on the settings-billing mould: the fiscal year's first month
    and the default income account autosave through the settings save;
    the lock date is read here and moved on the Periods tab. The Books
    start date is no field: Books setup sets it and Finish fixes it
    (modules/setup.md 5, Fixed after Finish).

    The tab opens with the Books setup section
    (partials.settings-setup, modules/setup.md 4). Before Finish that
    section is the whole tab, one note with the way into the wizard:
    there is no chart for an account select to list and nothing these
    settings could act on.

    The Reports module adds one section under the lock date
    (modules/reports.md 13): the basis the reports open on. The
    Expenses module adds its two after it (modules/expenses.md 13):
    the accounts and the markup an expense posts with, and the
    mileage rates.

    Variables from AfSettings::tabData('af_accounting'):
      $booksLive, $booksSetup, and after Finish
      $accountingSettings, $monthOptions, $incomeAccountOptions,
      $lockDateLabel, $firstOpenDayLabel, $periodsUrl, and the
      sections' own (their partials say which)
--}}

<h2>Accounting</h2>

@if(!$booksLive)

    @include('admin.modules.setup.partials.settings-setup')

@else

<p class="description">The fiscal year, the default income account, the lock date, the basis the reports open on, and how expenses and mileage post.</p>

@include('admin.modules.setup.partials.settings-setup')

<x-tssg.section
    title="Fiscal year"
    hint="How the ledger divides time. The posting engine and the reports read these; a change moves nothing already posted.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-select
                name="settings[af_fiscal_year_start]"
                label="Fiscal year starts"
                :options="$monthOptions"
                :value="$accountingSettings['af_fiscal_year_start']"
                autosaveKey="af_fiscal_year_start"
                description="The first month of the fiscal year. The Periods tab, the year-end close and the reports count from it."
            />

            <x-tssg.setting-select
                name="settings[af_default_income_account_id]"
                label="Default income account"
                :options="$incomeAccountOptions"
                :value="$accountingSettings['af_default_income_account_id']"
                autosaveKey="af_default_income_account_id"
                :searchable="true"
                description="Where a billed line posts when its item names no account of its own."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Lock date"
    hint="Nothing posts on or before the lock date. It moves on the Periods tab, where the move is logged with its reason.">
    <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row">Locked through</th>
                <td>
                    <strong>{{ $lockDateLabel }}</strong>
                    <p class="description">
                        The first open day is {{ $firstOpenDayLabel }}.
                        <a class="tssg-link" href="{!! esc_url($periodsUrl) !!}">Move it on the Periods tab.</a>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
</x-tssg.section>

@include('admin.modules.ledger.partials.settings-reports')
@include('admin.modules.expenses.partials.settings-expenses')
@include('admin.modules.expenses.partials.settings-mileage-rates')
@includeIf('admin.modules.expenses.partials.settings-receipt-inbox')

@endif

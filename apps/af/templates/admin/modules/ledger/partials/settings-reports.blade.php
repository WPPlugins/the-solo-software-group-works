<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/settings-reports.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Reports section of the Accounting settings tab
    (modules/reports.md 13): the basis the statements and the
    breakdowns open on. One business-wide setting, autosaved as the
    tab's other keys are; the toggle on a report still switches it
    for that reading.

    Variables from AfSettings::tabData('af_accounting'):
      $reportSettings      (array)  af_report_basis => accrual | cash
      $reportBasisOptions  (array)  value => label
--}}

<x-tssg.section
    title="Reports"
    hint="How the statements count income when a report is first opened.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-select
                name="settings[af_report_basis]"
                label="Reports open on"
                :options="$reportBasisOptions"
                :value="$reportSettings['af_report_basis']"
                autosaveKey="af_report_basis"
                description="Accrual: income counts when it is invoiced. Cash: income counts when it is paid. A report can still be switched to the other."
            />
        </tbody>
    </table>
</x-tssg.section>

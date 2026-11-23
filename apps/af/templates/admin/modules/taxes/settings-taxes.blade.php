<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/settings-taxes.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Taxes settings tab (AfSettings::tabs(), modules/taxes.md 13),
    a Works Admin's, on the settings-billing mould. Sales tax: whether
    tax is on, which is core's switch and is changed on the Billing
    tab, named in words since that tab is the CRM's and this page
    draws the active app's tabs alone (core APPS.md, Settings); the
    default rate by name, which is changed on the Rates tab;
    and Reminder, the tab's one autosaved key. 1099s: the threshold by
    the year the payments were made, on the Mileage rates table's
    mould, the shipped figure beside the business's own, with Edit in
    a modal (taxes.js posts tssg_af_1099_threshold_save and
    tssg_af_1099_threshold_clear) and the sentence on what the law
    said, so the figure is checked and not trusted.

    Variables from TaxSettings::tabData(): $taxEnabled, $billingUrl
    (Settings > Billing as a link that switches to the CRM, '' where
    the person may not open it), $defaultRate,
    $ratesUrl, $taxSettings, $reminderMax, $thresholds, $currencySymbol
--}}

<h2>Taxes</h2>
<p class="description">Sales tax as Books tracks it, the reminder before a return is due, and the 1099 thresholds.</p>

<x-tssg.section
    title="Sales tax"
    hint="Rates, agencies and filing periods live on the Taxes page. These are the settings around them.">
    <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row">Sales tax</th>
                <td>
                    <strong>{{ $taxEnabled ? 'On' : 'Off' }}</strong>
                    @if($billingUrl !== '')
                        <p class="description">Switched on and off in <a class="tssg-link" href="{!! esc_url($billingUrl) !!}">Settings &gt; Billing</a>, one of the CRM's tabs. The link switches to the CRM and opens it.</p>
                    @else
                        <p class="description">Switched on and off in Settings &gt; Billing, one of the CRM's tabs: switch to the CRM, then open Settings.</p>
                    @endif
                </td>
            </tr>
            <tr>
                <th scope="row">Default rate</th>
                <td>
                    @if($defaultRate !== '')
                        <strong>{{ $defaultRate }}</strong>
                        <p class="description">What a new invoice starts at. Change it in <a class="tssg-link" href="{!! esc_url($ratesUrl) !!}">Taxes &gt; Rates</a>.</p>
                    @else
                        <strong>None yet</strong>
                        <p class="description">Add a rate in <a class="tssg-link" href="{!! esc_url($ratesUrl) !!}">Taxes &gt; Rates</a>; until then a new invoice starts at the Billing tab's percentage.</p>
                    @endif
                </td>
            </tr>

            <x-tssg.setting-input
                name="settings[af_tax_reminder_days]"
                label="Reminder"
                :value="$taxSettings['af_tax_reminder_days']"
                autosaveKey="af_tax_reminder_days"
                class="small-text"
                inputmode="numeric"
                description="Days before a period's due date its reminder is sent to the Works Admin, 0 to {{ $reminderMax }}. 0 sends none. A change reaches the reminders already queued within a day."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="1099s"
    hint="What a contractor must be paid in a year before a 1099-NEC is due. Books ships the figure it knew at release; set your own where the law has moved."
    id="tssg-tax-thresholds">
    <div class="tssg-list-table-wrapper tssg-tax-thresholds-wrapper">
        <table class="tssg-list-table tssg-list-table--cards tssg-tax-thresholds-table">
            <thead>
                <tr>
                    <th scope="col" class="column-primary">Tax year</th>
                    <th scope="col" class="text-right">Shipped figure</th>
                    <th scope="col" class="text-right">Your figure</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                @foreach($thresholds as $row)
                    <tr data-year="{{ $row['year'] }}" data-own="{{ $row['ownDecimal'] }}" data-shipped="{{ $row['shipped'] }}">
                        <td class="column-primary" data-label="Tax year">{{ $row['year'] }}</td>
                        <td class="tssg-card-start text-right" data-label="Shipped figure">
                            {{ $row['shipped'] }}
                            @if(!$row['isShipped'])
                                <span class="tssg-tax-threshold-note">the latest, none shipped for {{ $row['year'] }}</span>
                            @endif
                        </td>
                        <td class="tssg-card-end text-right" data-label="Your figure">{{ $row['own'] !== '' ? $row['own'] : 'None' }}</td>
                        <td class="tssg-card-actions tssg-tax-threshold-actions" data-label="">
                            <button type="button" class="tssg-link tssg-tax-threshold-edit">Edit</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="description">
        What the law said when this release was written: 600.00 for payments made through 2025, and 2,000.00 for payments made in 2026
        under the federal law of July 2025, adjusted for inflation in the years after. Check the figure for your year before you file.
    </p>
</x-tssg.section>

@include('admin.modules.taxes.partials.tax-threshold-modal')

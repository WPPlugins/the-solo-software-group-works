<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/settings-mileage-rates.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Accounting tab's Mileage rates section (modules/expenses.md 13
    and 14): the standard rates as rows, year, the day each applies
    from, cents a mile and who set it, with Add a rate under them,
    which expenses.js posts through tssg_af_mileage_rate_save and
    redraws the rows from the answer. A rate a person enters is never
    overwritten by a seed; a rate change never moves a saved trip. On
    a phone a rate is core's card (tssg-list-table--cards): the year
    with the rate beside it, then the day it applies from and who set
    it. expenses.js marks the cells it redraws the same way.

    Variables from AfSettings::tabData('af_accounting'):
      $mileageRates (rows of taxYear, fromLabel, centsLabel,
      sourceLabel), $currentYear, $today
--}}

<x-tssg.section
    title="Mileage rates"
    hint="The standard rate a trip is paid at, by the day it applies from. A trip keeps the rate in force on its date; a new rate changes nothing already logged.">
    <div class="tssg-mileage-rates" id="tssg-mileage-rates">
        <div class="tssg-list-table-wrapper tssg-mileage-rates-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-mileage-rates-table">
                <thead>
                    <tr>
                        <th scope="col">Tax year</th>
                        <th scope="col">Applies from</th>
                        <th scope="col" class="text-right">Cents a mile</th>
                        <th scope="col">Set by</th>
                    </tr>
                </thead>
                <tbody id="tssg-mileage-rates-body">
                    @forelse($mileageRates as $rate)
                        <tr data-rate-id="{{ $rate['id'] }}">
                            <td class="column-primary" data-label="Tax year">{{ $rate['taxYear'] }}</td>
                            <td class="tssg-card-start" data-label="Applies from">{{ $rate['fromLabel'] }}</td>
                            <td class="tssg-card-aside text-right" data-label="Cents a mile">{{ $rate['centsLabel'] }}</td>
                            <td class="tssg-card-end" data-label="Set by">{{ $rate['sourceLabel'] }}</td>
                        </tr>
                    @empty
                        <tr class="no-items">
                            <td class="no-results" colspan="4">No rates yet. Add one below.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="tssg-mileage-rate-add" aria-label="Add a rate">
            <div class="field">
                <label class="field-label" for="tssg-mileage-rate-year">Tax year</label>
                <input type="number" id="tssg-mileage-rate-year" class="small-text" min="2000" max="2100" step="1" value="{{ $currentYear }}">
            </div>
            <div class="field">
                <label class="field-label" for="tssg-mileage-rate-from">Applies from</label>
                <input type="date" id="tssg-mileage-rate-from" value="{{ $today }}">
            </div>
            <div class="field">
                <label class="field-label" for="tssg-mileage-rate-cents">Cents a mile</label>
                <input type="text" id="tssg-mileage-rate-cents" class="small-text" inputmode="decimal" placeholder="70.00">
            </div>
            <div class="field tssg-mileage-rate-add-action">
                <button type="button" class="tssg-btn tssg-btn-secondary" id="tssg-mileage-rate-add">Add a rate</button>
            </div>
            <span class="field-hint tssg-mileage-rate-feedback" id="tssg-mileage-rate-feedback" aria-live="polite" hidden></span>
        </div>
        <p class="description">A rate added for a day that already has one replaces it.</p>
    </div>
</x-tssg.section>

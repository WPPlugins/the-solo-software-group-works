<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-taxes.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 5, Sales tax: the five fields of Set up sales tax, the
    Taxes module's own (modules/taxes.md 4), drawn in the step and
    posted to its own action, tssg_af_tax_setup, which is
    TaxService::setUp(): the agency, the rate as the default, and one
    part from the Books start date. The rate's name and percentage
    open on the Billing percentage.

    Where tax is off for the business the step is one note. Where a
    rate exists it is what was set up. Skipping costs nothing: the
    tax invoices charge is still counted and waits as Not assigned.

    Variables:
      $isLive       (bool)
      $chartReady   (bool)
      $taxEnabled   (bool)   Include Tax is on under Settings > Billing
      $taxSetUp     (bool)   a rate or an agency exists
      $taxLines     (list)   what was set up, a sentence a line
      $taxCadences  (array)  cadence => label
      $taxRateName  (string) the rate's name to start from
      $taxPercent   (string) the Billing percentage, '' when none
      $billingUrl   (string) Settings > Billing
      $taxesUrl     (string) the Taxes page, where rates are kept after Finish
      $optionalSteps (array) step => label, later
--}}

<div class="tssg-wizard-panel" data-setup-taxes>

    <h2 class="tssg-wizard-step-title">Sales tax</h2>

    @if(!$taxEnabled)

        <p class="tssg-wizard-step-lead">Sales tax is off for this business, so there is nothing to set up here.</p>

        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">
                Invoices and proposals carry no tax fields. If the business charges sales tax, turn on Include Tax under
                <a class="tssg-link" href="{!! esc_url($billingUrl) !!}">Settings, Billing</a>, then come back to this step.
            </p>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @elseif($taxSetUp)

        <p class="tssg-wizard-step-lead">Sales tax is set up.</p>

        <div class="tssg-wizard-card">
            <ul class="tssg-setup-points">
                @foreach($taxLines as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <p class="description">
                @if($isLive)
                    Rates and agencies are kept on the <a class="tssg-link" href="{!! esc_url($taxesUrl) !!}">Taxes page</a>.
                @else
                    More rates and agencies are added on the Taxes page, once Books is set up.
                @endif
            </p>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @elseif(!$chartReady)

        <p class="tssg-wizard-step-lead">The agency you file with gets an account of its own on the chart.</p>

        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">Create the chart of accounts first.</p>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-go="chart">Open the Chart step</button>
            </div>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-skip>Skip</button>
        </footer>

    @else

        <p class="tssg-wizard-step-lead">Who the business files its sales tax with, how often, and the rate it charges.</p>

        @if(!$isLive)
            @include('admin.modules.setup.partials.setup-optional', ['later' => $optionalSteps['taxes']['later']])
        @endif

        <div class="tssg-wizard-card">
            <div class="tssg-setup-form">
                <label class="tssg-setup-form__field tssg-setup-form__field--wide">
                    <span>Agency name</span>
                    <input type="text" maxlength="150" placeholder="e.g. South Carolina Department of Revenue" autocomplete="off" data-setup-tax="agency_name">
                    <span class="field-hint">Who you file the return with and pay.</span>
                </label>

                <label class="tssg-setup-form__field">
                    <span>How often you file</span>
                    <select data-setup-tax="cadence" autocomplete="off">
                        @foreach($taxCadences as $value => $label)
                            <option value="{{ $value }}" {{ $value === 'quarterly' ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="tssg-setup-form__field">
                    <span>Due day</span>
                    <input type="number" min="1" max="31" step="1" value="20" inputmode="numeric" autocomplete="off" data-setup-tax="due_day">
                    <span class="field-hint">The day of the following month a return is due.</span>
                </label>

                <label class="tssg-setup-form__field">
                    <span>Rate name</span>
                    <input type="text" maxlength="150" value="{{ $taxRateName }}" autocomplete="off" data-setup-tax="rate_name">
                </label>

                <label class="tssg-setup-form__field">
                    <span>Percentage</span>
                    <span class="tssg-setup-percent">
                        <input type="text" inputmode="decimal" placeholder="0.00" value="{{ $taxPercent }}" autocomplete="off" data-setup-tax="percent">
                        <span class="tssg-setup-percent__sign" aria-hidden="true">%</span>
                    </span>
                </label>
            </div>

            <p class="description">New invoices start at this rate, from the Books start date on. Until sales tax is set up, the tax you charge is still counted: it waits as Not assigned.</p>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            @if(!$isLive)
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
                <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-setup-go="done">Finish now</button>
            @endif
            <button type="button" class="tssg-btn tssg-btn-primary" data-setup-next="taxes">Next</button>
        </footer>

    @endif

</div>

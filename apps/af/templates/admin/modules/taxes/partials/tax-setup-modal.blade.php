<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-setup-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The setup modal (modules/taxes.md 4), a Works Admin's, on the empty
    Sales tax tab: the agency the business files with, how often and
    on which day, and the rate it charges, the last two fields filled
    from the Billing tab's percentage. taxes.js binds it through
    TSSGFormModal and posts tssg_af_tax_setup, which is
    TaxService::setUp(): the agency with its sub-account, the rate as
    the default, one part from the Books start date, then the
    invoices that already charged the percentage posted again under
    the agency, which the modal says while such tax stands collected.

    Variables: $setupName, $setupPercent, $cadences, $looseTax
--}}

<div id="tssg-tax-setup-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-setup-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-setup-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-setup-title">Set up sales tax</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-setup-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-taxes-modal-field">
                <label for="tssg-tax-setup-agency">Agency name</label>
                <input type="text" id="tssg-tax-setup-agency" class="widefat" maxlength="150" placeholder="e.g. South Carolina Department of Revenue" autocomplete="off">
                <span class="field-hint">Who you file the return with and pay.</span>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-setup-cadence">How often you file</label>
                        <select id="tssg-tax-setup-cadence" class="widefat" autocomplete="off">
                            @foreach($cadences as $value => $label)
                                <option value="{{ $value }}" {{ $value === 'quarterly' ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-setup-due-day">Due day</label>
                        <input type="number" id="tssg-tax-setup-due-day" class="widefat" min="1" max="31" step="1" value="20" inputmode="numeric" autocomplete="off">
                        <span class="field-hint">The day of the following month a return is due.</span>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-setup-rate">Rate name</label>
                        <input type="text" id="tssg-tax-setup-rate" class="widefat" maxlength="150" value="{{ $setupName }}" autocomplete="off">
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-setup-percent">Percentage</label>
                        <div class="tssg-taxes-amount-wrap is-percent">
                            <input type="text" id="tssg-tax-setup-percent" class="widefat" inputmode="decimal" placeholder="0.00" value="{{ $setupPercent }}" autocomplete="off">
                            <span class="tssg-taxes-amount-symbol" aria-hidden="true">%</span>
                        </div>
                    </div>
                </div>
            </div>

            <p class="field-hint">New invoices start at this rate. Add more rates and agencies on the Rates tab afterwards.</p>
            @if(($looseTax ?? '') !== '')
                <p class="field-hint">Invoices that already charged this percentage are posted again, so their tax stands under this agency. No amount on them changes.</p>
            @endif

            <div class="tssg-send-feedback" id="tssg-tax-setup-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-setup-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-setup-submit">Set up sales tax</button>
        </div>

    </div>
</div>

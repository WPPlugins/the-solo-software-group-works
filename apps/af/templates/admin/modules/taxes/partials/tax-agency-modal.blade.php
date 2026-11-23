<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-agency-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The agency modal (modules/taxes.md 4), a Works Admin's: Name, How
    often you file and Due day. taxes.js binds it through
    TSSGFormModal and posts tssg_af_tax_agency_create, which is
    TaxService::createAgency(): the agency and its sub-account under
    Sales Tax Payable. Opened from the rate modal's New agency row it
    sits one step above that modal (taxes.css) and hands the new
    agency back to its select; opened on its own it reloads the tab.

    Variables: $cadences array<string, string>
--}}

<div id="tssg-tax-agency-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-agency-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-agency-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-agency-title">Add agency</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-agency-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-taxes-modal-field">
                <label for="tssg-tax-agency-name">Name</label>
                <input type="text" id="tssg-tax-agency-name" class="widefat" maxlength="150" placeholder="e.g. South Carolina Department of Revenue" autocomplete="off">
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-agency-cadence">How often you file</label>
                        <select id="tssg-tax-agency-cadence" class="widefat" autocomplete="off">
                            @foreach($cadences as $value => $label)
                                <option value="{{ $value }}" {{ $value === 'quarterly' ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-agency-due-day">Due day</label>
                        <input type="number" id="tssg-tax-agency-due-day" class="widefat" min="1" max="31" step="1" value="20" inputmode="numeric" autocomplete="off">
                        <span class="field-hint">The day of the following month a return is due.</span>
                    </div>
                </div>
            </div>

            <div class="tssg-send-feedback" id="tssg-tax-agency-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-agency-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-agency-submit">Add agency</button>
        </div>

    </div>
</div>

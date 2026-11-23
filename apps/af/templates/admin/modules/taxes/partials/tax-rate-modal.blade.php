<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-rate-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The rate modal (modules/taxes.md 4), a Works Admin's, on the Rates
    tab: Name, Percentage, Agency (the live agencies under New agency,
    which opens the agency modal over this one and comes back with
    the new agency chosen; the one agency there is comes chosen, and
    with several the person chooses, taxes.js) and From, the first day the
    percentage applies, which starts on the Books start date or on
    today without one. taxes.js binds it through TSSGFormModal and
    posts tssg_af_tax_rate_create, which is TaxService::createRate():
    the rate with its one part, the first rate becoming the default.
    More parts are added on the rate's page.

    Variables: $agencyOptions array<int, string>, $fromDefault
--}}

<div id="tssg-tax-rate-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-rate-title"
     data-from="{{ $fromDefault }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-rate-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-rate-title">Add rate</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-rate-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-rate-name">Name</label>
                        <input type="text" id="tssg-tax-rate-name" class="widefat" maxlength="100" placeholder="e.g. Charleston 9%" autocomplete="off">
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-rate-percent">Percentage</label>
                        <div class="tssg-taxes-amount-wrap is-percent">
                            <input type="text" id="tssg-tax-rate-percent" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                            <span class="tssg-taxes-amount-symbol" aria-hidden="true">%</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-rate-agency">Agency</label>
                        {{-- The searchable select, with New agency as its
                             create row: taxes.js opens the agency modal
                             over this one and hands the new agency back. --}}
                        <select id="tssg-tax-rate-agency"
                                class="widefat"
                                autocomplete="off"
                                data-searchable="true"
                                data-empty-text="No agency yet. Add one with New agency."
                                data-add-new='[{"label":"New agency","event":"agency"}]'>
                            <option value="">Choose an agency</option>
                            @foreach($agencyOptions as $agencyId => $name)
                                <option value="{{ $agencyId }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="field-hint">Who this tax is paid to.</span>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-rate-from">From</label>
                        <input type="date" id="tssg-tax-rate-from" class="widefat" value="{{ $fromDefault }}" autocomplete="off">
                        <span class="field-hint">The first day the percentage applies. The agency's filing periods run from this day's, so an earlier day brings earlier periods to mark filed.</span>
                    </div>
                </div>
            </div>

            <p class="field-hint">A rate paid to more than one agency gets its other parts on its own page.</p>

            <div class="tssg-send-feedback" id="tssg-tax-rate-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-rate-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-rate-submit">Add rate</button>
        </div>

    </div>
</div>

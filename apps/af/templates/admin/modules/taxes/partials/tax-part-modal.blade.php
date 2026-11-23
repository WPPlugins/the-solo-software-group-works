<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-part-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    A part's form on the rate page, for Add a part and for Edit: Name,
    Percentage, Agency and From. taxes.js binds it through
    TSSGFormModal, fills it from the row on Edit and posts
    tssg_af_tax_part_add or tssg_af_tax_part_save. A part a posted
    invoice uses opens with its name alone to change, since an issued
    invoice keeps what it charged and where it posted; the note says
    so and points at Change percentage.

    Variables: $model TaxRate, $agencyOptions array<int, string>,
    $fromDefault
--}}

<div id="tssg-tax-part-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-part-title"
     data-rate-id="{{ $model->id }}"
     data-from="{{ $fromDefault }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-part-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-part-title">Add a part</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-part-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-name">Name</label>
                        <input type="text" id="tssg-tax-part-name" class="widefat" maxlength="100" placeholder="e.g. Charleston County" autocomplete="off">
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-percent">Percentage</label>
                        <div class="tssg-taxes-amount-wrap is-percent">
                            <input type="text" id="tssg-tax-part-percent" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                            <span class="tssg-taxes-amount-symbol" aria-hidden="true">%</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-agency">Agency</label>
                        <select id="tssg-tax-part-agency" class="widefat" autocomplete="off" data-searchable="true">
                            <option value="">Choose an agency</option>
                            @foreach($agencyOptions as $agencyId => $name)
                                <option value="{{ $agencyId }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-part-from">From</label>
                        <input type="date" id="tssg-tax-part-from" class="widefat" value="{{ $fromDefault }}" autocomplete="off">
                    </div>
                </div>
            </div>

            <p class="field-hint" id="tssg-tax-part-used-note" hidden>Posted invoices use this part, so its percentage, agency and first day stay. Use Change percentage to start a new one.</p>

            <div class="tssg-send-feedback" id="tssg-tax-part-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-part-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-part-submit">Add part</button>
        </div>

    </div>
</div>

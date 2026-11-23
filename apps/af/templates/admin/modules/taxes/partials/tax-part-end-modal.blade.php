<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-part-end-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    End, on the rate page: the last day a part applies, for a tax that
    stops (an agency that no longer collects it). taxes.js binds it
    through TSSGFormModal and posts tssg_af_tax_part_end; a day before
    the last invoice that used the part is refused by TaxService with
    the invoice and the first day that works, shown in place. The part
    then sits under Past percentages once that day has passed.

    Variables: $today
--}}

<div id="tssg-tax-part-end-modal"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-part-end-title"
     data-today="{{ $today }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-part-end-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-part-end-title">End this part</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-part-end-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-taxes-modal-field">
                <strong id="tssg-tax-part-end-label"></strong>
            </div>

            <div class="tssg-taxes-modal-field">
                <label for="tssg-tax-part-end-day">Last day</label>
                <input type="date" id="tssg-tax-part-end-day" class="widefat" value="{{ $today }}" autocomplete="off">
                <span class="field-hint">Invoices issued after this day no longer charge it. Invoices issued on or before it keep it.</span>
            </div>

            <div class="tssg-send-feedback" id="tssg-tax-part-end-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-part-end-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-tax-part-end-submit">End</button>
        </div>

    </div>
</div>

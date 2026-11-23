<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-tax-id.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Tax ID field (modules/vendors.md 4): once a number is stored
    the field reads its kind and last four with Replace and Clear;
    otherwise, or after Replace, the kind select, the number and Save.
    The number posts to tssg_af_vendor_tax_id_save alone (vendors.js)
    and never rides the autosave; the answer carries the last four and
    nothing more.

    Variables: $model (the vendor), $taxIdKinds
--}}

<div class="field tssg-vendor-tax-id"
     id="tssg-vendor-tax-id"
     data-vendor-id="{{ $model->id }}"
     data-stored="{{ $model->hasTaxId() ? '1' : '0' }}">

    <label class="field-label" for="tssg-vendor-tax-id-input"><strong>Tax ID</strong></label>

    <div class="tssg-vendor-tax-id-stored" @if(!$model->hasTaxId()) hidden @endif>
        <span class="tssg-vendor-tax-id-label" id="tssg-vendor-tax-id-label">{{ $model->hasTaxId() ? $model->taxIdKindLabel() . ' •••• ' . $model->tax_id_last4 . ($model->taxIdReadable() ? '' : ', which can no longer be read. Replace it.') : '' }}</span>
        <button type="button" class="tssg-btn tssg-btn-secondary tssg-vendor-tax-id-replace">Replace</button>
        <button type="button" class="tssg-btn tssg-btn-secondary tssg-vendor-tax-id-clear">Clear</button>
    </div>

    <div class="tssg-vendor-tax-id-form" @if($model->hasTaxId()) hidden @endif>
        <select class="tssg-vendor-tax-id-kind" aria-label="Kind of tax ID" autocomplete="off">
            @foreach($taxIdKinds as $kind => $label)
                <option value="{{ $kind }}" {{ (string) ($model->tax_id_kind ?? 'ein') === (string) $kind ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <input type="text"
               id="tssg-vendor-tax-id-input"
               class="widefat tssg-vendor-tax-id-input"
               inputmode="numeric"
               autocomplete="off"
               placeholder="12-3456789"
               maxlength="20">
        <button type="button" class="tssg-btn tssg-btn-primary tssg-vendor-tax-id-save">Save</button>
        <button type="button" class="tssg-btn tssg-btn-secondary tssg-vendor-tax-id-cancel" @if(!$model->hasTaxId()) hidden @endif>Cancel</button>
    </div>

    <span class="field-hint">Nine digits, kept encrypted. Only the last four show here, and the number is replaced whole, never edited.</span>
</div>

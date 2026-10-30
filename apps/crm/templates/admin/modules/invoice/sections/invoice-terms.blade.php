<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-terms.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Terms textarea prefills from Settings cascade (done in controller).
    Editing saves to terms_override for this invoice only.

    Variables from InvoiceEditController::afterModelLoaded():
      $model         (Invoice)
      $resolvedTerms (string)
--}}

<x-tssg.section title="Terms and Conditions" id="tssg-terms-section">
    <x-tssg.textarea
        :model="$model"
        name="terms_override"
        label=""
        placeholder="Payment terms and conditions for this invoice"
        :rows="8"
    >
        <x-slot:after>
            <p class="field-hint">
                Prefilled from
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-settings&tab=documents') . '#terms_invoice') !!}"
                   target="_blank">Settings</a>.
                Edit to override for this invoice only.
            </p>
        </x-slot:after>
    </x-tssg.textarea>
</x-tssg.section>

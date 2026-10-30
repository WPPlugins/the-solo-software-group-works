<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/sections/client-billing.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Billing panel. Shown when either billing feature is on
    (billingPanelVisible from ClientSidebarController). Each
    field is gated by its own flag so the panel only ever
    shows controls for enabled features.
--}}

<x-tssg.section title="Billing">

    {{-- Client currency override --}}
    @if($multiCurrencyEnabled)
        <x-tssg.select
            :model="$model"
            name="currency"
            label="Billing Currency"
            :header="$defaultCurrencyHeader"
            :options="$currencyOptions"
            :searchable="true" />
    @endif

    {{-- Tax exemption --}}
    @if($taxEnabled)
        <x-tssg.checkbox
            :model="$model"
            name="tax_exempt"
            label=""
            hint="This client is tax exempt" />
    @endif

    {{-- Credit notes for this client --}}
    @if(($creditNoteCount ?? 0) > 0)
        <p class="tssg-billing-credit-link">
            <a href="{!! esc_url($creditNotesUrl) !!}">
                View {{ $creditNoteCount }} credit {{ $creditNoteCount === 1 ? 'note' : 'notes' }}
            </a>
        </p>
    @endif

</x-tssg.section>

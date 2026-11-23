<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/partials/invoice-chase-held.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The notice on an invoice whose reminders and late fees are held
    (INVOICES.md, Reminders held): an invoice the move from another
    product brought in. It says both things that are off and why, the
    credit the client holds where they hold one that has not been
    used, and carries the one button that turns them on, centered in
    core's button row. Drawn inside
    #tssg-region-chase and refreshed with the page's other money
    regions, so it goes the moment the hold is released. invoice.js
    posts tssg_invoice_chase_release.

    Variables from InvoiceEditController::regionData():
      $model           (Invoice)
      $chaseHeld       (bool)    whether the invoice is held
      $chaseCreditLine (string)  "Amy's Bird Sanctuary holds a credit of $50.00.", '' for none
--}}

@if(!empty($chaseHeld))
    <div class="tssg-notice tssg-notice-info tssg-notice-chase-held">
        <strong>Reminders and late fees are held on this invoice.</strong>
        <p>
            It was imported from QuickBooks, so nobody is reminded and no late fee is added until you turn them on.
            @if($chaseCreditLine !== '')
                {{ $chaseCreditLine }}
            @endif
        </p>
        <div class="tssg-btn-row">
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    data-invoice-chase-release
                    data-invoice-id="{{ $model->id }}">
                Turn on reminders and late fees
            </button>
        </div>
    </div>
@endif

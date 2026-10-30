<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-deposit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Deposit config section for quotes and custom proposals.

    The control itself is <x-tssg.deposit-control>: a No deposit /
    Flat / Percent toggle over the amount, its percent preview, and
    the due term. Everything about how the deposit is set lives
    there; this section adds the linked invoice once one exists.

    Variables (AbstractProposalEditController):
      $model                (AbstractProposal)
      $depositInvoiceLabel  (string)  empty when no linked deposit
--}}

<x-tssg.section title="Deposit" id="tssg-deposit-section">

    <x-tssg.deposit-control :model="$model" />

    @if($depositInvoiceLabel !== '')
        <div class="field">
            <label class="field-label">Linked Deposit Invoice</label>
            <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $model->deposit_invoice_id)) !!}"
               class="field-value-link">
                {{ $depositInvoiceLabel }}
            </a>
        </div>
    @endif

</x-tssg.section>

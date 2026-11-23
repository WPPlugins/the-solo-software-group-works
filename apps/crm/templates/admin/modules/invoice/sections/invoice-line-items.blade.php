<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-line-items.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.line-item-section
    title="Line Items"
    section-id="tssg-line-items-section"
    ajax-action="tssg_invoice_line_item"
    parent-id-name="invoice_id"
    :parent-id="(int) $model->id"
    add-label="Line Item"
    :empty="empty($lineItems)"
    :locked="$isLocked ?? false"
>
    @foreach($lineItems as $item)
        <x-tssg.line-item-row
            :item="$item"
            :show-financials="true"
            :currency="$model->effectiveCurrency()"
            placeholder="e.g. Web Development"
            :badge="$item->hasProposalSource() ? 'Proposal' : ($item->carriedBadge() ?: null)" />
    @endforeach
</x-tssg.line-item-section>

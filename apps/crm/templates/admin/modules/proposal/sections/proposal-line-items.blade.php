<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-line-items.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.line-item-section
    title="Line Items"
    section-id="tssg-line-items-section"
    ajax-action="tssg_proposal_line_item"
    parent-id-name="proposal_id"
    :parent-id="(int) $model->id"
    add-label="Line Item"
    :empty="empty($lineItems)"
    :locked="$isLocked"
>
    @foreach($lineItems as $item)
        <x-tssg.line-item-row
            :item="$item"
            :show-financials="true"
            :currency="$model->effectiveCurrency()"
            :change-role="$item->change_role"
            :show-rate-basis="$model->type === 'service_plan'"
            placeholder="e.g. Logo Design" />
    @endforeach
</x-tssg.line-item-section>

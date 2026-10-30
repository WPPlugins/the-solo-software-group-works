<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/job-cost-tracker.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Cost tracker. $costTracker dict comes from
    AbstractJobEditController::buildCostTracker():
        hasProposed / proposedAmountFormatted
        hasInvoiced / invoicedAmountFormatted
        hasProfitLoss / profitLoss (raw) / profitLossFormatted

    Profit/loss positive/negative class is picked inline --
    pure presentation logic stays in the blade.
--}}

<x-tssg.section title="Cost Tracker"
    hint="Internal only. Never shown to clients.">

    {{-- Editable cost fields --}}
    <div class="form-row">
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="estimated_cost"
                label="Estimated Cost"
                placeholder="0.00"
                data-format="currency"
            />
        </div>
        <div class="form-col">
            <x-tssg.field
                :model="$model"
                name="actual_cost"
                label="Actual Cost"
                placeholder="0.00"
                data-format="currency"
            />
        </div>
    </div>

    {{-- Read-only linked amounts --}}
    <div class="tssg-cost-summary">
        @if($costTracker['hasProposed'])
            <div class="tssg-cost-row">
                <span class="tssg-cost-label">Proposed Amount</span>
                <span class="tssg-cost-value">{{ $costTracker['proposedAmountFormatted'] }}</span>
            </div>
        @endif

        @if($costTracker['hasInvoiced'])
            <div class="tssg-cost-row">
                <span class="tssg-cost-label">Invoiced Amount</span>
                <span class="tssg-cost-value">{{ $costTracker['invoicedAmountFormatted'] }}</span>
            </div>
        @endif

        @if($costTracker['hasProfitLoss'])
            <div class="tssg-cost-row tssg-cost-total">
                <span class="tssg-cost-label">Profit / Loss</span>
                <span class="tssg-cost-value {{ $costTracker['profitLoss'] >= 0 ? 'tssg-cost-positive' : 'tssg-cost-negative' }}">
                    {{ $costTracker['profitLossFormatted'] }}
                </span>
            </div>
        @endif
    </div>

</x-tssg.section>

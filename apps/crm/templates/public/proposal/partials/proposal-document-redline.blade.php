<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/partials/proposal-document-redline.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Change order redline: a full restatement of the current
    agreement with this order's changes marked inline. Carried
    lines read normally, added lines are marked, removed lines are
    struck with a credit annotation. Totals are tax-honest: the
    new agreement's normal block, framed by the previously agreed
    figure and this order's net change.

    Variables inherited from ProposalService::renderDocument():
      $redlineRows               (array)  role-tagged rows
      $showQtyRate               (bool)
      $previouslyAgreedFormatted (string)
      $subtotalFormatted         (string)
      $discountAmountFormatted   (string)  effective, already clamped
      $discountPercentDisplay    (string)  '' when not percent
      $taxRatePercent            (string)
      $taxAmountFormatted        (string)
      $totalFormatted            (string)
      $netChangeFormatted        (string)
      $proposal                  (AbstractProposal)
--}}

<table class="proposal-items proposal-redline">
    <thead>
        <tr>
            <th>Item</th>
            @if($showQtyRate)
                <th>Qty</th>
                <th>Rate</th>
            @endif
            <th>Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach($redlineRows as $row)
            <tr class="proposal-item proposal-item--{{ $row['role'] }}">
                <td>
                    <div class="proposal-item-title">
                        <span class="proposal-item-title-text">{{ $row['title'] }}</span>
                        @if($row['roleLabel'] !== '')
                            <span class="proposal-item-tag proposal-item-tag--{{ $row['role'] }}">{{ $row['roleLabel'] }}</span>
                        @endif
                    </div>
                    @if($row['description'] !== '')
                        <div class="proposal-item-desc">{{ $row['description'] }}</div>
                    @endif
                    @if($row['taxNote'] !== '')
                        <div class="proposal-item-tax">{{ $row['taxNote'] }}</div>
                    @endif
                </td>
                @if($showQtyRate)
                    <td class="proposal-item-qty">{{ $row['qtyDisplay'] }}</td>
                    <td class="proposal-item-rate">{{ $row['rateFormatted'] }}</td>
                @endif
                <td>
                    <span class="proposal-item-amount">{{ $row['amountFormatted'] }}</span>
                    @if($row['creditFormatted'] !== '')
                        <div class="proposal-item-credit">{{ $row['creditFormatted'] }}</div>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="proposal-totals">
    <div class="proposal-totals-row proposal-totals-reference">
        <span class="proposal-totals-label">Previously agreed</span>
        <span class="proposal-totals-value">{{ $previouslyAgreedFormatted }}</span>
    </div>

    <div class="proposal-totals-row">
        <span class="proposal-totals-label">Subtotal</span>
        <span class="proposal-totals-value">{{ $subtotalFormatted }}</span>
    </div>

    @if($proposal->discount_amount > 0)
        <div class="proposal-totals-row">
            <span class="proposal-totals-label">
                Discount{{ $discountPercentDisplay }}
            </span>
            <span class="proposal-totals-value">({{ $discountAmountFormatted }})</span>
        </div>
    @endif

    @if($proposal->tax_amount > 0)
        <div class="proposal-totals-row">
            <span class="proposal-totals-label">Tax ({{ $taxRatePercent }}%)</span>
            <span class="proposal-totals-value">{{ $taxAmountFormatted }}</span>
        </div>
    @endif

    <div class="proposal-totals-row is-total">
        <span>New Agreement Total</span>
        <span>{{ $totalFormatted }}</span>
    </div>

    <div class="proposal-totals-row proposal-totals-net">
        <span class="proposal-totals-label">Net change of this order</span>
        <span class="proposal-totals-value">{{ $netChangeFormatted }}</span>
    </div>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/bill-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The bill's actions (modules/expenses.md 4): Record payment,
    disabled with "Finish the bill first." on a draft and "Nothing is
    owed on this bill." at zero balance; Vendor credit; Void, a Works
    Manager's, refused with the payments sentence; and, while the bill
    is a draft, Discard, which opens the Done prompt's modal. The
    content of #tssg-region-bill-actions, swapped by
    BillViewRefreshHandler, so every trigger here is delegated
    (expenses.js); the modals stand outside the region.

    Variables: $model (the bill), $canPay, $payHint, $canCredit,
    $creditHint, $canVoid, $voidHint, $balanceRaw, $title, $isDraftNow
--}}

<div class="tssg-action-item">
    <button type="button"
            class="tssg-send-btn tssg-btn-primary tssg-bill-pay-btn"
            data-bill-id="{{ $model->id }}"
            data-vendor-id="{{ (int) $model->vendor_id }}"
            data-balance="{{ $balanceRaw }}"
            @if(!$canPay) disabled @endif>
        <span class="dashicons dashicons-money-alt"></span>
        Record payment
    </button>
    <span class="field-hint">{{ $canPay ? 'Pay this bill, or part of it. A remainder is kept for a later bill.' : $payHint }}</span>
</div>

<div class="tssg-action-item">
    <button type="button"
            class="tssg-send-btn tssg-bill-credit-btn"
            data-bill-id="{{ $model->id }}"
            data-balance="{{ $balanceRaw }}"
            @if(!$canCredit) disabled @endif>
        <span class="dashicons dashicons-tag"></span>
        Vendor credit
    </button>
    <span class="field-hint">{{ $canCredit ? 'A credit from the vendor, taken off this bill at once.' : $creditHint }}</span>
</div>

<div class="tssg-action-item">
    <button type="button"
            class="tssg-send-btn tssg-btn-danger tssg-bill-void-btn"
            data-kind="bill"
            data-id="{{ $model->id }}"
            data-reference="{{ $title }}"
            @if(!$canVoid) disabled @endif>
        <span class="dashicons dashicons-dismiss"></span>
        Void
    </button>
    <span class="field-hint">{{ $canVoid ? 'Reverses the bill in the books. Its number and its history stay.' : $voidHint }}</span>
</div>

@if($isDraftNow && !$model->isHeldForReview())
    <div class="tssg-action-item">
        <button type="button" class="tssg-send-btn tssg-document-discard-btn">
            <span class="dashicons dashicons-trash"></span>
            Discard
        </button>
        <span class="field-hint">Throws this unfinished bill away. Nothing has been counted, and nothing is left behind.</span>
    </div>
@endif

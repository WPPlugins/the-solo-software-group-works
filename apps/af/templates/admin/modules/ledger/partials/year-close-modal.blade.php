<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/year-close-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Close the year (a Works Manager): what the closing entry moves and
    what the lock date does, then one button. ledger.js binds it
    through TSSGFormModal and posts tssg_af_year_close.

    The Taxes page's Year-end tab draws the same modal and says how
    many of its checklist items are still open before the question.

    Variables: $fiscalYear, $yearToLabel, $netLabel, $netIsProfit,
    $lockDateLabel, and from the Year-end tab $openItems
--}}

<div id="tssg-close-modal"
     class="tssg-modal-overlay tssg-ledger-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-close-modal-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-close-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-close-modal-title">Close fiscal year {{ $fiscalYear }}</h2>
            <button type="button" class="tssg-modal-close" id="tssg-close-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <input type="hidden" id="tssg-close-fiscal-year" value="{{ $fiscalYear }}">

            @if(($openItems ?? 0) > 0)
                <p class="tssg-modal-message tssg-ledger-close-open">
                    {{ $openItems }} checklist {{ $openItems === 1 ? 'item is' : 'items are' }} still open for this year.
                </p>
            @endif

            <p class="tssg-modal-message">
                One closing entry dated {{ $yearToLabel }} moves the year's {{ $netIsProfit ? 'net profit' : 'net loss' }} of {{ $netLabel }} to Retained Earnings.
                The lock date moves to {{ $yearToLabel }} unless it is already later{{ $lockDateLabel === 'None' ? '' : ' (it is ' . $lockDateLabel . ' now)' }}.
                A Works Admin can reopen the year, which reverses the entry and leaves the lock date where it is.
            </p>

            <div class="tssg-send-feedback" id="tssg-close-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-close-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-close-submit">Close the year</button>
        </div>

    </div>
</div>

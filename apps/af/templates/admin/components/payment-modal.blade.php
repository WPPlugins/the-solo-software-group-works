<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/payment-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The payment modal (PaymentModal) on the tssg-modal-* classes of
    header.css; expenses.js binds it through TSSGFormModal as
    TSSGBooksPayment, asks tssg_af_payment_items for the vendor's open
    bills when it opens, fills the Bills list in order up to the
    amount, and posts tssg_af_payment_record, asking first when the
    server answers that the date is after today.
--}}

<div id="tssg-books-payment"
     class="tssg-modal-overlay tssg-expenses-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-books-payment-title"
     data-owner-account="{{ $ownerAccountId }}"
     data-last-account="{{ $lastAccountId }}"
     data-symbol="{{ $currencySymbol }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-books-payment-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-books-payment-title">Record payment</h2>
            <button type="button" class="tssg-modal-close" id="tssg-books-payment-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-expenses-modal-field">
                <span class="tssg-expenses-modal-label">Paid to</span>
                <strong id="tssg-books-payment-vendor"></strong>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-payment-amount">Amount</label>
                        <div class="tssg-expenses-amount-wrap">
                            <span class="tssg-expenses-amount-symbol" aria-hidden="true">{{ $currencySymbol }}</span>
                            <input type="text" id="tssg-books-payment-amount" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-payment-date">Date</label>
                        <input type="date"
                               id="tssg-books-payment-date"
                               class="widefat"
                               value="{{ $today }}"
                               min="{{ $firstOpenDay }}"
                               max="{{ $latestDate }}"
                               data-books-date="payment"
                               data-today="{{ $today }}"
                               data-books-start="{{ $booksStart }}"
                               data-books-start-label="{{ $booksStartLabel }}"
                               data-latest-label="{{ $latestLabel }}"
                               aria-describedby="tssg-books-payment-date-hint">
                        <span class="field-hint tssg-books-date-hint" id="tssg-books-payment-date-hint" aria-live="polite" hidden></span>
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-payment-method">Method</label>
                        <select id="tssg-books-payment-method" class="widefat" autocomplete="off">
                            @foreach($methods as $method => $label)
                                <option value="{{ $method }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-payment-reference">Reference</label>
                        <input type="text" id="tssg-books-payment-reference" class="widefat" maxlength="100" placeholder="Check number or confirmation" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="tssg-expenses-modal-field">
                <label for="tssg-books-payment-account">Paid from</label>
                <select id="tssg-books-payment-account" class="widefat" autocomplete="off" data-searchable="true">
                    <option value="">Choose an account</option>
                    @include('admin.modules.expenses.partials.paying-account-options', ['accounts' => $accounts, 'selected' => $lastAccountId])
                    @if($ownerAccountId > 0)
                        <option value="{{ $ownerAccountId }}" {{ $ownerAccountId === $lastAccountId ? 'selected' : '' }}>My own money</option>
                    @endif
                </select>
            </div>

            <div class="tssg-expenses-modal-field">
                <label for="tssg-books-payment-memo">Memo</label>
                <textarea id="tssg-books-payment-memo" class="widefat" rows="2" placeholder="Optional"></textarea>
            </div>

            <div class="tssg-expenses-modal-field">
                <span class="tssg-expenses-modal-label">What it pays</span>
                <div id="tssg-books-payment-bills" class="tssg-payment-bills" aria-live="polite"></div>
                <span class="field-hint" id="tssg-books-payment-remainder" hidden></span>
            </div>

            <div class="tssg-send-feedback" id="tssg-books-payment-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-books-payment-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-books-payment-submit">Record payment</button>
        </div>

    </div>
</div>

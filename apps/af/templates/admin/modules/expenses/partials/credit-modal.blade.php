<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/credit-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The vendor credit modal (modules/expenses.md 4): Date with the
    ledger's rules, Amount, Category (the bill's first line's
    preselected) and Reason; saved as issued and applied to the bill at
    once, and refused above the balance with the server's sentence.
    expenses.js binds it through TSSGFormModal and posts
    tssg_af_credit_issue.

    Variables: $model (the bill), $categoryOptions, $firstAccountId,
    $today, $firstOpenDay, $latestDate, $booksStart, $booksStartLabel,
    $latestLabel
--}}

<div id="tssg-books-credit"
     class="tssg-modal-overlay tssg-expenses-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-books-credit-title"
     data-bill-id="{{ (int) $model->id }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-books-credit-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-books-credit-title">Vendor credit</h2>
            <button type="button" class="tssg-modal-close" id="tssg-books-credit-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-credit-amount">Amount</label>
                        <div class="tssg-expenses-amount-wrap">
                            <span class="tssg-expenses-amount-symbol" aria-hidden="true">{{ $currencySymbol ?? '$' }}</span>
                            <input type="text" id="tssg-books-credit-amount" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                        </div>
                        <span class="field-hint" id="tssg-books-credit-balance"></span>
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-expenses-modal-field">
                        <label for="tssg-books-credit-date">Date</label>
                        <input type="date"
                               id="tssg-books-credit-date"
                               class="widefat"
                               value="{{ $today }}"
                               min="{{ $firstOpenDay }}"
                               max="{{ $latestDate }}"
                               data-books-date="credit"
                               data-today="{{ $today }}"
                               data-books-start="{{ $booksStart }}"
                               data-books-start-label="{{ $booksStartLabel }}"
                               data-latest-label="{{ $latestLabel }}"
                               aria-describedby="tssg-books-credit-date-hint">
                        <span class="field-hint tssg-books-date-hint" id="tssg-books-credit-date-hint" aria-live="polite" hidden></span>
                    </div>
                </div>
            </div>

            <div class="tssg-expenses-modal-field">
                <label for="tssg-books-credit-account">Category</label>
                <select id="tssg-books-credit-account" class="widefat" autocomplete="off" data-searchable="true">
                    <option value="">Pick a category</option>
                    @include('admin.modules.expenses.partials.category-options', ['options' => $categoryOptions, 'selected' => (int) $firstAccountId])
                </select>
                <span class="field-hint">The category the credit reduces.</span>
            </div>

            <div class="tssg-expenses-modal-field">
                <label for="tssg-books-credit-reason">Reason</label>
                <textarea id="tssg-books-credit-reason" class="widefat" rows="2" placeholder="Returned goods, a price adjustment"></textarea>
            </div>

            <div class="tssg-send-feedback" id="tssg-books-credit-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-books-credit-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-books-credit-submit">Issue credit</button>
        </div>

    </div>
</div>

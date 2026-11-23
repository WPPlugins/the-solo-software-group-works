<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/tax-filing-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Mark filed modal (TaxFilingModal) on the tssg-modal-* classes
    of header.css; taxes.js binds it through TSSGFormModal, asks
    tssg_af_tax_period_preview for the period when it opens and again
    for a typed amount, and posts tssg_af_tax_period_file or, on a
    filed period, tssg_af_tax_period_pay, asking first when the server
    answers that the payment date is after today.
--}}

<div id="tssg-tax-filing"
     class="tssg-modal-overlay tssg-taxes-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-tax-filing-title"
     data-last-account="{{ $lastAccountId }}"
     data-today="{{ $today }}"
     data-symbol="{{ $currencySymbol }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-tax-filing-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-tax-filing-title">Mark filed</h2>
            <button type="button" class="tssg-modal-close" id="tssg-tax-filing-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-taxes-modal-field">
                <strong id="tssg-tax-filing-period"></strong>
            </div>

            {{-- The period's figures, filled from the preview. --}}
            <dl class="tssg-tax-figures" id="tssg-tax-filing-figures" aria-live="polite"></dl>

            <div class="form-row">
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-filing-filed-on">Filed on</label>
                        <input type="date" id="tssg-tax-filing-filed-on" class="widefat" value="{{ $today }}" max="{{ $today }}" autocomplete="off">
                    </div>
                </div>
                <div class="form-col">
                    <div class="tssg-taxes-modal-field">
                        <label for="tssg-tax-filing-confirmation">Confirmation number</label>
                        <input type="text" id="tssg-tax-filing-confirmation" class="widefat" maxlength="100" placeholder="Optional" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="tssg-taxes-modal-field" id="tssg-tax-filing-paid-wrap">
                <x-tssg.toggle-switch
                    name="tssg_tax_filing_paid"
                    label="I paid it too"
                    :checked="true"
                    input-attr="tax-filing"
                    input-id="tssg-tax-filing-paid" />
            </div>

            <div id="tssg-tax-filing-payment">
                <div class="tssg-taxes-modal-field">
                    <label for="tssg-tax-filing-account">Paid from</label>
                    <select id="tssg-tax-filing-account" class="widefat" autocomplete="off" data-searchable="true">
                        @include('admin.modules.expenses.partials.paying-account-options', ['accounts' => $accountGroups, 'selected' => $lastAccountId])
                        @foreach($ownerAccounts as $accountId => $name)
                            <option value="{{ $accountId }}" {{ (int) $accountId === $lastAccountId ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                        <option value="0" {{ $lastAccountId === 0 || !isset($accounts[$lastAccountId]) ? 'selected' : '' }}>Not sure yet</option>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <div class="tssg-taxes-modal-field">
                            <label for="tssg-tax-filing-paid-on">Paid on</label>
                            <input type="date"
                                   id="tssg-tax-filing-paid-on"
                                   class="widefat"
                                   value="{{ $today }}"
                                   min="{{ $firstOpenDay }}"
                                   max="{{ $latestDate }}"
                                   data-books-date="payment"
                                   data-today="{{ $today }}"
                                   data-books-start="{{ $booksStart }}"
                                   data-books-start-label="{{ $booksStartLabel }}"
                                   data-latest-label="{{ $latestLabel }}"
                                   aria-describedby="tssg-tax-filing-paid-on-hint">
                            <span class="field-hint tssg-books-date-hint" id="tssg-tax-filing-paid-on-hint" aria-live="polite" hidden></span>
                        </div>
                    </div>
                    <div class="form-col">
                        <div class="tssg-taxes-modal-field">
                            <label for="tssg-tax-filing-amount">Amount paid</label>
                            <div class="tssg-taxes-amount-wrap">
                                <span class="tssg-taxes-amount-symbol" aria-hidden="true">{{ $currencySymbol }}</span>
                                <input type="text" id="tssg-tax-filing-amount" class="widefat" inputmode="decimal" placeholder="0.00" autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Drawn when the amount is not the net due: the
                     sentence and the accounts are the preview's. --}}
                <div class="tssg-taxes-modal-field tssg-tax-difference" id="tssg-tax-filing-difference" hidden>
                    <label for="tssg-tax-filing-difference-account" id="tssg-tax-filing-difference-sentence"></label>
                    <select id="tssg-tax-filing-difference-account" class="widefat" autocomplete="off" data-searchable="true"></select>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <div class="tssg-taxes-modal-field">
                            <label for="tssg-tax-filing-method">Method</label>
                            <select id="tssg-tax-filing-method" class="widefat" autocomplete="off">
                                <option value="">Choose a method</option>
                                @foreach($methods as $method => $label)
                                    <option value="{{ $method }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-col">
                        <div class="tssg-taxes-modal-field">
                            <label for="tssg-tax-filing-reference">Reference</label>
                            <input type="text" id="tssg-tax-filing-reference" class="widefat" maxlength="100" placeholder="Optional" autocomplete="off">
                        </div>
                    </div>
                </div>
            </div>

            <p class="field-hint tssg-tax-filing-note">Books records that you filed. It files nothing.</p>

            <div class="tssg-send-feedback" id="tssg-tax-filing-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-tax-filing-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-tax-filing-submit">Mark filed</button>
        </div>

    </div>
</div>

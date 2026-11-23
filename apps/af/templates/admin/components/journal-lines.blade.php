<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/journal-lines.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The journal editor's lines (modules/ledger.md 4), in the invoice
    line item's shape: one card per line with its number, its amount
    and Remove in the head, then the account at full width, the two
    sides sharing one row, the description, the client, a field on
    every line that reads "Add client (optional)" until one is chosen,
    the job, a plain select that fills with the client's jobs once one
    is chosen and empties with it (books-party.js), and the vendor,
    the Books picker reading "Add vendor (optional)" with its New
    vendor row (modules/vendors.md 4, modules/expenses.md 4). Add
    line sits under
    the cards in the invoice editor's dashed add-line look, and the
    running totals follow in a bar that pins on a phone, with the
    reason Post is held under them while it is. The rows live
    in the browser: ledger.js clones the template row for the starting
    rows and every Add line, keeps the running difference, and sends
    the lines as one payload when Post is clicked. The selects inside
    the template are inert until a clone is enhanced, so each
    searchable select binds once per row; the client select asks the
    server as the person types (TSSGSearchable's remote source over
    tssg_af_party_search), and its Clear selection row empties the
    field again; the vendor select asks tssg_af_vendor_search the same
    way, and vendors.js answers its New vendor row with the quick-add
    modal the page includes.
--}}

<div class="tssg-jl"
     id="tssg-journal-lines"
     data-starting-rows="{{ $startingRows }}"
     data-currency-symbol="{{ $currencySymbol }}">

    <div class="tssg-jl-rows"></div>

    <button type="button" class="tssg-jl-add">
        <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
        Add line
    </button>

    <div class="tssg-jl-foot">
        <span class="tssg-jl-running" aria-live="polite">
            <span class="tssg-jl-running-item">Debits <strong class="tssg-jl-sum-debits">{{ $currencySymbol }}0.00</strong></span>
            <span class="tssg-jl-running-item">Credits <strong class="tssg-jl-sum-credits">{{ $currencySymbol }}0.00</strong></span>
            <span class="tssg-jl-running-item">Difference <strong class="tssg-jl-sum-difference is-zero">{{ $currencySymbol }}0.00</strong></span>
        </span>
        <span class="tssg-jl-reason" aria-live="polite" hidden></span>
    </div>

    <template id="tssg-jl-row-template">
        <div class="tssg-jl-row">
            <div class="tssg-jl-row-head">
                <span class="tssg-jl-row-title">Line <span class="tssg-jl-row-number"></span></span>
                <span class="tssg-jl-row-amount" aria-live="polite"></span>
                <button type="button" class="tssg-jl-remove" title="Remove line" aria-label="Remove line">
                    <span class="dashicons dashicons-trash"></span>
                </button>
            </div>

            <div class="tssg-jl-row-body">
                <div class="field">
                    <label class="field-label">Account</label>
                    <select class="widefat tssg-jl-account" data-jl="account_id" data-searchable="true" aria-label="Account" @if($addNewJson()) data-add-new='{{ $addNewJson() }}' @endif>
                        <option value="">Choose an account</option>
                        @foreach($accountGroups as $group => $accounts)
                            <optgroup label="{{ $group }}">
                                @foreach($accounts as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div class="tssg-jl-sides">
                    <div class="field">
                        <label class="field-label">Debit</label>
                        <input type="text" inputmode="decimal" class="widefat tssg-jl-debit" data-jl="debit" data-format="currency" placeholder="0.00" aria-label="Debit">
                    </div>
                    <div class="field">
                        <label class="field-label">Credit</label>
                        <input type="text" inputmode="decimal" class="widefat tssg-jl-credit" data-jl="credit" data-format="currency" placeholder="0.00" aria-label="Credit">
                    </div>
                </div>

                <div class="field">
                    <label class="field-label">Description</label>
                    <input type="text" class="widefat tssg-jl-desc" data-jl="description" maxlength="255" placeholder="Optional" aria-label="Description">
                </div>

                <div class="field">
                    <label class="field-label">Client</label>
                    <select class="widefat tssg-jl-client"
                            data-jl="client_ref"
                            data-searchable="true"
                            data-remote-action="tssg_af_party_search"
                            data-remote-min="2"
                            data-empty-text="Type two or more letters to find a client"
                            aria-label="Client">
                        <option value="">Add client (optional)</option>
                    </select>
                </div>

                <div class="field">
                    <label class="field-label">Job</label>
                    <select class="widefat tssg-jl-job" data-jl="job_ref" aria-label="Job" disabled>
                        <option value="">No job (optional)</option>
                    </select>
                </div>

                <div class="field">
                    <label class="field-label">Vendor</label>
                    <select class="widefat tssg-jl-vendor"
                            data-jl="vendor_id"
                            data-searchable="true"
                            data-remote-action="tssg_af_vendor_search"
                            data-remote-min="2"
                            data-empty-text="Type two or more letters to find a vendor"
                            data-add-new='{{ $vendorAddNewJson() }}'
                            data-vendor-select="1"
                            aria-label="Vendor">
                        <option value="">Add vendor (optional)</option>
                    </select>
                </div>
            </div>
        </div>
    </template>

</div>

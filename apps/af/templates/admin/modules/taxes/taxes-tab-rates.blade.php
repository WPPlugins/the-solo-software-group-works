<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/taxes-tab-rates.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Rates tab (modules/taxes.md 4), in the chart's mould
    (accounting-tab-accounts, whose group classes it draws on;
    ledger.css rides this page for them): the search box, as the
    chart has one; then a Rates group and an Agencies group, each
    read whole, each with its Add button at the upper right for a
    Works Admin, under the Live / Archived toggle with counts, a GET
    form of the module's own that taxes.js submits on change
    (ledger.js, on the page for the Year-end tab's close, submits the
    chart's). Both groups are on the page whole, so the search
    narrows the rows in place as it is typed (taxes.js, each row's
    data-search): a rate by its name, its percentage or what it is
    made of, an agency by its name, how often it files or its
    registration number. The line under the toggle says how many of
    each are showing, since the toggle's counts add the two. A row's
    name
    opens its page. The note under the Rates heading says what a new
    invoice starts at. The Add buttons, the header's Add New options
    and a visit that arrives on #tssg-rate-add or #tssg-agency-add
    open the two modals; the agency modal also opens over the rate
    modal from its New agency row.

    Variables from TaxesController::ratesData(): $showArchived,
    $liveCount, $archivedCount, $rateRows, $agencyRows, $startNote,
    $agencyOptions, $cadences, $fromDefault, $today, $canAdmin
--}}

<div class="tssg-taxes tssg-taxes-rates tssg-ledger">

    <div class="tssg-search-container">
        <x-tssg.paginated-search currentSearch="" placeholder="Search rates and agencies..." />
    </div>

    <form method="get"
          action="{!! esc_url(admin_url('admin.php')) !!}"
          class="tssg-taxes-view">
        <input type="hidden" name="page" value="tssg-taxes">
        <input type="hidden" name="tab" value="rates">
        <div class="tssg-segmented-toggle" role="radiogroup" aria-label="Which rates and agencies to show">
            <label class="tssg-segmented-toggle__option">
                <input type="radio" name="archived" value="" {{ $showArchived ? '' : 'checked' }}>
                <span>Live<span class="tssg-ledger-view-count">{{ $liveCount }}</span></span>
            </label>
            <label class="tssg-segmented-toggle__option">
                <input type="radio" name="archived" value="1" {{ $showArchived ? 'checked' : '' }}>
                <span>Archived<span class="tssg-ledger-view-count">{{ $archivedCount }}</span></span>
            </label>
        </div>
        <noscript>
            <button type="submit" class="tssg-btn tssg-btn-secondary">Show</button>
        </noscript>
    </form>

    <div class="tssg-meta-row">
        <span class="tssg-results-count"
              id="tssg-taxes-rates-count"
              data-rates="{{ count($rateRows) }}"
              data-agencies="{{ count($agencyRows) }}"
              aria-live="polite">
            Showing
            <strong>{{ count($rateRows) }}</strong> {{ count($rateRows) === 1 ? 'rate' : 'rates' }}
            and
            <strong>{{ count($agencyRows) }}</strong> {{ count($agencyRows) === 1 ? 'agency' : 'agencies' }}
        </span>
    </div>

    <hr class="wp-header-end">

    <div class="section tssg-ledger-group" id="tssg-taxes-group-rates">
        <div class="section-header tssg-ledger-group-head">
            <div class="tssg-ledger-group-heading">
                <h3 class="section-title">Rates <span class="tssg-ledger-group-count" data-total="{{ count($rateRows) }}">({{ count($rateRows) }})</span></h3>
                <p class="section-hint">What an invoice charges, by name. {{ $startNote }}</p>
            </div>
            @if($canAdmin && !$showArchived)
                <button type="button"
                        class="tssg-add-new-btn tssg-add-new-btn--direct tssg-taxes-add"
                        id="tssg-tax-rate-add-btn"
                        aria-label="Add rate">
                    <span class="tssg-add-new-icon" aria-hidden="true"><span class="dashicons dashicons-plus"></span></span>
                    <span class="tssg-add-new-label"><span class="tssg-add-new-label-full">Add rate</span><span class="tssg-add-new-label-short">Add</span></span>
                </button>
            @endif
        </div>

        @if($rateRows === [])
            <p class="tssg-sidebar-empty-state">{{ $showArchived ? 'No archived rates.' : 'No rates yet.' }}</p>
        @else
            <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
                <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table tssg-taxes-group-table">
                    <thead>
                        <tr>
                            <th class="manage-column column-primary">Name</th>
                            <th class="manage-column">Percentage</th>
                            <th class="manage-column">Made of</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rateRows as $rate)
                            <x-tssg.tax-rate-row :rate="$rate" />
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="tssg-sidebar-empty-state tssg-taxes-no-match" hidden>No rate matches the search.</p>
        @endif
    </div>

    <div class="section tssg-ledger-group" id="tssg-taxes-group-agencies">
        <div class="section-header tssg-ledger-group-head">
            <div class="tssg-ledger-group-heading">
                <h3 class="section-title">Agencies <span class="tssg-ledger-group-count" data-total="{{ count($agencyRows) }}">({{ count($agencyRows) }})</span></h3>
                <p class="section-hint">Who each tax is paid to. Each agency has its own account under Sales Tax Payable and its own filing periods.</p>
            </div>
            @if($canAdmin && !$showArchived)
                <button type="button"
                        class="tssg-add-new-btn tssg-add-new-btn--direct tssg-taxes-add"
                        id="tssg-tax-agency-add-btn"
                        aria-label="Add agency">
                    <span class="tssg-add-new-icon" aria-hidden="true"><span class="dashicons dashicons-plus"></span></span>
                    <span class="tssg-add-new-label"><span class="tssg-add-new-label-full">Add agency</span><span class="tssg-add-new-label-short">Add</span></span>
                </button>
            @endif
        </div>

        @if($agencyRows === [])
            <p class="tssg-sidebar-empty-state">{{ $showArchived ? 'No archived agencies.' : 'No agencies yet.' }}</p>
        @else
            <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
                <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table tssg-taxes-group-table">
                    <thead>
                        <tr>
                            <th class="manage-column column-primary">Name</th>
                            <th class="manage-column">How often you file</th>
                            <th class="manage-column">Next due</th>
                            <th class="manage-column text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($agencyRows as $agency)
                            <x-tssg.tax-agency-row :agency="$agency" :today="$today" />
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="tssg-sidebar-empty-state tssg-taxes-no-match" hidden>No agency matches the search.</p>
        @endif
    </div>

    @if($canAdmin)
        @include('admin.modules.taxes.partials.tax-rate-modal')
        @include('admin.modules.taxes.partials.tax-agency-modal')
    @endif

</div>

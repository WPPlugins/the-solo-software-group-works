<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/accounting-tab-journal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The journal: every entry newest first on the full list stack
    (search, the four filters, infinite scroll), each row opening the
    read-only entry view. With the Unposted pill's unposted=1 the
    interrupted posting rows draw above the table and the table shows
    what their sources have posted; the scope rides every paginated
    request as a hidden filter value, so a later page keeps it.

    Variables from AccountingController::journalData(), beside the
    list stack's: $showUnposted, $unpostedRows, $unpostedHours,
    $canRunWalk, $reportLinks.
--}}

<div class="tssg-ledger tssg-ledger-journal">

    @if($showUnposted)
        @include('admin.modules.ledger.partials.journal-unposted')
    @endif

    @include('admin.partials.report-links')

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown
            name="date_range"
            label="Date"
            :options="$filterOptions['entry_date_range'] ?? []"
            :selected="(string) $result->filters->getValue('entry_date_range', '')"
            placeholder="All Dates" />

        <x-tssg.filter-dropdown
            name="kind"
            label="Type"
            :options="$filterOptions['kind'] ?? []"
            :selected="(string) $result->filters->getValue('kind', '')"
            placeholder="All types" />

        <x-tssg.filter-dropdown
            name="account"
            label="Account"
            :options="$filterOptions['account_id'] ?? []"
            :selected="(string) $result->filters->getValue('account_id', '')"
            placeholder="All Accounts" />

        <x-tssg.filter-dropdown
            name="source"
            label="Source"
            :options="$filterOptions['source_type'] ?? []"
            :selected="(string) $result->filters->getValue('source_type', '')"
            placeholder="All Sources" />

        @if($showUnposted)
            <div class="tssg-filter" hidden>
                <input type="hidden" name="unposted" value="1">
            </div>
        @endif
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-accounting"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="false"
        :extra-query="$extraQuery"
        items-label="entries" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :edit-slug-prefix="$editSlugPrefix"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode" />

</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expenses-tab-bills.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Bills tab (modules/expenses.md 4): every bill by due date on
    the full list stack, the status, vendor and due window filters
    (the job rides the URL from a job's page), the All, Drafts and
    Trash views, and the bulk bar's Pay, which opens the payment modal
    for the selected bills of one vendor (expenses.js). On a phone each
    row is a card of vendor, due date and balance.

    Variables: the list stack's, $rowTemplate, $payButtons and
    $hasRecurring (the Repeat chip shows where the build carries
    repeats, round D).
--}}

<div class="tssg-expenses tssg-expenses-bills">

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown
            name="status"
            label="Status"
            :options="$filterOptions['status'] ?? []"
            :selected="(string) $result->filters->getValue('status', '')"
            placeholder="All statuses" />

        <x-tssg.filter-dropdown
            name="vendor"
            label="Vendor"
            :options="$filterOptions['vendor_id'] ?? []"
            :selected="(string) $result->filters->getValue('vendor_id', '')"
            placeholder="All vendors" />

        <x-tssg.filter-dropdown
            name="due"
            label="Due"
            :options="$filterOptions['due'] ?? []"
            :selected="(string) $result->filters->getValue('due', '')"
            placeholder="Any time" />

        {{-- The repeat chip, only where the build carries repeats (round D). --}}
        @if($hasRecurring ?? false)
            <x-tssg.filter-dropdown
                name="recurring"
                label="Repeat"
                :options="$filterOptions['is_recurring'] ?? []"
                :selected="(string) $result->filters->getValue('is_recurring', '')"
                placeholder="All" />
        @endif

        {{-- The job a job's page links here with (paginated-search.js
             reads .tssg-filter inputs, so a later page keeps it). --}}
        @if($result->filters->has('job_ref'))
            <div class="tssg-filter" hidden>
                <input type="hidden" name="job" value="{{ (int) $result->filters->getValue('job_ref', 0) }}">
            </div>
        @endif
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', [
        'viewMode'     => $viewMode,
        'extraButtons' => $payButtons,
    ])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-expenses-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="$showDrafts"
        :show-trash="$showTrash"
        :extra-query="$extraQuery"
        items-label="bills" />

    <x-tssg.list-display
        :result="$result"
        :model-class="$modelClass"
        :edit-slug-prefix="$editSlugPrefix"
        :columns="$columns"
        :filters-map="$filtersMap"
        :view-mode="$viewMode"
        :row-template="$rowTemplate">

        @include('admin.modules.expenses.partials.expenses-thead', [
            'columns'    => $columns,
            'result'     => $result,
            'primaryKey' => 'vendor',
        ])

        @include('admin.modules.expenses.bill-rows', [
            'items'   => $result->items,
            'columns' => $columns,
        ])

    </x-tssg.list-display>

    @include('admin.modules.expenses.partials.payment-modal')

</div>

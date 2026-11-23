<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expenses-tab-expenses.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Expenses tab (modules/expenses.md 4): every expense newest
    first on the full list stack, the date range, vendor, category,
    paid from and source filters, the All, Drafts and Trash views and
    the module's own rows. On a phone each row is a card of date, name
    and amount (expenses.css).

    Variables: the list stack's, $rowTemplate and $hasRecurring (the
    Repeat chip shows where the build carries repeats, round D).
--}}

<div class="tssg-expenses tssg-expenses-expenses">

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown
            name="date_range"
            label="Date"
            :options="$filterOptions['expense_date_range'] ?? []"
            :selected="(string) $result->filters->getValue('expense_date_range', '')"
            placeholder="All dates" />

        <x-tssg.filter-dropdown
            name="vendor"
            label="Paid to"
            :options="$filterOptions['vendor_id'] ?? []"
            :selected="(string) $result->filters->getValue('vendor_id', '')"
            placeholder="Anyone" />

        <x-tssg.filter-dropdown
            name="category"
            label="Category"
            :options="$filterOptions['category'] ?? []"
            :selected="(string) $result->filters->getValue('category', '')"
            placeholder="All categories" />

        <x-tssg.filter-dropdown
            name="paid_from"
            label="Paid from"
            :options="$filterOptions['paid_from_account_id'] ?? []"
            :selected="(string) $result->filters->getValue('paid_from_account_id', '')"
            placeholder="Any account" />

        <x-tssg.filter-dropdown
            name="paid_by"
            label="Paid by"
            :options="$filterOptions['paid_by'] ?? []"
            :selected="(string) $result->filters->getValue('paid_by', '')"
            placeholder="Anyone" />

        <x-tssg.filter-dropdown
            name="source"
            label="Source"
            :options="$filterOptions['source'] ?? []"
            :selected="(string) $result->filters->getValue('source', '')"
            placeholder="All sources" />

        <x-tssg.filter-dropdown
            name="billing"
            label="Billing"
            :options="$filterOptions['billing'] ?? []"
            :selected="(string) $result->filters->getValue('billing', '')"
            placeholder="Billable or not" />

        {{-- The repeat chip, only where the build carries repeats (round D). --}}
        @if($hasRecurring ?? false)
            <x-tssg.filter-dropdown
                name="recurring"
                label="Repeat"
                :options="$filterOptions['is_recurring'] ?? []"
                :selected="(string) $result->filters->getValue('is_recurring', '')"
                placeholder="All" />
        @endif
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', ['viewMode' => $viewMode])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-expenses-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="$showDrafts"
        :show-trash="$showTrash"
        :extra-query="$extraQuery"
        items-label="expenses" />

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
            'primaryKey' => 'paid_to',
        ])

        @include('admin.modules.expenses.expense-rows', [
            'items'   => $result->items,
            'columns' => $columns,
        ])

    </x-tssg.list-display>

</div>

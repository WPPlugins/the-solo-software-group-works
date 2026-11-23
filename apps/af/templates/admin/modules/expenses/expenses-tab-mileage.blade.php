<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expenses-tab-mileage.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Mileage tab (modules/expenses.md 4): the totals strip (miles
    and amount this year and this month), every trip newest first on
    the full list stack, the year and driver filters, the All and
    Trash views. On a phone each row is a card of date, purpose and
    amount, with the strip pinned.

    Variables: the list stack's, $rowTemplate, $mileageStats and
    $reportLinks.
--}}

<div class="tssg-expenses tssg-expenses-mileage">

    <div class="tssg-expenses-strip">
        <x-tssg.stat-strip :stats="$mileageStats" />
    </div>

    @include('admin.partials.report-links')

    <div class="tssg-search-container">
        <x-tssg.paginated-search
            :currentSearch="$result->filters->getValue('search', '')"
            :placeholder="$searchPlaceholder" />
    </div>

    <x-tssg.filter-panel>
        <x-tssg.filter-dropdown
            name="year"
            label="Year"
            :options="$filterOptions['year'] ?? []"
            :selected="(string) $result->filters->getValue('year', '')"
            placeholder="All years" />

        <x-tssg.filter-dropdown
            name="driver"
            label="Driver"
            :options="$filterOptions['driver_user_id'] ?? []"
            :selected="(string) $result->filters->getValue('driver_user_id', '')"
            placeholder="Anyone" />

        <x-tssg.filter-dropdown
            name="billing"
            label="Billing"
            :options="$filterOptions['billing'] ?? []"
            :selected="(string) $result->filters->getValue('billing', '')"
            placeholder="Billable or not" />

        @if($result->filters->has('job_ref'))
            <div class="tssg-filter" hidden>
                <input type="hidden" name="job" value="{{ (int) $result->filters->getValue('job_ref', 0) }}">
            </div>
        @endif
    </x-tssg.filter-panel>

    <hr class="wp-header-end">

    @include('admin.partials.bulk-actions-bar', ['viewMode' => $viewMode])

    <x-tssg.meta-row
        :result="$result"
        page-slug="tssg-expenses-list"
        :view-mode="$viewMode"
        :view-counts="$viewCounts"
        :show-drafts="false"
        :show-trash="$showTrash"
        :extra-query="$extraQuery"
        items-label="trips" />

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
            'primaryKey' => 'purpose',
        ])

        @include('admin.modules.expenses.trip-rows', [
            'items'   => $result->items,
            'columns' => $columns,
        ])

    </x-tssg.list-display>

</div>

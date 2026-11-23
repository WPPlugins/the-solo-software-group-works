<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/taxes-tab-sales-tax.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Sales tax tab (modules/taxes.md 4): the strip (Due now, This
    period so far, Not assigned), the Not assigned panel while any tax
    has no agency, the search box the list stack's script reads (an
    agency or a confirmation number), the state, agency and year
    filters and the list stack over TaxPeriod with the module's own
    rows. The state opens
    on To do, which is the filter left alone. The bulk bar carries one
    button, Mark filed, for selected periods with nothing due
    (taxes.js). Two empty states come before any of it, each while no
    agency exists: tax switched off in Settings > Billing, and tax on
    with nothing set up, where a Works Admin gets Set up sales tax.
    Once an agency exists the periods show whatever the switch says,
    since what was collected is still owed. Every figure column shows at desktop widths;
    on a phone each row is a card of agency, period, due and net due
    (taxes.css).

    The Billing tab is the CRM's, and the Settings page draws the
    active app's tabs alone (core APPS.md, Settings), so a plain link
    from this Books page would open Settings on Books' own tabs. The
    tax-off state links the tab through core's switch instead
    ($billingUrl, AppSwitch::settingsTabUrl()), which makes the CRM
    the active app on the way, for a Works Admin who may enter it;
    anyone else reads the tab named in words.

    A rate dated back to the Books start brings every period since,
    most of them with nothing due, each reading overdue. Once there
    are several, and nothing waits to be assigned into them, a line
    above the list offers them as one step ($nothingDue, the bulk
    bar's own action).

    Variables: the list stack's, $taxEnabled, $billingUrl, $isSetUp, $chartReady,
    $stats, $unassigned, $looseTax, $nothingDue, $canFile, $canAdmin,
    $fileButtons, $today, $setupPercent, $setupName, $cadences
--}}

<div class="tssg-taxes tssg-taxes-sales">

    @if(!$taxEnabled && !$isSetUp)
        <div class="section tssg-taxes-empty">
            @if($billingUrl !== '')
                <p class="tssg-sidebar-empty-state">Sales tax is off. Turn it on in <a class="tssg-link" href="{!! esc_url($billingUrl) !!}">Settings &gt; Billing</a>.</p>
                <p class="field-hint">Billing is one of the CRM's settings tabs. The link switches to the CRM and opens it.</p>
            @else
                <p class="tssg-sidebar-empty-state">Sales tax is off. Turn it on in Settings &gt; Billing.</p>
                <p class="field-hint">Billing is one of the CRM's settings tabs: a Works Admin switches to the CRM, then opens Settings.</p>
            @endif
        </div>
    @elseif(!$isSetUp)
        <div class="section tssg-taxes-empty">
            <p class="tssg-sidebar-empty-state">No sales tax set up yet.</p>
            @if($looseTax !== '')
                <p class="field-hint tssg-taxes-loose">Your invoices have charged {{ $looseTax }} of sales tax that no agency holds yet. Setting up gives it one.</p>
            @endif
            @if(!$chartReady)
                <p class="field-hint">Finish Books setup first: sales tax posts to accounts on your chart.</p>
            @elseif($canAdmin)
                <p class="field-hint">Name the agency you file with and the rate you charge. Books then tracks what you collect for it, period by period.</p>
                <button type="button" class="tssg-btn tssg-btn-primary" id="tssg-tax-setup-open">Set up sales tax</button>
                @include('admin.modules.taxes.partials.tax-setup-modal')
            @else
                <p class="field-hint">A Works Admin sets it up here.</p>
            @endif
        </div>
    @else

        <div class="tssg-taxes-strip">
            <x-tssg.stat-strip :stats="$stats" />
        </div>

        @include('admin.partials.report-links')

        @if($unassigned)
            @include('admin.modules.taxes.partials.tax-unassigned-panel')
        @endif

        @if($canFile && $nothingDue !== [])
            <div class="tssg-notice tssg-notice-info tssg-taxes-nothing-due" id="tssg-tax-nothing-due" data-ids="{{ implode(',', $nothingDue) }}">
                <p>
                    {{ count($nothingDue) }} periods ended with nothing due. If no return was owed for them, or you filed them elsewhere, mark them filed in one step.
                </p>
                <button type="button" class="tssg-btn tssg-btn-secondary" id="tssg-tax-nothing-due-btn">Mark {{ count($nothingDue) }} filed</button>
            </div>
        @endif

        <div class="tssg-search-container">
            <x-tssg.paginated-search
                :currentSearch="$result->filters->getValue('search', '')"
                :placeholder="$searchPlaceholder" />
        </div>

        <x-tssg.filter-panel>
            <x-tssg.filter-dropdown
                name="state"
                label="State"
                :options="$filterOptions['state'] ?? []"
                :selected="(string) $result->filters->getValue('state', '')"
                placeholder="To do" />

            <x-tssg.filter-dropdown
                name="agency"
                label="Agency"
                :options="$filterOptions['agency_id'] ?? []"
                :selected="(string) $result->filters->getValue('agency_id', '')"
                placeholder="All agencies" />

            <x-tssg.filter-dropdown
                name="year"
                label="Year"
                :options="$filterOptions['year'] ?? []"
                :selected="(string) $result->filters->getValue('year', '')"
                placeholder="Every year" />

            {{-- The panel's view every paged request carries back
                 (paginated-search.js reads .tssg-filter inputs). --}}
            @if((string) $result->filters->getValue('unassigned', '') === '1')
                <div class="tssg-filter" hidden>
                    <input type="hidden" name="unassigned" value="1">
                </div>
            @endif
        </x-tssg.filter-panel>

        <hr class="wp-header-end">

        @if($canFile)
            @include('admin.partials.bulk-actions-bar', [
                'viewMode'     => $viewMode,
                'hideDefault'  => true,
                'extraButtons' => $fileButtons,
            ])
        @endif

        <x-tssg.meta-row
            :result="$result"
            page-slug="tssg-taxes"
            :view-mode="$viewMode"
            :view-counts="$viewCounts"
            :show-drafts="false"
            :show-trash="false"
            :extra-query="$extraQuery"
            items-label="periods" />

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
                'primaryKey' => 'agency',
            ])

            @include('admin.modules.taxes.tax-period-rows', [
                'items'   => $result->items,
                'columns' => $columns,
                'today'   => $today,
            ])

        </x-tssg.list-display>

        @if($canFile)
            @include('admin.modules.taxes.partials.tax-filing-modal')
        @endif

    @endif

</div>

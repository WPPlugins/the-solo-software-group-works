<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/tax-period-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Sales tax tab's rows for the list framework, each drawn by
    x-tssg.tax-period-row. Rendered on load by the page and by
    ListHandler on paging and filters, so it stays listed in
    AfApp::rowTemplates(). The empty sentence is the filter's: the tab
    opens on To do, so an empty list most often means nothing is owed.

    Variables: $items TaxPeriod[], $columns, $today
--}}

<tbody id="the-list">
    @forelse($items as $period)
        <x-tssg.tax-period-row :period="$period" :columns="$columns ?? []" :today="$today ?? ''" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) + 2 }}">
                Nothing to file or pay. Choose All under State to see every period.
            </td>
        </tr>
    @endforelse
</tbody>

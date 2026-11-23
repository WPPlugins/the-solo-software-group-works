<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/bill-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Bills tab's rows for the list framework, each drawn by
    x-tssg.bill-row. Rendered on load by the tab and by ListHandler on
    paging and search, so it stays listed in AfApp::rowTemplates().

    Variables: $items Bill[], $columns
--}}

<tbody id="the-list">
    @forelse($items as $bill)
        <x-tssg.bill-row :bill="$bill" :columns="$columns ?? []" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) + 2 }}">
                No bills yet. Add one from Add New.
            </td>
        </tr>
    @endforelse
</tbody>

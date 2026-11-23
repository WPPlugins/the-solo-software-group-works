<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/expense-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Expenses tab's rows for the list framework, each drawn by
    x-tssg.expense-row. Rendered on load by the tab and by ListHandler
    on paging and search, so it stays listed in AfApp::rowTemplates().

    Variables: $items Expense[], $columns
--}}

<tbody id="the-list">
    @forelse($items as $expense)
        <x-tssg.expense-row :expense="$expense" :columns="$columns ?? []" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) + 2 }}">
                No expenses yet. Add one from Add New.
            </td>
        </tr>
    @endforelse
</tbody>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/accounting-account-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The chart's rows for the list framework (the type's own page and
    the search list), each drawn by x-tssg.account-row. Rendered on
    load by the Chart tab, by ListHandler on paging and search, and by
    AccountHandler::create() for the row the quick-add modal places,
    so it stays listed in AfApp::rowTemplates().

    Variables: $items Account[], $columns, $isNew (the quick add's row)
--}}

<tbody id="the-list">
    @forelse($items as $account)
        <x-tssg.account-row :account="$account" :columns="$columns ?? []" :is-new="$isNew ?? false" :flat="true" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ max(1, count($columns ?? [])) }}">
                No accounts match.
            </td>
        </tr>
    @endforelse
</tbody>

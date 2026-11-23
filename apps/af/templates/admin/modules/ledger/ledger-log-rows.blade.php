<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/ledger-log-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Logs hub's Ledger tab rows (AfApp::logTabs()), each drawn by
    x-tssg.ledger-log-row on the shape of core's activity-log-rows.
    Rendered by the hub on load and by ListHandler on paging and
    filtering, so it stays listed in AfApp::rowTemplates().

    Variables: $items ActivityLog[], $columns, $backSlug
--}}

<tbody id="the-list">
    @forelse($items as $entry)
        <x-tssg.ledger-log-row :entry="$entry" :back-slug="$backSlug ?? 'tssg-logs'" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) }}">
                Nothing has posted yet.
            </td>
        </tr>
    @endforelse
</tbody>

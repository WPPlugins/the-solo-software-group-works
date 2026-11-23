<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/vendor-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Vendors list's rows for the list framework, each drawn by
    x-tssg.vendor-row. Rendered on load by the list and by ListHandler
    on paging and search, so it stays listed in AfApp::rowTemplates().
    The empty sentence names the two ways in (modules/vendors.md 4);
    on the Archived view it says there is nothing archived.

    Variables: $items Vendor[], $columns, $showArchived
--}}

<tbody id="the-list">
    @forelse($items as $vendor)
        <x-tssg.vendor-row :vendor="$vendor" :columns="$columns ?? []" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) + 2 }}">
                @if($showArchived ?? false)
                    No archived vendors.
                @else
                    No vendors yet. Add one from Add New, or pick New vendor on an expense.
                @endif
            </td>
        </tr>
    @endforelse
</tbody>

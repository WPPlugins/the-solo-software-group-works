<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/trip-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Mileage tab's rows for the list framework, each drawn by
    x-tssg.trip-row. Rendered on load by the tab and by ListHandler on
    paging and search, so it stays listed in AfApp::rowTemplates().

    Variables: $items MileageTrip[], $columns
--}}

<tbody id="the-list">
    @forelse($items as $trip)
        <x-tssg.trip-row :trip="$trip" :columns="$columns ?? []" />
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns ?? []) + 2 }}">
                No trips yet. Log one from Add New.
            </td>
        </tr>
    @endforelse
</tbody>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/vendor-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Vendors list (VendorRow): the cells follow the
     table's column keys, and a cell's data-label is what the phone's
     card shows before the value. --}}

<tr class="iedit level-0 clickable-row {{ $vendor->isArchived() ? 'is-archived' : '' }}"
    data-id="{{ $vendor->id }}"
    data-edit-url="{!! esc_url($url) !!}">

    <th scope="row" class="check-column">
        <input type="checkbox" name="vendor_ids[]" value="{{ $vendor->id }}" autocomplete="off">
    </th>

    @foreach($keys as $key)
        @if($key === 'name')
            <td class="column-name column-primary" data-label="Name">
                <span class="tssg-vendor-name">{{ $vendor->displayTitle() }}</span>
                @if($vendor->isStaff())
                    <span class="tssg-badge tssg-badge-staff">Staff</span>
                @endif
                @if($vendor->is1099())
                    <span class="tssg-badge tssg-badge-1099">1099</span>
                @endif
                @if($vendor->isArchived())
                    <span class="tssg-badge tssg-badge-archived">Archived</span>
                @endif
            </td>
        @elseif($key === 'balance')
            <td class="column-balance tssg-card-aside text-right is-{{ $balanceTone }}" data-label="Balance" title="{{ $balanceTitle }}">{{ $balance }}</td>
        @elseif($key === 'last_bill')
            <td class="column-last_bill tssg-card-start" data-label="Last bill">{{ $lastBill }}</td>
        @elseif($key === 'terms_days')
            <td class="column-terms_days tssg-card-end" data-label="Terms">{{ $terms }}</td>
        @endif
    @endforeach

    <td class="column-delete">
        @if($canDelete)
            <button type="button" class="row-delete-btn" data-id="{{ $vendor->id }}" title="Trash" aria-label="Trash">
                ×
            </button>
        @endif
    </td>
</tr>

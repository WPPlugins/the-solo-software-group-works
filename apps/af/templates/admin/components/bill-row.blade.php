<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/bill-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Bills tab (BillRow): the cells follow the tab's
     column keys; the row's vendor, status and balance ride as data
     attributes for the bulk bar's Pay. --}}

<tr class="iedit level-0 clickable-row {{ $bill->isDraft() ? 'is-draft' : '' }} {{ $overdue ? 'is-overdue' : '' }}"
    data-id="{{ $bill->id }}"
    data-vendor-id="{{ (int) $bill->vendor_id }}"
    data-status="{{ $status }}"
    data-balance="{{ $balanceRaw }}"
    data-edit-url="{!! esc_url($url) !!}">

    <th scope="row" class="check-column">
        <input type="checkbox" name="bill_ids[]" value="{{ $bill->id }}" autocomplete="off">
    </th>

    @foreach($keys as $key)
        @if($key === 'vendor')
            <td class="column-vendor column-primary" data-label="Vendor">
                <span class="tssg-expense-name">{{ $vendor !== '' ? $vendor : $bill->displayTitle() }}</span>
                @if($bill->isDraft())
                    <span class="tssg-badge tssg-badge-draft">Draft</span>
                @endif
                @if($fromBefore)
                    <span class="tssg-badge tssg-badge-inactive">From before Books started</span>
                @endif
            </td>
        @elseif($key === 'reference')
            <td class="column-reference tssg-card-hide" data-label="Reference">{{ $reference }}</td>
        @elseif($key === 'bill_date')
            <td class="column-bill_date tssg-card-hide" data-label="Bill date">{{ $billDate }}</td>
        @elseif($key === 'due_date')
            <td class="column-due_date tssg-card-start {{ $overdue ? 'is-overdue' : '' }}" data-label="Due">{{ $dueDate }}</td>
        @elseif($key === 'status')
            <td class="column-status tssg-card-aside" data-label="Status">
                @if($statusLabel !== '')
                    <span class="tssg-badge tssg-badge-bill-{{ $status }}">{{ $statusLabel }}</span>
                @endif
            </td>
        @elseif($key === 'total')
            <td class="column-total tssg-card-hide text-right" data-label="Total">{{ $total }}</td>
        @elseif($key === 'balance_due')
            <td class="column-balance_due tssg-card-end text-right" data-label="Balance">{{ $balance }}</td>
        @endif
    @endforeach

    <td class="column-delete">
        @if($canDelete)
            <button type="button" class="row-delete-btn" data-id="{{ $bill->id }}" title="Trash" aria-label="Trash">
                ×
            </button>
        @endif
    </td>
</tr>

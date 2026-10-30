<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/invoice-receipt-list-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Receipt list rows. Display strings come from Receipt
    model formatters so the partial renders identically on
    initial load and ListHandler AJAX re-renders.
--}}

<tbody id="the-list">
    @forelse($items as $receipt)
        <tr class="iedit level-0 clickable-row" data-id="{{ $receipt->id }}">

            <th scope="row" class="check-column">
                <input type="checkbox" name="receipt_ids[]" value="{{ $receipt->id }}">
            </th>

            <td class="column-reference_number column-primary" data-label="Receipt">
                <a href="{!! esc_url($receipt->publicUrl()) !!}"
                   target="_blank"
                   class="tssg-link tssg-receipt-row-link">
                    {{ $receipt->reference_number }}
                </a>
            </td>

            <td class="column-invoice_id" data-label="Invoice">
                <a href="{!! esc_url(admin_url('admin.php?page=tssg-invoice-edit&id=' . $receipt->invoice_id)) !!}"
                   class="tssg-link">
                    {{ $receipt->invoiceRef() }}
                </a>
            </td>

            <td class="column-amount text-right" data-label="Amount">
                {{ $receipt->formattedAmount() }}
            </td>

            <td class="column-method" data-label="Method">
                <span class="tssg-badge tssg-badge-method-{{ $receipt->method }}">
                    {{ $receipt->methodLabel() }}
                </span>
            </td>

            <td class="column-created_at" data-label="Date">
                {{ $receipt->formattedCreatedAt() }}
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns) + 1 }}">
                No receipts generated yet.
            </td>
        </tr>
    @endforelse
</tbody>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/expense-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Expenses tab (ExpenseRow): the cells follow the
     tab's column keys. On a phone the row is core's card (list.css,
     Cards on a phone): who was paid with the amount beside it, then
     the date and the category, each after its data-label. --}}

<tr class="iedit level-0 clickable-row {{ $expense->isDraft() ? 'is-draft' : '' }}"
    data-id="{{ $expense->id }}"
    data-edit-url="{!! esc_url($url) !!}">

    <th scope="row" class="check-column">
        <input type="checkbox" name="expense_ids[]" value="{{ $expense->id }}" autocomplete="off">
    </th>

    @foreach($keys as $key)
        @if($key === 'expense_date')
            <td class="column-expense_date tssg-card-start" data-label="Date">{{ $date }}</td>
        @elseif($key === 'paid_to')
            <td class="column-paid_to column-primary" data-label="Paid to">
                <span class="tssg-expense-name">{{ $paidTo !== '' ? $paidTo : $expense->displayTitle() }}</span>
                @if($receipts > 0)
                    <span class="tssg-expense-receipt" title="{{ $receipts === 1 ? 'A receipt is on file' : $receipts . ' receipts are on file' }}" aria-label="Receipt on file"></span>
                @endif
                @if($expense->isDraft())
                    <span class="tssg-badge tssg-badge-draft">Draft</span>
                @endif
            </td>
        @elseif($key === 'category')
            <td class="column-category tssg-card-end" data-label="Category">{{ $category }}</td>
        @elseif($key === 'job')
            <td class="column-job tssg-card-hide" data-label="Job">{{ $job }}</td>
        @elseif($key === 'paid_from')
            <td class="column-paid_from tssg-card-hide" data-label="Paid from">{{ $paidFrom }}</td>
        @elseif($key === 'total')
            <td class="column-total tssg-card-aside text-right" data-label="Amount">{{ $total }}</td>
        @endif
    @endforeach

    <td class="column-delete">
        @if($canDelete)
            <button type="button" class="row-delete-btn" data-id="{{ $expense->id }}" title="Trash" aria-label="Trash">
                ×
            </button>
        @endif
    </td>
</tr>

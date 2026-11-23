<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/expenses-thead.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The head of each tab's table: the select-all box, the tab's
    columns with their sort state (a column marked sortable false, a
    figure read per row, never sorts) and the trash column.

    Variables: $columns, $result, $primaryKey
--}}

<thead>
    <tr>
        <th class="check-column">
            <label class="tssg-select-all">
                <input type="checkbox" id="select-all" autocomplete="off">
                <span class="tssg-select-all__label">Select all</span>
            </label>
        </th>
        @foreach($columns as $col)
            <th class="manage-column {{ $col['key'] === ($primaryKey ?? '') ? 'column-primary' : '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}{{ ($col['sortable'] ?? true) ? ' sortable' : '' }}"
                @if($col['sortable'] ?? true) data-sort-key="{{ $col['key'] }}" @endif>
                {{ $col['label'] }}
                @if(($col['sortable'] ?? true) && $result->sortField === $col['key'])
                    <span class="sort-arrow dashicons dashicons-arrow-{{ $result->sortDir === 'ASC' ? 'up' : 'down' }}-alt"></span>
                @endif
            </th>
        @endforeach
        <th class="column-delete"></th>
    </tr>
</thead>

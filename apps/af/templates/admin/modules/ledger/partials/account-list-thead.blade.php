<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/account-list-thead.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The chart's table head, for a group's table and the list stack
    alike: the Code column only once any account has one, the sort
    links only where the list framework sorts (a computed column and
    a group's table carry none).

    Variables: $columns, $showCode, $sortable (bool), $result (with $sortable)
--}}

<thead>
    <tr>
        @foreach($columns as $col)
            @if($col['key'] !== 'code' || $showCode)
                <th class="manage-column {{ $col['key'] === 'name' ? 'column-primary' : '' }} {{ !empty($col['align']) ? 'text-' . $col['align'] : '' }} {{ ($sortable ?? false) && ($col['sortable'] ?? true) ? 'sortable' : '' }}"
                    @if(($sortable ?? false) && ($col['sortable'] ?? true)) data-sort-key="{{ $col['key'] }}" @endif>
                    {{ $col['label'] }}
                    @if(($sortable ?? false) && isset($result) && $result->sortField === $col['key'])
                        <span class="sort-arrow">
                            <span class="dashicons dashicons-arrow-{{ $result->sortDir === 'ASC' ? 'up' : 'down' }}-alt"></span>
                        </span>
                    @endif
                </th>
            @endif
        @endforeach
    </tr>
</thead>

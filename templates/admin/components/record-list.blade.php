<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/record-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Standard list table head + body. Columns with
    'sortable' => false in their config render as plain
    headers (no sort arrow, no data-sort-key, no sortable
    class) so they don't trigger a broken ORDER BY on
    computed/joined/callback-only columns.
--}}

<thead>
    <tr>
        {{-- Select-all --}}
        <th class="check-column">
            <input type="checkbox" id="select-all">
        </th>

        @foreach($columns as $col)
            <th class="manage-column{{ (($col['sortable'] ?? true) !== false) ? ' sortable' : '' }} {{ $col['key'] === 'title' ? 'column-primary' : '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}"
                @if(($col['sortable'] ?? true) !== false) data-sort-key="{{ $col['key'] }}" @endif>
                {{ $col['label'] ?? ucfirst($col['key']) }}
                @if(($col['sortable'] ?? true) !== false && isset($result) && $result->sortField === $col['key'])
                    <span class="sort-arrow dashicons dashicons-arrow-{{ $result->sortDir === 'ASC' ? 'up' : 'down' }}-alt"></span>
                @endif
            </th>
        @endforeach

        {{-- Delete column --}}
        <th class="column-delete"></th>
    </tr>
</thead>

@include('admin.partials.list-rows')

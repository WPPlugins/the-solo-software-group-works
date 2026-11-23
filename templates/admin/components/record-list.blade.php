<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/record-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Standard list table head + body. Columns with
    'sortable' => false in their config render as plain
    headers (no sort arrow, no data-sort-key, no sortable
    class) so they don't trigger a broken ORDER BY on
    computed/joined/callback-only columns. The name's header
    carries column-primary as its cells do (RecordList::cardClasses()),
    so the two line up at the left.
--}}

<thead>
    <tr>
        {{-- Select all, for the bulk bar. Its words are read out at
             every width and shown on a phone, where the head is one
             strip and the box alone read as part of Sort (list.css). --}}
        <th class="check-column">
            <label class="tssg-select-all">
                <input type="checkbox" id="select-all">
                <span class="tssg-select-all__label">Select all</span>
            </label>
        </th>

        @foreach($columns as $col)
            <th class="manage-column{{ (($col['sortable'] ?? true) !== false) ? ' sortable' : '' }} {{ ($cardClasses[$col['key']] ?? '') === 'column-primary' ? 'column-primary' : '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}"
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

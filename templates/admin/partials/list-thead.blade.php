<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/list-thead.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Shared thead for custom-row list pages.

    Renders column headers with sort indicators, optionally
    preceded by a select-all checkbox column. Standard lists
    use record-list which has its own thead; this partial
    covers sent-log, receipt-list, activity-log, and
    service-log.

    Variables:
      $columns    array   column definitions from controller
      $result     PaginatedResult  for sort state
      $selectable bool    show checkbox column (default false)
      $primaryKey string  column key to mark as column-primary
--}}

<thead>
    <tr>
        @if($selectable ?? false)
            <th class="check-column">
                <label class="tssg-select-all">
                    <input type="checkbox" id="select-all" autocomplete="off">
                    <span class="tssg-select-all__label">Select all</span>
                </label>
            </th>
        @endif

        @foreach($columns as $col)
            <th class="manage-column sortable
                {{ $col['key'] === ($primaryKey ?? '') ? 'column-primary' : '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}"
                data-sort-key="{{ $col['key'] }}">
                {{ $col['label'] }}
                @if($result->sortField === $col['key'])
                    <span class="sort-arrow">
                        <span class="dashicons dashicons-arrow-{{ $result->sortDir === 'ASC' ? 'up' : 'down' }}-alt"></span>
                    </span>
                @endif
            </th>
        @endforeach
    </tr>
</thead>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/list-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Only the rows: ListHandler renders this partial alone for an
     AJAX page or a replaced list. $canDelete gates the row trash
     control (Access delete tier, and the grant of the app the
     records belong to). Each cell carries its place on the
     phone's card ($cardClasses, RecordList::cardClasses()) and its
     column's label, which the card prints before a key value. --}}

<tbody id="the-list">
    @forelse($items as $model)
        {{-- A row opens the record's edit page, for a person who may
             open it (RecordList::opens()); for anyone else it is a
             row to read. --}}
        <tr id="{{ strtolower($modelType) }}-{{ $model->id }}"
            class="iedit level-0 type-{{ $modelType }} status-{{ $model->status ?? 'active' }}{{ $opens($model) ? ' clickable-row' : '' }}"
            data-id="{{ $model->id }}"
            @if($opens($model)) data-edit-url="{!! esc_url($getEditUrl($model)) !!}" @endif
            @if($model->client_id ?? null) data-client-id="{{ $model->client_id }}" @endif
            @if($model->status ?? null) data-status="{{ $model->status }}" @endif>

            <th scope="row" class="check-column">
                <input type="checkbox" name="{{ strtolower($modelType) }}_ids[]" value="{{ $model->id }}" autocomplete="off">
            </th>

            @foreach($columns as $col)
                <td class="column-{{ $col['key'] }} {{ $cardClasses[$col['key']] ?? '' }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}"
                    data-label="{{ $col['label'] ?? ucfirst($col['key']) }}">
                    {{ $getColumnValue($model, $col) }}
                </td>
            @endforeach

            <td class="column-delete">
                @if($canDelete ?? false)
                    <button type="button" class="row-delete-btn" data-id="{{ $model->id }}" title="Delete" aria-label="Delete">
                        ×
                    </button>
                @endif
            </td>
        </tr>
    @empty
        {{-- The button stays hidden until paginated-search.js finds
             nothing narrowing the list and an Add New in the header,
             which it then opens (LISTS.md, Empty list). --}}
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns) + 2 }}">
                <span class="tssg-no-results-text">No results found.</span>
                <button type="button" class="tssg-btn tssg-btn-secondary tssg-empty-add" hidden>Add New</button>
            </td>
        </tr>
    @endforelse
</tbody>

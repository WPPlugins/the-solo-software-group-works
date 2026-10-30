<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/list-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Only the rows — used for AJAX append/load-more --}}
{{-- $canDelete gates the row trash control (Access delete tier). --}}

<tbody id="the-list">
    @forelse($items as $model)
    
        <!-- Each row sends to model's edit url -->
        <tr id="{{ strtolower($modelType) }}-{{ $model->id }}"
            class="iedit level-0 type-{{ $modelType }} status-{{ $model->status ?? 'active' }} clickable-row"
            data-id="{{ $model->id }}"
            data-edit-url="{!! esc_url($getEditUrl($model)) !!}"
            @if($model->client_id ?? null) data-client-id="{{ $model->client_id }}" @endif
            @if($model->status ?? null) data-status="{{ $model->status }}" @endif>

            <!-- Checkbox -->
            <th scope="row" class="check-column">
                <input type="checkbox" name="{{ strtolower($modelType) }}_ids[]" value="{{ $model->id }}" autocomplete="off">
            </th>

            <!-- Columns -->
            @foreach($columns as $col)
                <td class="column-{{ $col['key'] }}{{ !empty($col['align']) ? ' text-' . $col['align'] : '' }}"
                    data-label="{{ $col['label'] ?? ucfirst($col['key']) }}">
                    {{ $getColumnValue($model, $col) }}
                </td>
            @endforeach
            
            <!-- Delete column -->
            <td class="column-delete">
                @if($canDelete ?? false)
                    <button type="button" class="row-delete-btn" data-id="{{ $model->id }}" title="Delete">
                        ×
                    </button>
                @endif
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results" colspan="{{ count($columns) + 2 }}">
                No results found.
            </td>
        </tr>
    @endforelse
</tbody>

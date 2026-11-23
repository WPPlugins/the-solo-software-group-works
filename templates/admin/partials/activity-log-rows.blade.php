<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/activity-log-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tbody id="the-list">
    @forelse($items as $entry)
        <tr class="iedit level-0
            clickable-row
            tssg-activity-row-{{ $entry->action }}"
            data-id="{{ $entry->id }}"
            data-edit-url="{!! esc_url(admin_url('admin.php?page=tssg-activity-log-view' . '&id=' . $entry->id . '&back=' . ($backSlug ?? 'tssg-logs'))) !!}">

            <td class="column-description column-primary"
                data-label="Event">
                {{ $entry->linkedDescription() }}
            </td>

            <td class="column-action tssg-card-aside"
                data-label="Action">
                <span class="tssg-badge tssg-badge-action-{{ $entry->action }}">
                    {{ $entry->actionLabel() }}
                </span>
            </td>

            <td class="column-actor_type tssg-card-start"
                data-label="Actor">
                {{ $entry->linkedActorName() }}
            </td>

            <td class="column-created_at tssg-card-end"
                data-label="Date">
                {{ $entry->formattedCreatedAt() }}
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results"
                colspan="{{ count($columns ?? []) }}">
                No activity recorded yet.
            </td>
        </tr>
    @endforelse
</tbody>

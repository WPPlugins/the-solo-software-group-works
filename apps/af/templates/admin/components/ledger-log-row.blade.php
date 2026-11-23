<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/ledger-log-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Logs hub's Ledger tab (LedgerLogRow). --}}

<tr class="iedit level-0 clickable-row tssg-activity-row-{{ $entry->action }}"
    data-id="{{ $entry->id }}"
    data-edit-url="{!! esc_url($editUrl) !!}">

    <td class="column-description column-primary" data-label="Event" @if($revision !== '') title="Version {{ $revision }}" @endif>
        <span class="tssg-badge {{ $actionClass }}">{{ $actionLabel }}</span>
        {{ $description }}
    </td>

    <td class="column-source tssg-card-start" data-label="Source">
        @if($sourceUrl !== '')
            <a href="{!! esc_url($sourceUrl) !!}" class="tssg-activity-link">{{ $source }}</a>
        @else
            {{ $source }}
        @endif
    </td>

    <td class="column-entry tssg-card-end" data-label="Entry">
        @if($entryUrl !== '')
            <a href="{!! esc_url($entryUrl) !!}" class="tssg-activity-link">{{ $entryReference }}</a>
        @endif
    </td>

    <td class="column-actor_type tssg-card-start" data-label="Actor">{{ $actor }}</td>

    <td class="column-created_at tssg-card-end" data-label="Date">{{ $date }}</td>
</tr>

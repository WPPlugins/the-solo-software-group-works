<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/consent-log-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Read-only rows for the Logs hub Consent tab. Labels and the
     event badge class come off the model so this stays layout. --}}

<tbody id="the-list">
    @forelse($items as $entry)
        <tr class="iedit level-0 clickable-row"
            data-id="{{ $entry->id }}"
            data-edit-url="{!! esc_url(admin_url('admin.php?page=tssg-consent-log-view' . '&id=' . $entry->id)) !!}">

            <td class="column-occurred_at column-primary"
                data-label="When">
                {{ $entry->formattedOccurredAt() }}
            </td>

            <td class="column-subject_name tssg-card-wide"
                data-label="Subject">
                {{ $entry->subjectDisplay() }}
                @if($entry->contactPoint() !== '')
                    <span class="tssg-muted">{{ $entry->contactPoint() }}</span>
                @endif
            </td>

            <td class="column-consent_type tssg-card-start"
                data-label="Consent">
                {{ $entry->typeLabel() }}
            </td>

            <td class="column-event tssg-card-aside"
                data-label="Event">
                <span class="tssg-badge {{ $entry->eventBadgeClass() }}">
                    {{ $entry->eventLabel() }}
                </span>
            </td>

            <td class="column-method tssg-card-end"
                data-label="How">
                {{ $entry->methodLabel() }}
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results"
                colspan="{{ count($columns) }}">
                No consent events recorded yet.
            </td>
        </tr>
    @endforelse
</tbody>

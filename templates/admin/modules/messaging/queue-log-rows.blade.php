<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/queue-log-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tbody id="the-list">
    @forelse($items as $row)
        <tr class="iedit level-0
            clickable-row
            tssg-queue-row
            tssg-queue-row-{{ $row->status }}
            {{ $row->isAutomated() ? 'is-automated' : '' }}"
            data-id="{{ $row->id }}"
            data-edit-url="{!! esc_url(admin_url('admin.php?page=tssg-message-queue-view' . '&id=' . $row->id)) !!}">

            @if($selectable ?? true)
                <th scope="row"
                    class="check-column">
                    <input type="checkbox"
                           name="queue_ids[]"
                           value="{{ $row->id }}">
                </th>
            @endif

            <td class="column-scheduled_for column-primary"
                data-label="Scheduled">
                {{ $row->formattedScheduledFor() }}
            </td>

            <td class="column-send_rule tssg-card-wide"
                data-label="Send Rule">
                @if($row->isAutomated())
                    <span class="tssg-queue-auto-badge">Automated</span>
                    @if($row->conditionLabel() !== '')
                        <span class="tssg-queue-auto-cond">{{ $row->conditionLabel() }}</span>
                    @endif
                @endif
            </td>

            <td class="column-recipient_id tssg-card-start{{ $row->recipientType() ? ' tssg-recipient-' . $row->recipientType() : '' }}"
                data-label="Recipient">
                {{ $row->recipientLabel() }}
            </td>

            <td class="column-subject_model tssg-card-end"
                data-label="Source">
                {{ $row->moduleLabel() }}
            </td>

            <td class="column-channel tssg-card-aside"
                data-label="Channel">
                {{ $row->channelLabel() }}
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results"
                colspan="{{ count($columns) + (($selectable ?? true) ? 1 : 0) }}">
                No messages in the queue.
            </td>
        </tr>
    @endforelse
</tbody>

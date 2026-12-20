<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/sent-log-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A row that is part of a conversation opens it on the Mail page,
     where the person may open that conversation (MAIL.md, Part 16):
     the email's words are kept once, there, and the log's view of a
     composed email holds none of them. Every other row opens the
     log's own view. --}}

<tbody id="the-list">
    @forelse($items as $log)
        <tr class="iedit level-0
            clickable-row
            tssg-log-row-{{ $log->status }}"
            data-id="{{ $log->id }}"
            data-edit-url="{!! esc_url(\TSSG\Works\Mail\Correspondence::conversationOf($log, get_current_user_id()) ?: admin_url('admin.php?page=tssg-sent-log-view' . '&id=' . $log->id)) !!}">

            @if($selectable ?? true)
                <th scope="row"
                    class="check-column">
                    <input type="checkbox"
                           name="log_ids[]"
                           value="{{ $log->id }}">
                </th>
            @endif

            <td class="column-subject_rendered column-primary"
                data-label="Subject">
                {{ $log->subject_rendered
                    ?? ucfirst($log->type ?? 'email') . ' #' . $log->id
                }}
            </td>

            <td class="column-type tssg-card-start"
                data-label="Type">
                <span class="tssg-badge tssg-badge-{{ $log->type ?? 'email' }}">
                    {{ ucfirst($log->type ?? 'email') }}
                </span>
            </td>

            <td class="column-recipient_email tssg-card-wide"
                data-label="Recipient">
                {{ $log->recipient_email
                    ?? $log->recipient_phone
                    ?? '--' }}
            </td>

            <td class="column-status tssg-card-aside"
                data-label="Status">
                <span class="tssg-log-status is-{{ $log->status }}"
                      @if($log->shownError() !== '')
                          title="{{ $log->shownError() }}"
                      @endif>
                    {{ ucfirst($log->status ?? 'unknown') }}
                </span>
            </td>

            <td class="column-created_at tssg-card-end"
                data-label="Sent">
                {{ $log->formattedCreatedAt() }}
            </td>
        </tr>
    @empty
        <tr class="no-items">
            <td class="colspanchange no-results"
                colspan="{{ count($columns) + (($selectable ?? true) ? 1 : 0) }}">
                No messages sent yet.
            </td>
        </tr>
    @endforelse
</tbody>

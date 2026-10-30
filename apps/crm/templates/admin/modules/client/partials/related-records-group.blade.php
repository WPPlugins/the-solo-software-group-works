<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/partials/related-records-group.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One related-records group: heading with total, up to four
    linked records, and a "View all" link to the module list when
    the client has more than are shown.
--}}

<div class="tssg-related-group-head">
    <span class="tssg-related-group-label">{{ $group['label'] }}</span>
    <span class="tssg-related-group-count">{{ $group['total'] }}</span>
</div>

@if(!empty($group['rows']))
    @foreach($group['rows'] as $row)
        <div class="tssg-linked-record">
            <a href="{!! esc_url($row['url']) !!}" class="tssg-linked-record-ref">
                {{ $row['ref'] }}
            </a>
            <span class="tssg-linked-record-meta">
                {{ $row['meta'] }}
                <span class="tssg-badge tssg-badge-status-{{ $row['statusSlug'] }}">{{ $row['statusLabel'] }}</span>
            </span>
            @if($row['amount'] !== '')
                <span class="tssg-linked-record-amount">{{ $row['amount'] }}</span>
            @endif
        </div>
    @endforeach

    @if($group['viewAllUrl'] !== '')
        <a href="{!! esc_url($group['viewAllUrl']) !!}" class="tssg-related-view-all">
            View All ({{ $group['total'] }})
        </a>
    @endif
@else
    <p class="tssg-sidebar-empty-state">No {{ strtolower($group['label']) }} yet</p>
@endif

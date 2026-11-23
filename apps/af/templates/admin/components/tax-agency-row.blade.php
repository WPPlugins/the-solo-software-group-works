<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/tax-agency-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Agencies group (TaxAgencyRow). A cell's data-label
     is what the phone's card shows before the value; the name is the
     link to the agency's page. --}}

<tr class="iedit level-0 tssg-tax-agency-row {{ $agency->isArchived() ? 'is-archived' : '' }}" data-id="{{ $agency->id }}" data-search="{{ $search }}">
    <td class="column-name column-primary" data-label="Name">
        <a href="{!! esc_url($url) !!}" class="tssg-tax-period-name">{{ $agency->displayTitle() }}</a>
        @if($agency->isArchived())
            <span class="tssg-badge tssg-badge-archived">Archived</span>
        @endif
    </td>
    <td class="column-cadence tssg-card-start" data-label="Files">{{ $cadence }}</td>
    <td class="column-next_due tssg-card-end {{ $overdue ? 'is-overdue' : '' }}" data-label="Next due">{{ $nextDue !== '' ? $nextDue : 'Nothing due' }}</td>
    <td class="column-balance tssg-card-aside text-right" data-label="Balance">{{ $balance }}</td>
</tr>

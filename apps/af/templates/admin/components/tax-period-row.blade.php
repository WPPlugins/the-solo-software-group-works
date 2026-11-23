<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/tax-period-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Sales tax tab (TaxPeriodRow): the cells follow the
     table's column keys, and a cell's data-label is what the phone's
     card shows before the value. The agency is the link to the period
     page; the row's one action is a button, so the row itself is not
     clickable. An ended period behind an earlier one has no button
     and says which to mark first, the period page's own sentence cut
     to a line. data-nothing-due is what the bulk bar's Mark filed
     reads: it takes periods with nothing due. --}}

<tr class="iedit level-0 tssg-tax-period-row is-{{ $state }} {{ $overdue ? 'is-overdue' : '' }}"
    data-id="{{ $period->id }}"
    data-nothing-due="{{ $nothingDue ? '1' : '0' }}"
    data-open="{{ $period->isOpen() ? '1' : '0' }}">

    <th scope="row" class="check-column">
        <input type="checkbox" name="period_ids[]" value="{{ $period->id }}" autocomplete="off">
    </th>

    @foreach($keys as $key)
        @if($key === 'agency')
            <td class="column-agency column-primary" data-label="Agency">
                <a href="{!! esc_url($url) !!}" class="tssg-tax-period-name">{{ $agency }}</a>
            </td>
        @elseif($key === 'period_start')
            <td class="column-period_start tssg-card-start" data-label="Period">{{ $label }}</td>
        @elseif($key === 'due_on')
            <td class="column-due_on tssg-card-start {{ $overdue ? 'is-overdue' : '' }}" data-label="">{{ $due }}</td>
        @elseif($key === 'collected')
            <td class="column-collected tssg-card-hide text-right" data-label="Collected">{{ $collected }}</td>
        @elseif($key === 'adjustments')
            <td class="column-adjustments tssg-card-hide text-right" data-label="Adjustments">{{ $adjustments }}</td>
        @elseif($key === 'carried')
            <td class="column-carried tssg-card-hide text-right" data-label="Carried forward">{{ $carried }}</td>
        @elseif($key === 'net_due')
            <td class="column-net_due tssg-card-end text-right" data-label="Net due">{{ $netDue }}</td>
        @elseif($key === 'state')
            <td class="column-state tssg-card-aside" data-label="State">
                <span class="tssg-badge tssg-badge-tax-{{ $state }}">{{ $stateLabel }}</span>
            </td>
        @elseif($key === 'actions')
            <td class="column-actions tssg-card-actions tssg-tax-row-actions" data-label="">
                @if($action === 'file')
                    <button type="button"
                            class="tssg-btn tssg-btn-secondary tssg-tax-file-btn"
                            data-period-id="{{ $period->id }}"
                            data-mode="file">Mark filed</button>
                @elseif($action === 'pay')
                    <button type="button"
                            class="tssg-btn tssg-btn-secondary tssg-tax-file-btn"
                            data-period-id="{{ $period->id }}"
                            data-mode="pay">Record payment</button>
                @elseif($waitsFor !== '')
                    <span class="field-hint tssg-tax-row-waits">Mark {{ $waitsFor }} filed first</span>
                @endif
            </td>
        @endif
    @endforeach

    <td class="column-delete"></td>
</tr>

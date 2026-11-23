<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/tax-rate-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the Rates group (TaxRateRow). A cell's data-label is
     what the phone's card shows before the value; the name is the
     link to the rate's page; data-search is what the tab's search
     box matches (taxes.js). --}}

<tr class="iedit level-0 tssg-tax-rate-row {{ $rate->isArchived() ? 'is-archived' : '' }}" data-id="{{ $rate->id }}" data-search="{{ $search }}">
    <td class="column-name column-primary" data-label="Name">
        <a href="{!! esc_url($url) !!}" class="tssg-tax-period-name">{{ $rate->displayTitle() }}</a>
        @if($rate->isDefault())
            <span class="tssg-badge tssg-badge-tax-default">Default</span>
        @endif
        @if($rate->isArchived())
            <span class="tssg-badge tssg-badge-archived">Archived</span>
        @endif
    </td>
    <td class="column-percent tssg-card-aside" data-label="Percentage">{{ $percent }}</td>
    <td class="column-made_of tssg-card-wide" data-label="Made of">{{ $madeOf }}</td>
</tr>

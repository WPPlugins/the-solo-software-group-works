<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/account-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- One row of the chart of accounts (AccountRow): the cells follow the
     table's column keys, and a cell's data-label is what the phone's
     card shows before the value. --}}

<tr class="iedit level-0 clickable-row {{ $depth > 0 ? 'is-child' : '' }} {{ $account->isArchived() ? 'is-archived' : '' }} {{ $isNew ? 'is-new' : '' }}"
    data-id="{{ $account->id }}"
    data-sort="{{ $sortKey }}"
    data-edit-url="{!! esc_url($url) !!}">
    @foreach($keys as $key)
        @if($key === 'name')
            <td class="column-name column-primary" data-label="Name">
                @if($parentName !== '')
                    <span class="tssg-ledger-parent-name">{{ $parentName }} /</span>
                @endif
                <span class="tssg-ledger-account-name">{{ $account->name }}</span>
                @if($account->isSystem())
                    <span class="tssg-badge tssg-badge-system">System</span>
                @endif
                @if($account->isArchived())
                    <span class="tssg-badge tssg-badge-archived">Archived</span>
                @endif
            </td>
        @elseif($key === 'type')
            <td class="column-type tssg-card-hide" data-label="Type">{{ $account->typeLabel() }}</td>
        @elseif($key === 'subtype')
            <td class="column-subtype tssg-card-hide" data-label="Subtype">{{ $account->subtypeLabel() }}</td>
        @elseif($key === 'code' && $showCode)
            <td class="column-code tssg-card-hide" data-label="Code">{{ $account->code }}</td>
        @elseif($key === 'balance')
            <td class="column-balance tssg-card-aside text-right" data-label="{{ $figureLabel }}" title="{{ $figureTitle }}">
                @if($family)
                    <span class="tssg-ledger-rollup">Total</span>
                @endif
                {{ $figure }}
            </td>
        @endif
    @endforeach
</tr>

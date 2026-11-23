<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/opening-grid.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The opening balances rows (OpeningGrid): one row an account, its
    balance typed on the side the account normally carries. On the
    Periods tab the first cell is the account's name; on the wizard's
    Balances step a paying account's is its question. A bank, cash or
    card row is followed by a row of its own for its uncleared items
    where the build has Banking: each a note, which way the money was
    going and an amount, added from the template at the grid's foot.

    opening-grid.js reads every input under the nearest
    [data-opening-root], so a page may draw several grids and one
    equity figure.

    Variables: $rows, $readOnly, $total, $asks, $uncleared, $gridId,
    $day
--}}

<div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
    <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table tssg-ledger-opening"
           id="{{ $gridId }}"
           data-opening-grid>
        <thead>
            <tr>
                <th class="manage-column column-primary">Account</th>
                <th class="manage-column">Type</th>
                <th class="manage-column text-right">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr class="iedit level-0 {{ $row['archived'] ? 'is-archived' : '' }}" data-opening-row>
                    <td class="column-account column-primary" data-label="Account">
                        @if($asks && $day !== '')
                            <label for="{{ $gridId }}-{{ $row['id'] }}" class="tssg-opening-question">
                                @if($row['card'])
                                    What did {{ $row['name'] }} owe on {{ $day }}?
                                @else
                                    What was in {{ $row['name'] }} on {{ $day }}?
                                @endif
                            </label>
                        @else
                            {{ $row['name'] }}
                        @endif
                        @if($row['archived'])
                            <span class="tssg-badge tssg-badge-archived">Archived</span>
                        @endif

                    </td>
                    <td class="column-type tssg-card-start" data-label="Type">{{ $row['type'] }}</td>
                    <td class="column-balance tssg-card-aside text-right" data-label="Balance">
                        <input type="text"
                               inputmode="decimal"
                               class="tssg-ledger-opening-input"
                               id="{{ $gridId }}-{{ $row['id'] }}"
                               data-format="currency"
                               data-account-id="{{ $row['id'] }}"
                               data-normal="{{ $row['normal'] }}"
                               value="{{ $row['value'] }}"
                               placeholder="0.00"
                               aria-label="Opening balance of {{ $row['name'] }}, entered as a {{ $row['normal'] }} balance"
                               @if($row['archived']) readonly aria-readonly="true" @endif
                               @if($readOnly) disabled @endif>
                    </td>
                </tr>

                @if($uncleared && $row['paying'] && !$row['archived'])
                    <tr class="tssg-opening-sub {{ $row['items'] === [] ? '' : 'has-items' }}" data-opening-uncleared>
                        <td colspan="3" class="tssg-card-wide">
                            <div class="tssg-opening-uncleared__items" data-opening-items>
                                @foreach($row['items'] as $item)
                                    <div class="tssg-opening-item" data-opening-item>
                                        <input type="text"
                                               class="tssg-opening-item__note"
                                               maxlength="255"
                                               value="{{ $item['note'] }}"
                                               placeholder="e.g. Check 1042 to Acme Supply"
                                               aria-label="What had not cleared on {{ $row['name'] }}"
                                               data-opening-item-note
                                               @if($readOnly) disabled @endif>
                                        <select aria-label="Which way the money was going"
                                                data-opening-item-direction
                                                @if($readOnly) disabled @endif>
                                            <option value="out" {{ $item['direction'] === 'out' ? 'selected' : '' }}>Money out</option>
                                            <option value="in" {{ $item['direction'] === 'in' ? 'selected' : '' }}>Money in</option>
                                        </select>
                                        <input type="text"
                                               class="tssg-opening-item__amount"
                                               inputmode="decimal"
                                               data-format="currency"
                                               value="{{ $item['amount'] }}"
                                               placeholder="0.00"
                                               aria-label="Amount"
                                               data-opening-item-amount
                                               @if($readOnly) disabled @endif>
                                        @if(!$readOnly)
                                            <button type="button" class="tssg-link tssg-opening-item__remove" data-opening-item-remove>Remove</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if(!$readOnly)
                                <button type="button" class="tssg-link tssg-opening-uncleared__add" data-opening-item-add>Add a check or deposit that had not cleared</button>
                            @endif
                        </td>
                    </tr>
                @endif
            @endforeach

            @if($total)
                <tr class="tssg-ledger-totals">
                    <td class="column-account column-primary" data-label="Opening Balance Equity">Opening Balance Equity</td>
                    <td class="column-type tssg-card-hide"></td>
                    <td class="column-balance tssg-card-aside text-right" data-label="Balance"><span id="tssg-ledger-opening-equity" data-opening-equity>0.00</span></td>
                </tr>
            @endif
        </tbody>
    </table>
</div>

@if($uncleared && !$readOnly)
    <template data-opening-item-template>
        <div class="tssg-opening-item" data-opening-item>
            <input type="text"
                   class="tssg-opening-item__note"
                   maxlength="255"
                   placeholder="e.g. Check 1042 to Acme Supply"
                   aria-label="What had not cleared"
                   data-opening-item-note>
            <select aria-label="Which way the money was going" data-opening-item-direction>
                <option value="out">Money out</option>
                <option value="in">Money in</option>
            </select>
            <input type="text"
                   class="tssg-opening-item__amount"
                   inputmode="decimal"
                   data-format="currency"
                   placeholder="0.00"
                   aria-label="Amount"
                   data-opening-item-amount>
            <button type="button" class="tssg-link tssg-opening-item__remove" data-opening-item-remove>Remove</button>
        </div>
    </template>
@endif

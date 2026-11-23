<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-unassigned-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Not assigned panel (modules/taxes.md 4), above the Sales tax
    tab's rows while any tax has no agency or the pill asked for it:
    the sentence, each invoice with its date, percentage, tax and why
    no rate explains it, or the agency its tax will go to once one
    does; the way out in words; and Assign for a Works Manager once a
    rate explains at least one (tssg_af_tax_assign, taxes.js), which
    asks first with what it is about to move ($unassigned['assignAsk']),
    since it posts every such invoice again.
    Below: the shares Assign leaves, each a refund's or a
    credit's tax to move with a journal entry, and any other balance
    on Sales Tax Payable itself.

    Variables: $unassigned array{sentence, invoices, canAssign,
    assignAsk, waiting, shares, other, accountUrl}
--}}

<div class="section tssg-tax-unassigned" id="tssg-tax-unassigned">
    <div class="section-header">
        <h3 class="section-title">Not assigned</h3>
        <p class="section-hint">{{ $unassigned['sentence'] }}</p>
    </div>

    @if(!empty($unassigned['invoices']))
        <div class="tssg-list-table-wrapper tssg-taxes-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-taxes-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Invoice</th>
                        <th class="manage-column">Date</th>
                        <th class="manage-column">Percentage</th>
                        <th class="manage-column text-right">Tax</th>
                        <th class="manage-column">Why</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($unassigned['invoices'] as $row)
                        <tr class="iedit level-0 {{ $row['ready'] ? 'is-ready' : '' }}">
                            <td class="column-invoice column-primary" data-label="Invoice">
                                <a class="tssg-link" href="{!! esc_url($row['url']) !!}">{{ $row['reference'] }}</a>
                            </td>
                            <td class="column-date tssg-card-start" data-label="Date">{{ $row['date'] }}</td>
                            <td class="column-percent tssg-card-end" data-label="Percentage">{{ $row['percent'] }}</td>
                            <td class="column-tax tssg-card-aside text-right" data-label="Tax">{{ $row['tax'] }}</td>
                            <td class="column-reason tssg-card-wide" data-label="Why">{{ $row['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($unassigned['waiting'] > 0)
            <p class="field-hint">Add a rate at the percentage an invoice charged, on the Rates tab, then choose Assign. An invoice two rates could explain needs one of them named on it.</p>
        @endif
    @endif

    @if($unassigned['canAssign'])
        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-primary" id="tssg-tax-assign" data-ask="{{ $unassigned['assignAsk'] }}">Assign</button>
        </div>
        <p class="tssg-btn-row-hint" id="tssg-tax-assign-feedback" aria-live="polite"></p>
    @endif

    @if(!empty($unassigned['shares']))
        <p class="tssg-taxes-subhead">Assign leaves these: move each with a journal entry.</p>
        <ul class="tssg-taxes-lines">
            @foreach($unassigned['shares'] as $share)
                <li>
                    <a class="tssg-link" href="{!! esc_url($share['url']) !!}">{{ $share['label'] }}</a>
                    <span class="tssg-taxes-amount">{{ $share['amount'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($unassigned['other'] !== '')
        <p class="field-hint">
            Another {{ $unassigned['other'] }} sits on Sales Tax Payable itself, from an entry made by hand or an opening balance.
            @if($unassigned['accountUrl'] !== '')
                <a class="tssg-link" href="{!! esc_url($unassigned['accountUrl']) !!}">Open the account.</a>
            @endif
        </p>
    @endif
</div>

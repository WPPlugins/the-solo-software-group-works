<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/taxes/partials/tax-period-lines.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    What is behind a period's figures (modules/taxes.md 4): the
    journal's lines on the agency's account in the period, each with
    its date, its document (linked to the document's page, or to the
    entry where it has none), the part, the taxable amount and the
    tax, a line that took tax back reading below zero. The first
    $lines['limit'] are drawn; past that the Journal tab carries the
    rest, filtered to the account. A table that scrolls sideways in
    its card on a phone.

    Variables: $lines array{rows, more, journalUrl, limit}
--}}

@if($lines['rows'] === [])
    <p class="tssg-sidebar-empty-state">Nothing posted to this agency in the period.</p>
@else
    <div class="tssg-list-table-wrapper tssg-taxes-scroll">
        <table class="tssg-list-table tssg-list-table--cards tssg-taxes-table tssg-tax-lines">
            <thead>
                <tr>
                    <th class="manage-column">Date</th>
                    <th class="manage-column column-primary">Document</th>
                    <th class="manage-column">Part</th>
                    <th class="manage-column text-right">Taxable</th>
                    <th class="manage-column text-right">Tax</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines['rows'] as $row)
                    <tr class="iedit level-0">
                        <td class="column-date tssg-card-start" data-label="Date">{{ $row['date'] }}</td>
                        <td class="column-document column-primary">
                            <a class="tssg-link" href="{!! esc_url($row['url']) !!}">{{ $row['document'] }}</a>
                        </td>
                        <td class="column-part tssg-card-end" data-label="Part">{{ $row['part'] }}</td>
                        <td class="column-base tssg-card-start text-right" data-label="Taxable">{{ $row['base'] }}</td>
                        <td class="column-tax tssg-card-aside text-right" data-label="Tax">{{ $row['tax'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($lines['more'])
        <p class="field-hint">
            The first {{ $lines['limit'] }} lines.
            <a class="tssg-link" href="{!! esc_url($lines['journalUrl']) !!}">See every entry on this account in the Journal.</a>
        </p>
    @endif
@endif

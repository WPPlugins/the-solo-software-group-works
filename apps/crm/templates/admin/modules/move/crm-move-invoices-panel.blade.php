<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/crm-move-invoices-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Unpaid invoices card's own part of what Check found
    (IMPORT_EXPORT.md, The move), drawn by core's move-result partial
    under its counts and above Import. What a person must have read
    before anything is written:

    What the rows to import are. Core counts a row by its outcome
    and this card's file holds two kinds, so where a credit is among
    them one line says how many are invoices and how many credits.

    What the books will make of the dates, where books are kept: an
    invoice or a credit dated on or after the Books start date is
    counted as a sale, a discount or a receipt of its own day, not as
    an opening balance.

    Credits in this file: the credit memos and unapplied payments
    the report holds, each with what it becomes in Works. A choice is
    a select marked data-move-key and data-move-field, which core's
    move.js sends with Import; nothing here saves on its own. One
    control above the rows sets every credit memo at once
    (crm-move.js). A credit Works already holds is listed with no
    choice. Where the site has no credit notes there is no choice:
    each stays out and is remembered.

    Left out: every row the card will not import, each with why,
    the first five and the rest behind Show all. An invoice with
    nothing open, a credit left out by choice, and a row that is
    neither an invoice nor a credit, which is listed with its amount
    so what it stands for can be entered by hand.

    Variables from QuickBooksInvoices::panelData():
      $broughtInvoices (int)  $broughtCredits (int)  what core's To import figure is made of
      $credits       (array)  notes: key, what (memo or payment), called, num, client, date, amount, came, done, choice, why
      $memoCount     (int)    credit memos that still have a choice
      $creditNotes   (bool)   whether this site can hold a credit
      $left          (array)  notes: said, name, amount ('' where nothing is open), reason, unread
      $leftShown     (array)  the first five of them
      $leftMore      (array)  the rest
      $unread        (int)    how many of them are neither an invoice nor a credit
      $startDate     (string) the Books start date as read, '' where no books are kept
      $afterInvoices (int)    $afterMemos (int)  $afterPayments (int)
--}}

@if($broughtCredits > 0)
    <p class="tssg-move-lead" data-crm-move-brought>
        Of the {{ number_format_i18n($broughtInvoices + $broughtCredits) }} to import,
        {{ number_format_i18n($broughtInvoices) }} {{ $broughtInvoices === 1 ? 'is an invoice' : 'are invoices' }}
        and {{ number_format_i18n($broughtCredits) }} {{ $broughtCredits === 1 ? 'is a credit' : 'are credits' }}.
    </p>
@endif

@if($startDate !== '' && ($afterInvoices + $afterMemos + $afterPayments) > 0)
    <div class="tssg-notice tssg-notice-warning tssg-move-note">
        <strong>Some of this file is dated on or after {{ $startDate }}, the day your books start.</strong>
        @if($afterInvoices > 0)
            <p>
                {{ number_format_i18n($afterInvoices) }} {{ $afterInvoices === 1 ? 'invoice is' : 'invoices are' }}.
                Books counts each as a sale of what is still owed, on its date.
                If your QuickBooks balances already hold that income, set a later start date or leave them out of the file.
            </p>
        @endif
        @if($afterMemos > 0)
            <p>
                {{ number_format_i18n($afterMemos) }} {{ $afterMemos === 1 ? 'credit memo is' : 'credit memos are' }}.
                Books counts each as a discount given the day it comes in.
            </p>
        @endif
        @if($afterPayments > 0)
            <p>
                {{ number_format_i18n($afterPayments) }} {{ $afterPayments === 1 ? 'payment is' : 'payments are' }}.
                Books counts each as money received that day.
            </p>
        @endif
    </div>
@endif

@if($credits !== [])
    <div class="tssg-move-block tssg-crm-move-credits">
        <h4 class="tssg-move-heading">Credits in this file</h4>

        @if($creditNotes)
            <p class="tssg-move-lead">
                QuickBooks shows these customers a credit. A payment they made is their money, and can be refunded.
                A credit memo is often a discount, so it comes in as a goodwill credit, which comes off an invoice and is never paid out, unless you say the client paid it.
                Nothing is applied for you and nobody is told.
            </p>

            @if($memoCount > 1)
                <div class="field tssg-move-set-all">
                    <label class="field-label" for="tssg-crm-move-all-memos">Set every credit memo to</label>
                    <select id="tssg-crm-move-all-memos" data-crm-move-all-memos>
                        <option value="">Choose</option>
                        <option value="goodwill">Goodwill credit</option>
                        <option value="money">Money the client paid</option>
                        <option value="leave">Leave out</option>
                    </select>
                </div>
            @endif
        @else
            <p class="tssg-move-lead">
                This site has no credit notes, so these stay out of Works. Each of these clients owes less than their invoices say.
                Their invoices stay held when you turn reminders on for the rest.
            </p>
        @endif

        <div class="tssg-list-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-move-choices">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Client</th>
                        <th class="manage-column">In QuickBooks</th>
                        <th class="manage-column">Date</th>
                        <th class="manage-column text-right">Amount</th>
                        <th class="manage-column column-choice">In Works</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($credits as $credit)
                        <tr class="iedit level-0">
                            <td class="column-client column-primary">{{ $credit['client'] }}</td>
                            <td class="column-called tssg-card-start" data-label="In QuickBooks">{{ $credit['called'] }}{{ $credit['num'] !== '' ? ' ' . $credit['num'] : '' }}</td>
                            <td class="column-date tssg-card-end">{{ $credit['date'] }}</td>
                            <td class="column-amount tssg-card-aside text-right" data-label="Amount">{{ $credit['amount'] }}</td>
                            <td class="column-choice tssg-card-wide" data-label="In Works">
                                @if(!empty($credit['done']))
                                    In Works already
                                @elseif(!$creditNotes)
                                    Left out
                                @else
                                    <select data-move-key="{{ $credit['key'] }}"
                                            data-move-field="choice"
                                            data-crm-move-what="{{ $credit['what'] }}"
                                            aria-label="In Works, for {{ $credit['client'] }}">
                                        @if($credit['what'] === 'memo')
                                            <option value="goodwill" {{ $credit['choice'] === 'goodwill' ? 'selected' : '' }}>Goodwill credit</option>
                                        @endif
                                        <option value="money" {{ $credit['choice'] === 'money' ? 'selected' : '' }}>Money the client paid</option>
                                        <option value="leave" {{ $credit['choice'] === 'leave' ? 'selected' : '' }}>Leave out</option>
                                    </select>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($left !== [])
    <div class="tssg-move-block tssg-crm-move-left" data-crm-move-left>
        <h4 class="tssg-move-heading">Left out</h4>
        <p class="tssg-move-lead">
            {{ count($left) === 1 ? 'This row of the report is' : 'These ' . number_format_i18n(count($left)) . ' rows of the report are' }} not imported.
            @if($unread > 0)
                A row that is not an invoice, a credit memo or a payment never is: enter what it stands for by hand if it is still owed.
            @endif
        </p>

        <ul class="tssg-move-names">
            @foreach($leftShown as $row)
                <li>{{ $row['said'] }}{{ $row['name'] !== '' ? ', ' . $row['name'] : '' }}{{ $row['amount'] !== '' ? ', ' . $row['amount'] : '' }}: {{ $row['reason'] }}.</li>
            @endforeach
        </ul>

        @if($leftMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($left) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($leftMore as $row)
                        <li>{{ $row['said'] }}{{ $row['name'] !== '' ? ', ' . $row['name'] : '' }}{{ $row['amount'] !== '' ? ', ' . $row['amount'] : '' }}: {{ $row['reason'] }}.</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif

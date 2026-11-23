<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/crm-move-invoices-result.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Unpaid invoices card's own part of a run's result
    (IMPORT_EXPORT.md, The move; INVOICES.md, Reminders held).

    What came in as what. Core counts a run by outcome and this card
    imports two kinds of record, so where a credit came in the first
    line says how many of the rows imported are invoices and how many
    credits: the button below counts invoices alone.

    Every invoice the run imported is held: nobody is reminded and no
    late fee is added. One button, Turn on reminders for 5 invoices,
    turns both on for the run's invoices that are still held
    (tssg_move_invoices_release, posted by crm-move.js), passing over
    a client who holds a credit that has not been used, since a
    reminder would ask that client for more than QuickBooks said they
    owe. It names what it turns on and how many invoices, and the
    line under it says late fees come with them. It stands alone, so
    it is centered in core's button row (COMPONENTS.md, A row of
    buttons).

    Those clients are listed, each with the credits that make up
    what they hold, said as what each is (one this file brought, one
    Works held already, one this site could not hold), and the run's
    own invoices that wait for it. A client's older invoices are no
    part of the list. A release answers this partial drawn again, so
    the button's count and the list stand as they are. The card draws
    it on a later visit as well, under its standing line, for as long
    as an invoice of its last run is held.

    Credits from this file: where each credit memo and payment of
    the run's file went, from the record of the move. The credit
    note it became, and the client who holds it by the name that
    client has in Works, or that it was left out and why.

    Variables from QuickBooksInvoices::resultData() and holdData():
      $token           (string) the run
      $broughtInvoices (int)    $broughtCredits (int)  what core's Imported figure is made of; both 0 on a later visit
      $held            (int)    its invoices still held
      $holders         (array)  client, credit, credits: said, url, amount, from; invoices: reference, url, balance
      $fileCredits     (array)  said, customer, went, reference, url
      $creditNotes     (bool)   whether this site can hold a credit
      $unavailable     (int)    credits the site could not hold
--}}

<div class="tssg-crm-move-hold" data-crm-move-hold data-token="{{ $token }}">

    @if($broughtCredits > 0)
        <p class="tssg-move-lead" data-crm-move-brought>
            Of the {{ number_format_i18n($broughtInvoices + $broughtCredits) }} imported,
            {{ number_format_i18n($broughtInvoices) }} {{ $broughtInvoices === 1 ? 'is an invoice' : 'are invoices' }}
            and {{ number_format_i18n($broughtCredits) }} {{ $broughtCredits === 1 ? 'is a credit' : 'are credits' }}.
        </p>
    @endif

    @if($held > 0)
        <p class="tssg-move-lead">
            Reminders and late fees are held on {{ $held === 1 ? 'this invoice' : 'these invoices' }}: nobody has been emailed, and nobody is reminded until you say so.
        </p>

        <div class="tssg-btn-row">
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    data-crm-move-release
                    data-token="{{ $token }}">
                Turn on reminders for {{ $held === 1 ? '1 invoice' : number_format_i18n($held) . ' invoices' }}
            </button>
        </div>
        <p class="tssg-btn-row-hint">Late fees turn on with them. Each invoice is reminded and takes late fees by the rules every invoice follows, from now.</p>
    @else
        <p class="tssg-move-lead">Reminders and late fees are on for every invoice of this run.</p>
    @endif

    <div class="tssg-send-feedback" data-crm-move-hold-feedback style="display: none;">
        <span class="tssg-send-feedback-msg"></span>
    </div>

    @if(!$creditNotes && $unavailable > 0)
        <p class="tssg-move-lead">
            {{ number_format_i18n($unavailable) }} {{ $unavailable === 1 ? 'credit was' : 'credits were' }} left out: this site has no credit notes. {{ $unavailable === 1 ? 'That client owes' : 'Those clients owe' }} less than their invoices say.
        </p>
    @endif

    @if($holders !== [])
        <div class="tssg-move-block tssg-crm-move-holders" data-crm-move-holders>
            <h4 class="tssg-move-heading">Clients who hold a credit</h4>
            <p class="tssg-move-lead">
                The button above passes these invoices over until the credit is used: a reminder would ask for more than the client owes. Nothing was applied for you. Apply Credit is on each invoice's page.
            </p>
            <ul class="tssg-move-names">
                @foreach($holders as $holder)
                    <li>
                        {{ $holder['client'] }} holds {{ $holder['credit'] }}:
                        @foreach($holder['credits'] as $credit)
                            @if($credit['url'] !== '')
                                <a href="{!! esc_url($credit['url']) !!}" class="tssg-link">{{ $credit['said'] }}</a>
                            @else
                                {{ $credit['said'] }}
                            @endif
                            ({{ $credit['amount'] }}, {{ $credit['from'] }}){{ $loop->last ? '.' : ',' }}
                        @endforeach
                        Held from this run:
                        @foreach($holder['invoices'] as $invoice)
                            <a href="{!! esc_url($invoice['url']) !!}" class="tssg-link">{{ $invoice['reference'] }}</a> ({{ $invoice['balance'] }}){{ $loop->last ? '.' : ',' }}
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($fileCredits !== [])
        <div class="tssg-move-block tssg-crm-move-file-credits" data-crm-move-file-credits>
            <h4 class="tssg-move-heading">Credits from this file</h4>
            <p class="tssg-move-lead">
                Where each credit memo and payment of the file went, and which client in Works holds it.
            </p>
            <ul class="tssg-move-names">
                @foreach($fileCredits as $credit)
                    <li>
                        {{ $credit['said'] }}{{ $credit['customer'] !== '' ? ', ' . $credit['customer'] : '' }}:
                        @if($credit['url'] !== '')
                            <a href="{!! esc_url($credit['url']) !!}" class="tssg-link">{{ $credit['reference'] }}</a>,
                        @endif
                        {{ $credit['went'] }}.
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

</div>

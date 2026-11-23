<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/books-move-balances.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What the Opening balances card found in a trial balance
    (modules/setup.md 4 and 5), drawn by core's move handler where a
    card that reads rows has its counts: the card is no list, so this
    view is the whole of what Check answers, and it carries the
    card's one action.

    A file that cannot be used says why and names the accounts that
    stop it. One that can is drawn as the opening entry it would
    post: a row a Books account with its debit or its credit and the
    QuickBooks accounts it was read from, the total, and what Opening
    Balance Equity takes. Under it, what was left out of the grid on
    purpose, and Use these balances, which books-move.js posts to
    tssg_af_move_balances_use with the run's token. Where an opening
    entry stands, the first press draws the sentence that asks and
    the two answers to it. The action is core's button row, one
    width and centered, with the line that explains it under the row
    (core COMPONENTS.md, A row of buttons).

    Once Books is live the two figures the grid leaves out are set
    beside the books under the table (partials.move-balances-tie).

    Variables from QuickBooksBalances::readWhole():
      $token        (string) the run
      $refusal      (string) why the file cannot be used, '' when it can
      $unmapped     (array)  the account names that stop it
      $lines        (array)  account, type, debit, credit, from
      $debits       (string) $credits (string)
      $equityDebit  (string) $equityCredit (string) what balances the entry
      $earned       (string) the year's result to that day, '' for none
      $earnedProfit (bool)
      $skipped      (array)  name, amount, reason
      $absorbed     (string) QuickBooks' own Opening Balance Equity, '' for none
      $receivable   (string) $payable (string) the file's two figures
      $day          (string) the day before the Books start date
      $live         (bool)   whether Books is set up
      $replaces     (string) the reference of the opening entry that stands, '' for none
      $tie          (array)  OpeningTieOut::read(), [] before Books is live
--}}

@if($refusal !== '')

    <div class="tssg-notice tssg-notice-warning tssg-move-note">
        <strong>{{ $refusal }}</strong>
        @if($unmapped !== [])
            <ul class="tssg-move-names">
                @foreach($unmapped as $name)
                    <li>{{ $name }}</li>
                @endforeach
            </ul>
        @endif
    </div>

@else

    <div class="tssg-move-block tssg-af-move-balances" data-af-move-balances data-token="{{ $token }}">
        <h4 class="tssg-move-heading">Opening balances as of {{ $day }}</h4>
        <p class="tssg-move-lead">
            Each balance sits on the Books account its QuickBooks account stands for. Opening Balance Equity takes the other side, so the entry balances.
            Checks and deposits that had not cleared by that day are not in a trial balance: add them on the grid from QuickBooks' reconciliation report.
        </p>

        <div class="tssg-list-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-af-move-balances-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Account</th>
                        <th class="manage-column column-from">From QuickBooks</th>
                        <th class="manage-column text-right">Debit</th>
                        <th class="manage-column text-right">Credit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($lines as $line)
                        <tr class="iedit level-0">
                            <td class="column-account column-primary">{{ $line['account'] }}</td>
                            <td class="column-from tssg-card-wide" data-label="From">{{ $line['from'] }}</td>
                            <td class="column-debit text-right {{ $line['debit'] !== '' ? 'tssg-card-start' : 'tssg-card-hide' }}" data-label="Debit">{{ $line['debit'] }}</td>
                            <td class="column-credit text-right {{ $line['credit'] !== '' ? 'tssg-card-start' : 'tssg-card-hide' }}" data-label="Credit">{{ $line['credit'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="iedit level-0 tssg-af-move-balances-equity">
                        <td class="column-account column-primary">Opening Balance Equity</td>
                        <td class="column-from tssg-card-wide" data-label="From">What makes the entry balance</td>
                        <td class="column-debit text-right {{ $equityDebit !== '' ? 'tssg-card-start' : 'tssg-card-hide' }}" data-label="Debit">{{ $equityDebit }}</td>
                        <td class="column-credit text-right {{ $equityCredit !== '' ? 'tssg-card-start' : 'tssg-card-hide' }}" data-label="Credit">{{ $equityCredit }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul class="tssg-move-names tssg-af-move-balances-notes">
            <li>
                Accounts Receivable ({{ $receivable }}) and Accounts Payable ({{ $payable }}) are left out.
                They come in with your unpaid invoices, bills and credits, each as its own opening balance.
            </li>
            @if($earned !== '')
                <li>
                    Income and expenses to that day, a {{ $earnedProfit ? 'profit' : 'loss' }} of {{ $earned }}, are in Retained Earnings, so your Books year starts from zero.
                </li>
            @endif
            @if($absorbed !== '')
                <li>
                    QuickBooks' own Opening Balance Equity ({{ $absorbed }}) is left out. Books works that side out from everything else.
                </li>
            @endif
            @foreach($skipped as $row)
                <li>
                    {{ $row['name'] }} ({{ $row['amount'] }}) is left out, because you skipped the account{{ $row['reason'] !== '' ? ': ' . $row['reason'] : '' }}.
                </li>
            @endforeach
        </ul>

        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-primary" data-af-move-balances-use>Use these balances</button>
        </div>
        <p class="tssg-btn-row-hint" data-af-move-balances-hint>
            @if(!$live)
                They fill the opening balances below, in place of what is typed there, and post when you finish Books setup.
            @elseif($replaces !== '')
                Opening balances are posted already, as {{ $replaces }}. Using these replaces that entry by reversal.
            @else
                They post as one opening entry dated {{ $day }}.
            @endif
        </p>

        <div class="tssg-notice tssg-notice-warning tssg-move-note" data-af-move-balances-ask hidden>
            <strong data-af-move-balances-ask-text></strong>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-primary" data-af-move-balances-replace>Replace the opening entry</button>
                <button type="button" class="tssg-btn tssg-btn-secondary" data-af-move-balances-keep>Keep the one that stands</button>
            </div>
        </div>

        <div class="tssg-send-feedback" data-af-move-balances-feedback style="display: none;">
            <span class="tssg-send-feedback-msg"></span>
        </div>
    </div>

    <div data-af-move-tie-region>
        @include('admin.modules.move.partials.move-balances-tie', ['tie' => $tie])
    </div>

@endif

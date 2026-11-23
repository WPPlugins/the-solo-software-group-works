<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-compare-table.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What a comparison found (modules/setup.md 5, Compare a trial
    balance), answered by tssg_af_move_compare and placed under the
    card's Compare button: the accounts that differ, the largest
    difference first, each with what QuickBooks says, what Books
    holds and the difference, on the side the account normally
    carries; then the accounts that agree, behind a count.

    Under the accounts that differ, where the build carries the
    assistant, Explain the differences with AI (partials.books-assist,
    reached through @includeIf): books-move-assist.js posts the run
    and the basis this table was drawn on, and the notes it answers
    are placed under the button.

    When nothing differs it says so and leads to the Periods tab,
    where the lock date is moved to the day before the Books start
    date, which is QuickBooks left behind; once the lock is there it
    says that instead.

    Variables from TrialBalanceCompare::run():
      $asOf       (string) the day compared
      $basis      (string) accrual or cash
      $basisLabel (string) "an accrual basis" or "a cash basis"
      $differs    (array)  account, note, file, books, difference
      $agrees     (array)  the same, for the accounts that agree
      $periodsUrl (string) the Periods tab
      $lockDay    (string) the day before the Books start date
      $locked     (bool)   whether the lock date is on or after it
--}}

<div class="tssg-move-block tssg-af-move-compared" data-af-move-compared data-basis="{{ $basis }}" data-differences="{{ count($differs) }}">

    @if($differs === [])

        <div class="tssg-notice tssg-notice-info tssg-move-note">
            <strong>Nothing differs. Books and QuickBooks agree as of {{ $asOf }}, on {{ $basisLabel }}.</strong>
            @if($locked)
                <p>The lock date is on or after {{ $lockDay }}, so nothing from before your books started can change.</p>
            @else
                <p>Move the lock date to {{ $lockDay }}, the day before your Books start date, and QuickBooks is left behind.</p>
                <div class="tssg-btn-row">
                    <a class="tssg-btn tssg-btn-secondary" href="{!! esc_url($periodsUrl) !!}">Open the Periods tab</a>
                </div>
            @endif
        </div>

    @else

        <h4 class="tssg-move-heading">
            {{ number_format_i18n(count($differs)) }} {{ count($differs) === 1 ? 'account differs' : 'accounts differ' }} as of {{ $asOf }}, on {{ $basisLabel }}
        </h4>
        <p class="tssg-move-lead">
            Each figure is on the side its account normally carries. The largest difference is first.
        </p>

        <div class="tssg-list-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-af-move-compare-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Account</th>
                        <th class="manage-column text-right">In QuickBooks</th>
                        <th class="manage-column text-right">In Books</th>
                        <th class="manage-column text-right">Difference</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($differs as $row)
                        <tr class="iedit level-0">
                            <td class="column-account column-primary">
                                {{ $row['account'] }}
                                @if($row['note'] !== '')
                                    <span class="field-hint">{{ $row['note'] }}</span>
                                @endif
                            </td>
                            <td class="column-file tssg-card-start text-right" data-label="In QuickBooks">{{ $row['file'] }}</td>
                            <td class="column-books tssg-card-end text-right" data-label="In Books">{{ $row['books'] !== '' ? $row['books'] : 'None' }}</td>
                            <td class="column-difference tssg-card-aside text-right" data-label="Difference">{{ $row['difference'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @includeIf('admin.modules.setup.partials.books-assist', ['kind' => 'compare'])

    @endif

    @if($agrees !== [])
        <details class="tssg-move-more tssg-af-move-compare-agree">
            <summary>{{ number_format_i18n(count($agrees)) }} {{ count($agrees) === 1 ? 'account agrees' : 'accounts agree' }}</summary>
            <ul class="tssg-move-names">
                @foreach($agrees as $row)
                    <li>{{ $row['account'] }}, {{ $row['books'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif

</div>

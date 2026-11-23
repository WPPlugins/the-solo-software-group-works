<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-balances-tie.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The two figures the opening balances leave out, set beside the
    books (modules/setup.md 5, Opening balances): what customers owed
    and what the business owed its vendors on the day before the
    Books start date, as the trial balance had them and as the ledger
    holds them. Drawn under the Opening balances card's proposal, as
    the card's standing view on a later visit, and again by
    tssg_af_move_balances_use once the balances have posted.

    A side that agrees says so. One that differs says by how much and
    names what explains it: a credit left out of the move, or a row
    of a kind the cards do not read. What nothing explains is said
    last, and under it what Books counts on that day that this move
    did not import, by reference: the invoices or bills Works held
    already, a credit a customer or a vendor held, and what else
    stands on the account. Then whether those are the whole of it,
    or what is left with them set aside. They tie nothing: one that
    QuickBooks counted as well is in Works twice.

    So the person may say so. Where every side still open is open by
    Works' own documents and nothing else, These are Works' own stands
    under the table in core's button row with its line under it, a
    Works Admin's press that books-move.js posts to
    tssg_af_move_balances_own with the gap each side showed. A side
    their OK ties says who gave it and when; one whose gap has moved
    since says it is open again and by how much. The button is drawn
    only where the figures are the ones in use ($own): Check's
    preview of a file not yet used offers nothing.

    Variables:
      $tie (array) OpeningTieOut::read(): ready, wait, tied, offer,
           sides: key, gap, label, hint, file, books, difference,
           agrees, named (list of sentences), unexplained, beyond
           (list of sentences), beyondWhole (bool), beyondLeft
           (string), owned (string), reopened (string), tied.
           [] draws nothing.
      $own (bool) whether the figures are the ones in use, so the
           button may be offered; absent is false.
--}}

@if(!empty($tie))
    <div class="tssg-move-block tssg-af-move-tie" data-af-move-tie>
        <h4 class="tssg-move-heading">Unpaid invoices and bills beside the trial balance</h4>

        @if(!$tie['ready'])
            <p class="tssg-move-lead">
                @if($tie['wait'] === 'reading')
                    Books is still reading your invoices and payments. The two figures are set beside the books once it has finished.
                @else
                    Once Books is set up, the Move from QuickBooks page sets these two figures beside your unpaid invoices and bills.
                @endif
            </p>
        @else
            <p class="tssg-move-lead">
                Neither figure is typed into the opening balances. Each comes in with the invoices, the bills and the credits themselves,
                so what the books hold should match what QuickBooks said.
            </p>

            <div class="tssg-list-table-wrapper">
                <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-af-move-tie-table">
                    <thead>
                        <tr>
                            <th class="manage-column column-primary">On that day</th>
                            <th class="manage-column text-right">In QuickBooks</th>
                            <th class="manage-column text-right">In Books</th>
                            <th class="manage-column column-difference">Difference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tie['sides'] as $side)
                            <tr class="iedit level-0 {{ $side['tied'] ? 'is-tied' : 'is-open' }}">
                                <td class="column-side column-primary">
                                    <strong>{{ $side['label'] }}</strong>
                                    <span class="field-hint">{{ $side['hint'] }}</span>
                                </td>
                                <td class="column-file tssg-card-start text-right" data-label="In QuickBooks">{{ $side['file'] }}</td>
                                <td class="column-books tssg-card-end text-right" data-label="In Books">{{ $side['books'] }}</td>
                                <td class="column-difference tssg-card-wide" data-label="">
                                    @if($side['agrees'])
                                        They agree.
                                    @else
                                        Difference {{ $side['difference'] }}.
                                        @foreach($side['named'] as $sentence)
                                            {{ $sentence }}.
                                        @endforeach
                                        @if($side['unexplained'] !== '')
                                            <span class="tssg-af-move-tie-open">Not explained: {{ $side['unexplained'] }}.</span>
                                        @endif
                                        @if($side['beyond'] !== [])
                                            <span class="tssg-af-move-tie-beyond">
                                                Books counts on that day:
                                                @foreach($side['beyond'] as $sentence)
                                                    <span class="tssg-af-move-tie-beyond-line">{{ $sentence }}.</span>
                                                @endforeach
                                                @if($side['beyondWhole'])
                                                    That is the whole of what is not explained.
                                                @else
                                                    With {{ count($side['beyond']) === 1 ? 'that' : 'those' }} set aside, {{ $side['beyondLeft'] }} is still not explained.
                                                @endif
                                            </span>
                                        @endif
                                        @if($side['owned'] !== '')
                                            <span class="tssg-af-move-tie-owned">{{ $side['owned'] }}</span>
                                        @endif
                                        @if($side['reopened'] !== '')
                                            <span class="tssg-af-move-tie-reopened">{{ $side['reopened'] }}</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if(!$tie['tied'])
                <p class="field-hint">
                    A difference nothing explains is an invoice or a bill that has not been imported, one entered twice, or one whose amount differs from QuickBooks.
                    Import Unpaid invoices and Unpaid bills from reports as of the same day, then look again.
                    An invoice or a bill Works held already is counted in Books whether QuickBooks held it or not: where QuickBooks did, and the move imported its copy, it is in Works twice.
                </p>
            @endif

            @if($tie['offer'] && !empty($own))
                <div class="tssg-btn-row">
                    <button type="button"
                            class="tssg-btn tssg-btn-primary"
                            data-af-move-tie-own
                            @foreach($tie['sides'] as $side)
                                data-{{ $side['key'] }}="{{ $side['gap'] }}"
                            @endforeach
                            >These are Works' own</button>
                </div>
                <p class="tssg-btn-row-hint">
                    Press this only if QuickBooks never had the invoices and bills named above. Works keeps your OK with today's date and the amount, and the checklist row is ticked. If the difference changes later, the row opens again.
                </p>
            @endif

            @if(!empty($own))
                <div class="tssg-send-feedback" data-af-move-tie-feedback style="display: none;">
                    <span class="tssg-send-feedback-msg"></span>
                </div>
            @endif
        @endif
    </div>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/books-move-bills.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Unpaid bills card's own part of what Check found and of what
    a run did (modules/setup.md 4 and 5), drawn by core's move-result
    partial under its counts. What a person must have read before
    anything is written:

    What the books will make of the dates: a bill or a credit dated
    on or after the Books start date posts as a cost or a return of
    its own day, not as an opening balance.

    Bills in this file: each bill that will come in, with its
    category. A category is a select marked data-move-key and
    data-move-field, which core's move.js sends with Import, and
    data-move-required, which holds Import while it is empty. A
    bill's is marked data-move-settles too, so the row moves from
    Waiting for you to To import in the counts above as it is
    answered. A credit settles on two answers, so its row keeps what
    they come to in one hidden input (data-af-move-outcome, set by
    books-move.js), which core counts by in the same way. One
    control above the rows sets every row that has none
    (books-move.js). A row that waits for something else says what
    in its own row, so the page lists no waiting row of its own
    (QuickBooksBills::listsWaiting()).

    Credits in this file: the vendor credits and the payments no
    bill has taken, each with its category and what it becomes in
    Works. Leave out needs no category. A credit Works already holds
    is listed with nothing to choose.

    Left out: the rows that are neither a bill nor a credit, listed
    with their amount, and the rows with nothing left open, so every
    row the count above calls Left out is named with why. A row is
    named by what the file gives of it, and by its place in the file
    where it gives nothing (label). A section's heading is no row and
    is not in either list. And the vendors whose export showed an
    open balance that no row of this file accounts for.

    After Import the view is the same with nothing to choose: the
    bills that still wait, and what became of each credit.

    Variables from QuickBooksBills::panelData():
      $pass         (string) check or bring
      $bills        (array)  notes: key, vendor, num, date, amount, category, need
      $unset        (int)    rows that have no category yet
      $credits      (array)  notes: key, vendor, num, date, amount, category, need, what, called, done, choice
      $others       (array)  notes: label, amount
      $settled      (array)  notes: label; the rows with nothing left open
      $categories   (array)  AccountOptions::categoryGroups()
      $names        (array)  account id => the category's label
      $startDate    (string) the Books start date as read
      $afterBills   (int)    $afterCredits (int)
      $orphans      (array)  name, amount, on (the day its vendor list was imported), gone (a later list does not name it)
--}}

@if($pass === 'check' && $startDate !== '' && ($afterBills + $afterCredits) > 0)
    <div class="tssg-notice tssg-notice-warning tssg-move-note">
        <strong>Some of this file is dated on or after {{ $startDate }}, the day your books start.</strong>
        @if($afterBills > 0)
            <p>
                {{ number_format_i18n($afterBills) }} {{ $afterBills === 1 ? 'bill is' : 'bills are' }}.
                Books counts each as a cost of what is still owed, on its date, and not as an opening balance.
                If your QuickBooks balances already hold that cost, set a later start date or leave them out of the file.
            </p>
        @endif
        @if($afterCredits > 0)
            <p>
                {{ number_format_i18n($afterCredits) }} {{ $afterCredits === 1 ? 'credit is' : 'credits are' }}.
                Books counts each against its category on its date.
            </p>
        @endif
    </div>
@endif

@if($bills !== [] || $credits !== [])
    <div data-af-move-bills>
        @if($pass === 'check' && $unset > 1)
            <div class="field tssg-move-set-all">
                <label class="field-label" for="tssg-af-move-all-categories">Set every row with no category to</label>
                <select id="tssg-af-move-all-categories" data-af-move-all-categories>
                    <option value="">Choose</option>
                    @include('admin.modules.expenses.partials.category-options', ['options' => $categories, 'selected' => 0])
                </select>
            </div>
        @endif

        @if($bills !== [])
            <div class="tssg-move-block tssg-af-move-bills">
                <h4 class="tssg-move-heading">{{ $pass === 'check' ? 'Bills in this file' : 'Bills that still wait' }}</h4>

                @if($pass === 'check')
                    <p class="tssg-move-lead">
                        Each bill comes in for what is still owed, on one line. The line needs a category,
                        because a cash report counts the cost under it on the day the bill is paid.
                    </p>
                @endif

                <div class="tssg-list-table-wrapper">
                    <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-move-choices">
                        <thead>
                            <tr>
                                <th class="manage-column column-primary">Vendor</th>
                                <th class="manage-column">Bill</th>
                                <th class="manage-column">Date</th>
                                <th class="manage-column text-right">Still owed</th>
                                <th class="manage-column column-choice">Category</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bills as $bill)
                                <tr class="iedit level-0">
                                    <td class="column-vendor column-primary">{{ $bill['vendor'] }}</td>
                                    <td class="column-num tssg-card-start" data-label="Bill">{{ $bill['num'] !== '' ? $bill['num'] : 'No number' }}</td>
                                    <td class="column-date tssg-card-end">{{ $bill['date'] }}</td>
                                    <td class="column-amount tssg-card-aside text-right" data-label="Still owed">{{ $bill['amount'] }}</td>
                                    <td class="column-choice tssg-card-wide" data-label="Category">
                                        @if($pass === 'check' && ($bill['need'] === '' || $bill['need'] === 'Choose its category'))
                                            <select data-move-key="{{ $bill['key'] }}"
                                                    data-move-field="category"
                                                    data-af-move-category
                                                    data-move-required
                                                    data-move-settles="brought"
                                                    aria-label="Category, for {{ $bill['vendor'] }}">
                                                <option value="">Choose a category</option>
                                                @include('admin.modules.expenses.partials.category-options', ['options' => $categories, 'selected' => (int) $bill['category']])
                                            </select>
                                        @elseif($bill['need'] !== '')
                                            {{ $bill['need'] }}.
                                        @else
                                            {{ $names[(int) $bill['category']] ?? '' }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if($credits !== [])
            <div class="tssg-move-block tssg-af-move-credits">
                <h4 class="tssg-move-heading">Credits in this file</h4>
                <p class="tssg-move-lead">
                    A credit a vendor owes you is held with the vendor until you apply it to one of their bills.
                    Each takes a category, which is where a cash report counts it on the day it settles a bill.
                    Nothing is applied for you.
                </p>

                <div class="tssg-list-table-wrapper">
                    <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-move-choices">
                        <thead>
                            <tr>
                                <th class="manage-column column-primary">Vendor</th>
                                <th class="manage-column">In QuickBooks</th>
                                <th class="manage-column">Date</th>
                                <th class="manage-column text-right">Amount</th>
                                <th class="manage-column column-choice">Category</th>
                                <th class="manage-column column-choice">In Works</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($credits as $credit)
                                <tr class="iedit level-0" data-af-move-credit>
                                    <td class="column-vendor column-primary">{{ $credit['vendor'] }}</td>
                                    <td class="column-called tssg-card-start" data-label="In QuickBooks">{{ $credit['called'] }}{{ $credit['num'] !== '' ? ' ' . $credit['num'] : '' }}</td>
                                    <td class="column-date tssg-card-end">{{ $credit['date'] }}</td>
                                    <td class="column-amount tssg-card-aside text-right" data-label="Amount">{{ $credit['amount'] }}</td>

                                    @if(!empty($credit['done']))
                                        <td class="column-choice tssg-card-hide"></td>
                                        <td class="column-choice tssg-card-wide" data-label="In Works">In Works already</td>
                                    @elseif($pass !== 'check' || ($credit['need'] !== '' && $credit['need'] !== 'Choose its category'))
                                        <td class="column-choice tssg-card-wide" data-label="Category">{{ $credit['choice'] === 'leave' ? '' : ($names[(int) $credit['category']] ?? '') }}</td>
                                        <td class="column-choice tssg-card-wide" data-label="In Works">
                                            @if($credit['need'] !== '')
                                                {{ $credit['need'] }}.
                                            @else
                                                {{ $credit['choice'] === 'leave' ? 'Left out' : 'Held with the vendor' }}
                                            @endif
                                        </td>
                                    @else
                                        <td class="column-choice tssg-card-wide" data-label="Category">
                                            <select data-move-key="{{ $credit['key'] }}"
                                                    data-move-field="category"
                                                    data-af-move-category
                                                    {{ $credit['choice'] === 'leave' ? 'disabled' : 'data-move-required' }}
                                                    aria-label="Category, for {{ $credit['vendor'] }}">
                                                <option value="">Choose a category</option>
                                                @include('admin.modules.expenses.partials.category-options', ['options' => $categories, 'selected' => (int) $credit['category']])
                                            </select>
                                        </td>
                                        <td class="column-choice tssg-card-wide" data-label="In Works">
                                            <select data-move-key="{{ $credit['key'] }}"
                                                    data-move-field="choice"
                                                    data-af-move-choice
                                                    aria-label="In Works, for {{ $credit['vendor'] }}">
                                                <option value="hold" {{ $credit['choice'] === 'hold' ? 'selected' : '' }}>Hold with the vendor</option>
                                                <option value="leave" {{ $credit['choice'] === 'leave' ? 'selected' : '' }}>Leave out</option>
                                            </select>
                                            <input type="hidden"
                                                   data-af-move-outcome
                                                   data-move-settles="brought:brought,left:left"
                                                   value="{{ $credit['choice'] === 'leave' ? 'left' : ((int) $credit['category'] > 0 ? 'brought' : '') }}">
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endif

@if($others !== [] || ($settled ?? []) !== [])
    <div class="tssg-move-block tssg-af-move-others">
        <h4 class="tssg-move-heading">Left out</h4>

        @if($others !== [])
            <p class="tssg-move-lead">
                {{ count($others) === 1 ? 'This row is' : 'These rows are' }} on the report and {{ count($others) === 1 ? 'is' : 'are' }} not a bill, a vendor credit or a payment. Enter what {{ count($others) === 1 ? 'it stands' : 'they stand' }} for by hand if it is still owed.
            </p>
            <ul class="tssg-move-names">
                @foreach($others as $other)
                    <li>{{ $other['label'] }}, {{ $other['amount'] }}</li>
                @endforeach
            </ul>
        @endif

        @if(($settled ?? []) !== [])
            <p class="tssg-move-lead">
                {{ count($settled) === 1 ? 'This row has' : 'These rows have' }} nothing left open in QuickBooks, so there is nothing to import.
            </p>
            <ul class="tssg-move-names">
                @foreach($settled as $row)
                    <li>{{ $row['label'] }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@if($orphans !== [])
    <div class="tssg-move-block tssg-af-move-orphans">
        <h4 class="tssg-move-heading">A balance with no bill</h4>
        <p class="tssg-move-lead">
            When the vendor list was imported, QuickBooks showed {{ count($orphans) === 1 ? 'this vendor' : 'these vendors' }} an open balance, and this file has no row for {{ count($orphans) === 1 ? 'it' : 'them' }}.
            The figure is the vendor list's, not this file's.
            Look at each in QuickBooks: a bill may be missing from the report, or the balance may be a journal entry.
        </p>
        <ul class="tssg-move-names">
            @foreach($orphans as $orphan)
                <li>
                    {{ $orphan['name'] }}, {{ $orphan['amount'] }}{{ $orphan['on'] !== '' ? ', as the vendor list imported on ' . $orphan['on'] . ' had it' : '' }}.
                    @if($orphan['gone'])
                        A vendor list imported since does not name this vendor.
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

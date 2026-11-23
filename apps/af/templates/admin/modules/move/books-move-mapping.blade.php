<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/books-move-mapping.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Chart of accounts card's mapping table (modules/setup.md 4
    and 5), drawn by core's move-result partial under its counts,
    after Check and again after Import: a row a QuickBooks account
    with what it is in Books.

    After Check a row can be changed. What a row says rides five
    hidden inputs marked data-move-key and data-move-field, which
    core's move.js sends with Import: the choice (an account's id,
    new or skip), the kind and the Schedule C line of a new account,
    the reason of a skipped one, and who chose. Change opens the
    row's editor, built by books-move.js from the one template under
    the table, and Done saves the row through
    tssg_af_move_mapping_save and checks the file again, so the
    counts above the table are what Import will do. A row that
    waits for an answer marks the input it waits on
    data-move-required, which holds Import until it has a value,
    and so does a row whose editor holds a change Done has not kept.
    Done is a row's own action and stays in the row's editor, with
    what it says beside it.

    After Import the table is the same rows as they were kept, with
    no Change: a mapping is edited by checking the file again.

    Where the build carries the assistant and rows are still set to
    New account, the table also offers Suggest matches with AI
    (partials.books-assist, reached through @includeIf).
    books-move-assist.js writes each suggestion into its row as the
    editor would, marked as the assistant's, and Import keeps it.

    Variables from QuickBooksAccounts::panelData():
      $pass      (string) check or bring
      $token     (string) the run, for a press that reads its rows again on the server
      $rows      (array)  notes: key, name, type, detail, balance, outcome, books, account,
                          kindKey, kindLabel, line, under, reason, origin, proposed, why, need,
                          insteadId, instead, summary
      $waiting   (int)    rows that wait for an answer
      $fresh     (int)    rows code left as New account
      $balances  (bool)   whether a row shows a balance, which the line under the table speaks of
      $scheduleC (bool)   whether the chart is the Schedule C one
      $accounts  (array)  the live chart by type: label, accounts: id, name
      $kinds     (array)  the kinds of a new account by type: label, kinds: value => label
      $lines     (array)  Schedule C line => label, [] off that chart
--}}

@if($rows !== [])
    <div class="tssg-move-block tssg-af-map"
         data-af-map
         data-source="quickbooks"
         data-token="{{ $token }}"
         data-schedule-c="{{ $scheduleC ? '1' : '0' }}">

        @if($pass === 'check')
            <p class="tssg-move-lead">
                Each QuickBooks account is set against your chart: an account Books has, a new account, or nothing.
                Change any row, then import the chart. Two QuickBooks accounts may share one Books account.
            </p>

            @if($waiting > 0)
                <div class="tssg-notice tssg-notice-warning tssg-move-note">
                    <strong>{{ number_format_i18n($waiting) }} {{ $waiting === 1 ? 'row needs' : 'rows need' }} your answer before the chart comes in.</strong>
                </div>
            @endif

            @if($fresh > 0)
                @includeIf('admin.modules.setup.partials.books-assist', ['kind' => 'mapping'])
            @endif
        @endif

        <div class="tssg-list-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-move-table tssg-af-map-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">In QuickBooks</th>
                        <th class="manage-column text-right">Balance</th>
                        <th class="manage-column column-books">In Books</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        @include('admin.modules.move.partials.move-mapping-row', ['row' => $row, 'editable' => $pass === 'check'])
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($balances ?? false)
            <p class="field-hint tssg-af-map-balances">
                The balances are as QuickBooks holds them. Nothing is posted from this table: opening balances are posted from the Opening balances section.
            </p>
        @endif

        @if($pass === 'check')
            <template data-af-map-editor-template>
                <div class="tssg-af-map-fields">
                    <label class="tssg-af-map-field">
                        <span class="field-label">In Books</span>
                        <select data-af-map-books>
                            <option value="new">New account</option>
                            <option value="skip">Skip</option>
                            @foreach($accounts as $group)
                                <optgroup label="{{ $group['label'] }}">
                                    @foreach($group['accounts'] as $account)
                                        <option value="{{ $account['id'] }}">{{ $account['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>

                    <label class="tssg-af-map-field" data-af-map-when="new">
                        <span class="field-label">Kind of account</span>
                        <select data-af-map-kind>
                            <option value="">Choose</option>
                            @foreach($kinds as $group)
                                <optgroup label="{{ $group['label'] }}">
                                    @foreach($group['kinds'] as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>

                    @if($scheduleC)
                        <label class="tssg-af-map-field" data-af-map-when="new" data-af-map-line-field>
                            <span class="field-label">Schedule C line</span>
                            <select data-af-map-line>
                                <option value="none">No line</option>
                                @foreach($lines as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="field-hint">Where this account's total is reported at year-end. Confirm it, or change it.</span>
                        </label>
                    @endif

                    <label class="tssg-af-map-field" data-af-map-when="skip">
                        <span class="field-label">Why it is skipped</span>
                        <input type="text" maxlength="255" data-af-map-reason>
                        <span class="field-hint" data-af-map-reason-hint>An account with a balance is skipped only with a reason.</span>
                    </label>

                    <div class="tssg-af-map-done">
                        <button type="button" class="tssg-btn tssg-btn-secondary" data-af-map-done>Done</button>
                        <span class="field-hint tssg-af-map-said" data-af-map-said role="status"></span>
                    </div>
                </div>
            </template>
        @endif

    </div>
@endif

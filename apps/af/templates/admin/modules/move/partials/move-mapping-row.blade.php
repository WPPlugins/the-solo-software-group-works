<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-mapping-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One row of the Chart of accounts card's mapping table
    (books-move-mapping): a QuickBooks account, its balance where it
    has one, and what it is in Books, in a line. An editable row
    carries its answer in hidden inputs for core's move.js to send,
    and Change for books-move.js to open its editor. A row that
    waits says what it waits for, and the input it waits on is marked
    data-move-required. The row keeps the kind and the Schedule C
    line code offered for it, so an editor opened after the row was
    set against an account still starts New account from them.

    The origin input says whose answer the row carries: the person's
    when empty, the assistant's, or proposed while the row stands as
    code set it, which the card then reads as no choice at all. A row
    the person answered is marked touched, so nothing suggests for it
    after the table is drawn again.

    A new account code proposed may have a twin on the chart, the one
    account of its kind on the same Schedule C line: the row says so
    and offers it, and Use sets the row against it as Change would.

    Variables:
      $row      (array) the note QuickBooksAccounts::observe() wrote, with its summary
      $editable (bool)  after Check, when a row can be changed
--}}

<tr class="iedit level-0 {{ $row['need'] !== '' ? 'is-waiting' : '' }}"
    data-af-map-row
    @if(!($row['proposed'] ?? true) && $row['origin'] !== 'assistant') data-af-map-touched="1" @endif
    data-key="{{ $row['key'] }}"
    data-name="{{ $row['name'] }}"
    data-qb-type="{{ $row['type'] }}"
    data-qb-detail="{{ $row['detail'] }}"
    data-kind="{{ $row['kindKey'] }}"
    data-line="{{ $row['line'] }}"
    data-under="{{ $row['under'] }}"
    data-has-balance="{{ $row['balance'] !== '' ? '1' : '0' }}">

    <td class="column-account column-primary">
        {{ $row['name'] }}
        <span class="tssg-af-map-type">{{ $row['type'] }}{{ $row['detail'] !== '' && $row['detail'] !== $row['type'] ? ', ' . $row['detail'] : '' }}</span>
    </td>

    <td class="column-balance tssg-card-aside text-right">{{ $row['balance'] }}</td>

    <td class="column-books tssg-card-wide" data-label="In Books">
        <div class="tssg-af-map-choice">
            @if($editable)
                <input type="hidden" data-move-key="{{ $row['key'] }}" data-move-field="books" value="{{ $row['books'] }}">
                <input type="hidden" data-move-key="{{ $row['key'] }}" data-move-field="kind" value="{{ $row['kindKey'] }}"
                       {{ $row['books'] === 'new' && $row['kindKey'] === '' ? 'data-move-required' : '' }}>
                <input type="hidden" data-move-key="{{ $row['key'] }}" data-move-field="line" value="{{ $row['books'] === 'new' ? ($row['line'] !== '' ? $row['line'] : 'none') : '' }}">
                <input type="hidden" data-move-key="{{ $row['key'] }}" data-move-field="reason" value="{{ $row['reason'] }}"
                       {{ $row['books'] === 'skip' && $row['balance'] !== '' && $row['reason'] === '' ? 'data-move-required' : '' }}>
                <input type="hidden" data-move-key="{{ $row['key'] }}" data-move-field="origin" value="{{ ($row['proposed'] ?? true) ? 'proposed' : ($row['origin'] === 'assistant' ? 'assistant' : '') }}">
            @endif

            <span class="tssg-af-map-summary" data-af-map-summary>{{ $row['summary'] }}</span>

            @if($row['why'] !== '')
                <span class="field-hint" data-af-map-why>{{ $row['why'] }}</span>
            @endif

            @if($editable && ($row['insteadId'] ?? 0) > 0)
                <span class="field-hint tssg-af-map-instead" data-af-map-instead>
                    Books has {{ $row['instead'] }} on that line.
                    <button type="button"
                            class="tssg-link"
                            data-af-map-use="{{ $row['insteadId'] }}"
                            data-af-map-use-name="{{ $row['instead'] }}">Use {{ $row['instead'] }}</button>
                </span>
            @endif

            @if($row['need'] !== '')
                <span class="tssg-af-map-need" data-af-map-need>{{ $row['need'] }}.</span>
            @endif

            @if($editable)
                <button type="button" class="tssg-link" data-af-map-change>Change</button>
                <div class="tssg-af-map-editor" data-af-map-editor hidden></div>
            @endif
        </div>
    </td>
</tr>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-result.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What a pass over a card's file found (MOVE.md, The loop),
    answered by MoveHandler::run() when the pass has read its last
    row and placed by move.js: after Check, what Import will do, the
    questions to answer and the card's own controls; after Import,
    what was done and the card's own result; after either, the row
    report, which a check writes as a run does. The counts are the
    four outcomes, with the rows that wait for the person and the
    rows that could not be read when there are any, each in the
    words of its pass: a check counts what is to import, an import
    what was imported. Under them each matched row stands beside the
    record it matched, so a match is read before it is taken on
    trust, and each thing a row waits for is said once with the rows
    that wait for it, since a count of rows waiting does not tell a
    person what to do. The card's part is a view of its own app,
    reached through @includeIf with the data its class answered.

    Variables:
      $pass      (string) check or bring
      $label     (string) the card's name    $file (string) the file's name
      $counts    (array)  rows: key, label, count
      $warnings  (int)    $questions (array)  $token (string)
      $matched      (int)   rows matched to a record Works had
      $matchesShown (array) the first of them: name (the file's), record (Works')
      $matchesMore  (array) the rest, behind Show all
      $matchesShort (bool)  the pass noted fewer than it matched; the row report has them all
      $waiting      (array) what rows wait for: reason, count, shown (names), more (names)
      $importLabel  (string) what the card's Import button reads
      $gone      (int)    rows imported before whose record was deleted for good since
      $panel     (string) the card's own view, '' for none
      $panelData (array)  what that view is drawn with
      $extras    (array)  views other apps add under this card's result
                          (AbstractApp::moveResultPanels()), after Import
      $list      (string) the card's list key
      $reportUrl (string) the row report's address, '' when the pass wrote none
--}}

<div class="tssg-move-summary tssg-move-summary--{{ $pass }}">
    <p class="tssg-move-summary-lead">
        @if($pass === 'check')
            What importing {{ $file }} will do. Nothing has been saved yet.
        @else
            What importing {{ $file }} did.
        @endif
    </p>

    {{-- The four outcomes are always drawn; a row that waits or was
         not read is drawn hidden at zero, so move.js can show it when
         an answer below moves a row there (data-move-count). --}}
    <ul class="tssg-move-counts">
        @foreach($counts as $count)
            <li class="tssg-move-count tssg-move-count--{{ $count['key'] }} {{ $count['count'] === 0 ? 'is-none' : '' }}"
                data-move-count="{{ $count['key'] }}"
                data-count="{{ $count['count'] }}"
                {{ $count['count'] === 0 && !in_array($count['key'], ['brought', 'already', 'matched', 'left'], true) ? 'hidden' : '' }}>
                <span class="tssg-move-count-figure" data-move-count-figure>{{ number_format_i18n($count['count']) }}</span>
                <span class="tssg-move-count-label">{{ $count['label'] }}</span>
            </li>
        @endforeach
    </ul>

    @if($warnings > 0)
        {{-- A warning is whatever a row that still comes in is owed a
             word about: a value that could not be read and was left
             out, or a card's own note (a customer with no email or
             phone). The count names neither; the report does. --}}
        <p class="field-hint">
            @if($pass === 'check')
                {{ number_format_i18n($warnings) }} {{ $warnings === 1 ? 'row to import carries a note' : 'notes are on rows to import' }}, such as a value that could not be read. The row report says which.
            @else
                {{ number_format_i18n($warnings) }} {{ $warnings === 1 ? 'imported row carries a note' : 'notes are on imported rows' }}, such as a value that could not be read. The row report says which.
            @endif
        </p>
    @endif
</div>

@if($pass === 'check' && $questions !== [])
    @include('admin.modules.move.partials.move-questions', ['questions' => $questions])
@endif

{{-- What rows wait for, said once with the rows that wait for it. A
     row waits for something outside this file, another list to be
     imported first, so there is nothing to answer here: the sentence
     is the thing to do. --}}
@if($waiting !== [])
    <div class="tssg-move-block tssg-move-waits">
        <p class="tssg-move-heading">{{ $pass === 'check' ? 'Waiting for you' : 'Still waiting' }}</p>
        <p class="tssg-move-lead">
            @if($pass === 'check')
                {{ $importLabel }} leaves these rows where they are. Do what each needs, then check this file again.
            @else
                These rows were not imported. Do what each needs, then check this file again and import the rest.
            @endif
        </p>

        @foreach($waiting as $wait)
            <p class="tssg-move-wait-reason"><strong>{{ number_format_i18n($wait['count']) }} {{ $wait['count'] === 1 ? 'row' : 'rows' }}:</strong> {{ $wait['reason'] }}.</p>
            @if($wait['shown'] !== [])
                <ul class="tssg-move-names">
                    @foreach($wait['shown'] as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            @endif
            @if($wait['more'] !== [])
                <details class="tssg-move-more">
                    <summary>Show all {{ number_format_i18n(count($wait['shown']) + count($wait['more'])) }}</summary>
                    <ul class="tssg-move-names">
                        @foreach($wait['more'] as $name)
                            <li>{{ $name }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </div>
@endif

{{-- A row is matched by its name. Which record that is, is said here
     and not left to the count: the name in the file, then the record
     Works holds. --}}
@if($matchesShown !== [])
    <div class="tssg-move-block tssg-move-matches">
        <p class="tssg-move-heading">{{ $pass === 'check' ? 'Matches ones you have' : 'Matched to ones you had' }}</p>
        <p class="tssg-move-lead">
            @if($pass === 'check')
                {{ $matched === 1 ? 'This row is a record' : 'These rows are records' }} Works already holds. {{ $importLabel }} fills what is blank on {{ $matched === 1 ? 'it' : 'each' }} and changes nothing else. If one is not the same record, change its name in the file or in Works, then check again.
            @else
                {{ $matched === 1 ? 'This row was a record' : 'These rows were records' }} Works already held. {{ $matched === 1 ? 'It was' : 'Each was' }} filled where it was blank and changed nowhere else.
            @endif
        </p>

        <ul class="tssg-move-names">
            @foreach($matchesShown as $match)
                <li><strong>{{ $match['name'] ?? '' }}</strong> in the file is <strong>{{ $match['record'] ?? '' }}</strong> in Works</li>
            @endforeach
        </ul>

        @if($matchesMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ number_format_i18n(count($matchesShown) + count($matchesMore)) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($matchesMore as $match)
                        <li><strong>{{ $match['name'] ?? '' }}</strong> in the file is <strong>{{ $match['record'] ?? '' }}</strong> in Works</li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if($matchesShort)
            <p class="field-hint">The row report lists every one of the {{ number_format_i18n($matched) }}.</p>
        @endif
    </div>
@endif

{{-- A record deleted for good does not come back by itself. The
     tick rides the next pass as the run's one option. --}}
@if($pass === 'check' && $gone > 0)
    <label class="tssg-move-again">
        <input type="checkbox" data-move-again>
        <span>Import these again. {{ number_format_i18n($gone) }} {{ $gone === 1 ? 'row was' : 'rows were' }} imported before and deleted since, and {{ $gone === 1 ? 'stays' : 'stay' }} out unless you tick this.</span>
    </label>
@endif

@if($panel !== '')
    @includeIf($panel, $panelData)
@endif

{{-- What another app has to say of what this card imported, each
     a view of that app's own, told the run and the list. --}}
@foreach($extras as $extra)
    @includeIf($extra, ['token' => $token, 'list' => $list])
@endforeach

{{-- The report is written by a check as by a run, so the rows that
     will wait or be left out can be read by name before Import. --}}
@if($reportUrl !== '')
    <p class="tssg-move-report">
        <a href="{!! esc_url($reportUrl) !!}" class="tssg-link">Download the row report</a>
        <span class="field-hint">
            @if($pass === 'check')
                Every row that will be left out or matched, that waits for you or could not be read, with the reason.
            @else
                Every row that was left out, matched or not read, with the reason.
            @endif
        </span>
    </p>
@endif

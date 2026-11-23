<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-checklist.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The move's checklist (MOVE.md, The checklist). First what only
    the person knows, with no tick: nothing in Works can tell whether
    it was done. Then a row for each thing a card brings in, ticked
    from what Works holds and never from a visit, so a row is as true
    a month later as on the day. A disclosure, closed on a phone
    where it sits above the cards; move.js opens it where it sits
    beside them. A row's note, where its card gives one, is the line
    under the label that says why the row is open; move.js repaints
    it with the tick.

    Variables:
      $reminders  (array) sentences
      $checklist  (array) rows: key, label, complete, note
      $checksDone (int)   how many rows are ticked
--}}

<details class="tssg-move-checklist" data-move-checklist>
    <summary>
        <span class="tssg-move-checklist-title">Checklist</span>
        <span class="tssg-move-checklist-count" data-move-checklist-count>{{ $checksDone }} of {{ count($checklist) }}</span>
    </summary>

    @if($reminders !== [])
        <p class="tssg-move-checklist-lead">Before you start</p>
        <ul class="tssg-move-reminders">
            @foreach($reminders as $reminder)
                <li>{{ $reminder }}</li>
            @endforeach
        </ul>
    @endif

    @if($checklist !== [])
        <p class="tssg-move-checklist-lead">In Works</p>
        <ul class="tssg-move-checks">
            @foreach($checklist as $row)
                <li class="tssg-move-check {{ $row['complete'] ? 'is-complete' : '' }}" data-move-check-row="{{ $row['key'] }}">
                    <span class="tssg-move-check-state" aria-hidden="true"></span>
                    <span class="tssg-move-check-text">
                        <span class="tssg-move-check-label">{{ $row['label'] }}</span>
                        <span class="tssg-move-check-note" data-move-check-note @if(($row['note'] ?? '') === '') hidden @endif>{{ $row['note'] ?? '' }}</span>
                    </span>
                    <span class="screen-reader-text">{{ $row['complete'] ? 'Done' : 'Not done yet' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</details>

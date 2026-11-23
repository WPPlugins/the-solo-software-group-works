<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-questions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The questions a check put to the person (MOVE.md, The loop): a
    row that may be a record Works already holds, or may not. Each is
    answered The same person or Add as new on a segmented toggle with
    no save of its own; move.js reads the hidden inputs by
    data-move-key when Import is pressed. Import is held until
    every question has its answer (data-move-required), since a row
    left waiting would make the counts above untrue of the run; and
    each answer moves its row from Waiting for your answer to the
    count it names (data-move-from, data-move-settles), so the
    figures stay what Import will do.

    Variables:
      $questions (array) notes of kind question: key, row, name, text, record, details
--}}

<div class="tssg-move-questions">
    <p class="tssg-move-questions-lead" data-move-questions-lead aria-live="polite">
        {{ count($questions) === 1 ? '1 row needs your answer' : count($questions) . ' rows need your answer' }}
    </p>

    @foreach($questions as $question)
        <div class="tssg-move-question">
            <p class="tssg-move-question-text"><strong>{{ $question['name'] ?? '' }}</strong> {{ $question['text'] ?? '' }}</p>

            @if(!empty($question['details']))
                <dl class="tssg-move-question-details">
                    @foreach($question['details'] as $label => $detail)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $detail }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <div class="segmented-toggle-field">
                <div class="tssg-segmented-toggle"
                     role="radiogroup"
                     aria-label="Is this the same record?"
                     data-toggle-name="same-{{ $question['key'] }}"
                     data-toggle-attr="move-answer">
                    <button type="button" class="tssg-segmented-toggle__option" role="radio" aria-checked="false" data-toggle-value="same">The same person</button>
                    <button type="button" class="tssg-segmented-toggle__option" role="radio" aria-checked="false" data-toggle-value="new">Add as new</button>
                </div>
                <input type="hidden"
                       value=""
                       data-move-answer="same-{{ $question['key'] }}"
                       data-move-key="{{ $question['key'] }}"
                       data-move-field="same"
                       data-move-question
                       data-move-required
                       data-move-from="asked"
                       data-move-settles="same:matched,new:brought">
            </div>
        </div>
    @endforeach
</div>

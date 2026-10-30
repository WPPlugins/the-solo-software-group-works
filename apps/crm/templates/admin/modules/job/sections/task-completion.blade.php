<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/task-completion.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Completion section for the task edit page.

    Variables (TaskEditController):
      $model                  (JobTask)
      $completedByName        (string|null)
      $completedAtFormatted   (string)
      $notifiedAtFormatted    (string)
--}}

<x-tssg.section title="Completion" id="tssg-task-completion">

    @if($model->isCompleted())
        <div class="form-row">
            <div class="form-col">
                <div class="field">
                    <label class="field-label"><strong>Completed</strong></label>
                    <span class="tssg-info-value">{{ $completedAtFormatted }}</span>
                </div>
            </div>
            @if($completedByName)
                <div class="form-col">
                    <div class="field">
                        <label class="field-label"><strong>Completed By</strong></label>
                        <span class="tssg-info-value">{{ $completedByName }}</span>
                    </div>
                </div>
            @endif
        </div>

        @if($model->wasSentToClient())
            <div class="tssg-task-sent-badge">
                <span class="dashicons dashicons-yes-alt"></span>
                Sent to client on {{ $notifiedAtFormatted }}
            </div>
        @endif

        <x-tssg.textarea
            :model="$model"
            name="completed_notes"
            label="Completion Notes"
            placeholder="What was done? Any observations or follow-ups?"
            :rows="6"
        />

    @else
        <div class="tssg-task-incomplete-prompt" id="tssg-task-incomplete-prompt">
            <p class="tssg-task-completion-hint">
                Use the <strong>Mark Complete</strong> button in the sidebar when this task is finished.
                Add notes below before or after completing.
            </p>
        </div>

        <x-tssg.textarea
            :model="$model"
            name="completed_notes"
            label="Completion Notes"
            placeholder="What was done? Any observations or follow-ups?"
            :rows="6"
        />
    @endif

</x-tssg.section>

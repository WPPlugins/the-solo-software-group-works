<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/task-details.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Task detail fields: title, description, due date,
    reminder settings.

    Variables (TaskEditController):
      $model                 (JobTask)
      $job                   (AbstractJob)
      $jobType, $jobTitle    (strings)
      $listUrl               (string)
      $createdAtFormatted    (string)
--}}

<x-tssg.section title="Task Details" id="tssg-task-details">
    <x-slot:titleActions>
        @if($model->isCompleted())
            <span class="tssg-badge tssg-badge-complete">Completed</span>
        @else
            <span class="tssg-badge tssg-badge-pending">Incomplete</span>
        @endif
    </x-slot:titleActions>

    <div class="form-row">
        <div class="form-col">
            <div class="field">
                <label class="field-label"><strong>{{ ucfirst($jobType) }}</strong></label>
                <a href="{!! esc_url($listUrl) !!}" class="tssg-parent-link">
                    {{ $jobTitle }}
                </a>
            </div>
        </div>
        <div class="form-col">
            <div class="field">
                <label class="field-label"><strong>Created</strong></label>
                <span class="tssg-info-value">{{ $createdAtFormatted }}</span>
            </div>
        </div>
    </div>

    <x-tssg.field
        :model="$model"
        name="title"
        label="Title"
        placeholder="What needs to be done?"
    />

    <x-tssg.textarea
        :model="$model"
        name="description"
        label="Description"
        placeholder="Planning notes, context, or instructions"
        :rows="4"
    />

    <div class="form-row">
        <div class="form-col">
            <div class="field">
                <label class="field-label" for="tssg-task-due-date">Due Date</label>
                <input type="date"
                       id="tssg-task-due-date"
                       class="widefat"
                       data-field="due_date"
                       value="{{ $model->due_date ?? '' }}">
            </div>
        </div>
        <div class="form-col">
            <div class="field checkbox-field tssg-task-remind-wrap">
                <label>
                    <input type="checkbox"
                           data-field="remind"
                           {{ ($model->remind ?? false) ? 'checked' : '' }}>
                    Remind before due
                </label>
                <div class="tssg-task-remind-days"
                     style="{{ ($model->remind ?? false) ? '' : 'display:none' }}">
                    <input type="number"
                           class="tssg-task-remind-days-input"
                           data-field="remind_days"
                           value="{{ $model->remind_days ?? '' }}"
                           placeholder="3"
                           min="1"
                           max="365">
                    <span class="tssg-task-remind-label">days</span>
                </div>
            </div>
        </div>
    </div>
</x-tssg.section>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/partials/job-task-row.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Single row in the job-tasks list. Parent controller
    (AbstractJobEditController) provides $taskDueDates as a
    task_id => formatted-string map so this partial does no
    date formatting itself.
--}}

<div class="tssg-line-item {{ $task->isCompleted() ? 'is-completed' : '' }}"
     data-item-id="{{ $task->id ?? '' }}"
     data-sort="{{ $task->sort_order ?? 0 }}">

    <div class="tssg-line-item__header">
        <span class="tssg-line-item__drag dashicons dashicons-menu"
              role="button"
              tabindex="0"
              aria-label="Move task"
              aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
              title="Drag to reorder, or use Alt with the arrow keys"></span>

        <label class="tssg-task-check">
            <input type="checkbox"
                   class="tssg-task-toggle"
                   {{ $task->isCompleted() ? 'checked' : '' }}>
        </label>

        <span class="tssg-line-item__title-preview">
            {{ $task->title ?: 'New Task' }}
        </span>

        @if($task->isCompleted() && $task->notesPreview())
            <span class="tssg-task-notes-preview">
                {{ $task->notesPreview() }}
            </span>
        @endif

        @if(($taskFileCounts[$task->id] ?? 0) > 0)
            <span class="tssg-task-file-count"
                  title="{{ $taskFileCounts[$task->id] }} file(s)">
                <span class="dashicons dashicons-paperclip"></span>
                {{ $taskFileCounts[$task->id] }}
            </span>
        @endif

        @if(!empty($taskDueDates[$task->id] ?? ''))
            <span class="tssg-task-due-badge">
                {{ $taskDueDates[$task->id] }}
            </span>
        @endif

        <button type="button" class="tssg-line-item__toggle" title="Expand/collapse">
            <span class="dashicons dashicons-arrow-down-alt2"></span>
        </button>

        <a href="{!! esc_url(admin_url('admin.php?page=tssg-task-edit&id=' . $task->id)) !!}"
           class="tssg-task-edit-link"
           title="Open task">
            <span class="dashicons dashicons-external"></span>
        </a>

        <button type="button" class="tssg-line-item__delete" title="Remove task">
            <span class="dashicons dashicons-trash"></span>
        </button>
    </div>

    <div class="tssg-line-item__body is-collapsed">

        <div class="field">
            <label class="field-label">Title</label>
            <input type="text"
                   class="widefat autosave-field"
                   data-li-field="title"
                   data-item-id="{{ $task->id ?? '' }}"
                   value="{{ $task->title ?? '' }}"
                   placeholder="What needs to be done?">
        </div>

        <div class="field">
            <label class="field-label">Description</label>
            <textarea class="widefat autosave-field"
                      data-li-field="description"
                      data-item-id="{{ $task->id ?? '' }}"
                      rows="2"
                      placeholder="Optional details">{{ $task->description ?? '' }}</textarea>
        </div>

        <div class="form-row">
            <div class="form-col">
                <div class="field">
                    <label class="field-label">Due Date</label>
                    <input type="date"
                           class="widefat autosave-field"
                           data-li-field="due_date"
                           data-item-id="{{ $task->id ?? '' }}"
                           value="{{ $task->due_date ?? '' }}">
                </div>
            </div>
            <div class="form-col">
                <div class="field checkbox-field tssg-task-remind-wrap">
                    <label>
                        <input type="checkbox"
                               class="autosave-field"
                               data-li-field="remind"
                               data-item-id="{{ $task->id ?? '' }}"
                               {{ ($task->remind ?? false) ? 'checked' : '' }}>
                        Remind before due
                    </label>
                    <div class="tssg-task-remind-days"
                         style="{{ ($task->remind ?? false) ? '' : 'display:none' }}">
                        <input type="number"
                               class="autosave-field tssg-task-remind-days-input"
                               data-li-field="remind_days"
                               data-item-id="{{ $task->id ?? '' }}"
                               value="{{ $task->remind_days ?? '' }}"
                               placeholder="3"
                               min="1"
                               max="365">
                            <span class="tssg-task-remind-label">days</span>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

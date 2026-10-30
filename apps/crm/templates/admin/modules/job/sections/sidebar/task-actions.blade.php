<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/sidebar/task-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Sidebar action buttons and info panel for the task edit
    page.

    Variables (TaskEditController):
      $model               (JobTask)
      $job                 (AbstractJob)
      $jobType, $jobTitle  (strings)
      $client              (AbstractClient|null)
      $listUrl             (string)
      $notifiedAtFormatted (string)
--}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-task-actions"
    :data-attrs="[
        'task-id' => $model->id,
        'job-id'  => $job->id,
    ]">

    {{-- Primary: status --}}
    <div class="tssg-action-tier tssg-action-tier-primary">
        @if(!$model->isCompleted())
            <button type="button"
                    class="tssg-send-btn tssg-btn-teal tssg-task-action-btn"
                    data-action="complete"
                    id="tssg-task-complete-btn">
                <span class="dashicons dashicons-yes-alt"></span>
                Mark Complete
            </button>

            @if($client)
                <div class="tssg-action-item">
                    <button type="button"
                            class="tssg-send-btn tssg-btn-periwinkle tssg-task-action-btn"
                            data-action="complete_and_notify"
                            id="tssg-task-complete-notify-btn">
                        <span class="dashicons dashicons-email-alt"></span>
                        Complete and Send to Client
                    </button>
                    <span class="field-hint">
                        Marks complete and sends the completion notes and attached photos to the client.
                    </span>
                </div>
            @endif
        @else
            @if($client)
                @if(!$model->wasSentToClient())
                    <div class="tssg-action-item">
                        <button type="button"
                                class="tssg-send-btn tssg-btn-periwinkle tssg-task-action-btn"
                                data-action="send_to_client"
                                id="tssg-task-send-btn">
                            <span class="dashicons dashicons-email-alt"></span>
                            Send to Client
                        </button>
                        <span class="field-hint">
                            Sends the completion notes and attached photos to the client.
                        </span>
                    </div>
                @else
                    <div class="tssg-task-sent-info">
                        <span class="dashicons dashicons-yes-alt"></span>
                        Sent on {{ $notifiedAtFormatted }}
                    </div>
                @endif
            @endif

            <button type="button"
                    class="tssg-send-btn tssg-btn-secondary tssg-task-action-btn"
                    data-action="reopen"
                    id="tssg-task-reopen-btn">
                <span class="dashicons dashicons-backup"></span>
                Reopen
            </button>
        @endif
    </div>

    @include('admin.partials.send-feedback', ['id' => 'tssg-task-action-feedback'])

</x-tssg.sidebar-panel>

<x-tssg.sidebar-panel title="Task Info">
    <x-tssg.info-item
        label="{{ ucfirst($jobType) }}"
        :value="$jobTitle"
    />
    @if($model->isCompleted())
        <x-tssg.info-item
            label="Status"
            value="Completed"
            type="badge"
            badge-class="tssg-badge-complete"
        />
    @else
        <x-tssg.info-item
            label="Status"
            value="Incomplete"
            type="badge"
            badge-class="tssg-badge-pending"
        />
    @endif
    @if($model->due_date)
        <x-tssg.info-item
            label="Due Date"
            :value="$model->due_date"
            type="date"
        />
    @endif
    <x-tssg.info-item
        label="Created"
        :value="$model->created_at"
        type="date"
    />
</x-tssg.sidebar-panel>

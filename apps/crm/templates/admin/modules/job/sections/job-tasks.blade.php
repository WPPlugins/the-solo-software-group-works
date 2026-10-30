<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/job-tasks.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.line-item-section
    title="Tasks"
    section-id="tssg-tasks-section"
    ajax-action="tssg_job_task"
    parent-id-name="job_id"
    :parent-id="$model->id"
    child-id-name="task_id"
    new-label="New Task"
    add-label="Task"
    :empty="empty($tasks)"
    :locked="$model->isReadOnly()"
>
    @foreach($tasks as $task)
        @include('admin.modules.job.partials.job-task-row', [
            'task'           => $task,
            'taskFileCounts' => $taskFileCounts,
        ])
    @endforeach
</x-tssg.line-item-section>

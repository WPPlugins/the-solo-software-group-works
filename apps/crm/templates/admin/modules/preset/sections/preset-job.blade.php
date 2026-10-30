<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/sections/preset-job.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section title="Job Fields" id="tssg-preset-section-job"
    hint="Applied when this preset is used on a job. Description lives in Common Fields. Leave type-specific fields blank to skip."
    :collapsible="true"
    :initial-collapsed="!($sectionExpanded['job'] ?? false)">

    {{-- Services are a paid module; without them every preset is a
         project preset and there is no type to choose. --}}
    @if($showServices)
    <x-tssg.segmented-toggle
        :model="$model"
        name="job_type"
        :options="['project' => 'Project', 'service' => 'Service']"
        label="Job type"
        hint="Project presets carry task templates. Service presets carry schedule config." />
    @endif

    {{-- Project-only: tasks template. Toggled by preset.js on job_type change. --}}
    <div id="tssg-preset-project-fields"
         class="tssg-conditional-fields"
         @if(($model->job_type ?? 'project') !== 'project') style="display:none" @endif>

        <x-tssg.line-item-section
            title="Tasks Template"
            section-id="tssg-preset-tasks-section"
            ajax-action="tssg_preset_task"
            parent-id-name="preset_id"
            :parent-id="(int) $model->id"
            child-id-name="task_id"
            new-label="New Task"
            add-label="Task"
            :empty="empty($tasks)"
            hint="These tasks copy to the project's task list on apply. Title and description only."
        >
            @foreach($tasks as $task)
                <x-tssg.line-item-row
                    :item="$task"
                    :show-financials="false"
                    new-label="New Task"
                    placeholder="What needs to be done?" />
            @endforeach
        </x-tssg.line-item-section>
    </div>

    {{-- Service-only fields. Toggled by preset.js on job_type change. --}}
    @if($showServices)
    <div id="tssg-preset-service-fields"
         class="tssg-conditional-fields"
         @if(($model->job_type ?? 'project') !== 'service') style="display:none" @endif>

        <x-tssg.select
            :model="$model"
            name="frequency"
            label="Frequency"
            :options="$frequencyOptions"
            :hint="$showPlanSection ? 'On a service job, the visit schedule. On a service plan, how often the work happens.' : null" />

        <div id="tssg-preset-custom-interval"
             @if(($model->frequency ?? '') !== 'custom') style="display:none" @endif>
            <x-tssg.input-number
                :model="$model"
                name="custom_interval_days"
                label="Custom interval (days)"
                min="1"
                hint="Number of days between each service visit." />
        </div>

        <x-tssg.field
            :model="$model"
            name="service_time"
            label="Service time"
            type="time" />

        <x-tssg.input-number
            :model="$model"
            name="duration_hours"
            label="Duration (hours)"
            step="0.25"
            min="0" />

    </div>
    @endif

</x-tssg.section>

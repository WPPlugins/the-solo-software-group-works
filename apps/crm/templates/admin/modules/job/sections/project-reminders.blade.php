<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/project-reminders.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Manager reminder for projects. Sends the project manager a
    reminder a set number of days before the start and due dates.
    Services drive their reminders from visit rows instead, so
    this section is project-only.

    Variables:
      $model (Project)
--}}

<x-tssg.section title="Reminders">
    <div class="tssg-reminder-group" id="tssg-reminder-group">
        <x-tssg.checkbox
            :model="$model"
            name="remind_admin"
            label="Remind me before key dates"
            hint="Sends a reminder to the project manager before start and due dates"
        />

        <div class="tssg-reminder-days" id="tssg-admin-remind-days"
             style="{{ $model->remind_admin ? '' : 'display:none' }}">
            <x-tssg.field
                :model="$model"
                name="admin_remind_days"
                label="Days before"
                type="number"
                placeholder="3"
            />
        </div>
    </div>
</x-tssg.section>

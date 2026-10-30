<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail-task.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A task's facts in the detail sheet: the job it belongs to, the
    client and the job's lead. The head above already shows when it
    is due and whether it is done. Every value is resolved by
    CalendarService::detail(); a blank one is left out.

    Variables (the detail array, spread):
      $client      (string) the client's name
      $clientUrl   (string) the client's page, '' below the core tier
      $person      (string) the job's lead
      $personLabel (string) 'Lead'
      $task        (array)  jobTitle, jobUrl, description, completed
--}}

<dl class="tssg-calendar-detail__facts">
    @if($task['jobTitle'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Job</dt>
            <dd>
                @if($task['jobUrl'] !== '')
                    <a href="{!! esc_url($task['jobUrl']) !!}" class="tssg-calendar-detail__link">{{ $task['jobTitle'] }}</a>
                @else
                    {{ $task['jobTitle'] }}
                @endif
            </dd>
        </div>
    @endif

    @if($client !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Client</dt>
            <dd>
                @if($clientUrl !== '')
                    <a href="{!! esc_url($clientUrl) !!}" class="tssg-calendar-detail__link">{{ $client }}</a>
                @else
                    {{ $client }}
                @endif
            </dd>
        </div>
    @endif

    @if($person !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>{{ $personLabel }}</dt>
            <dd>{{ $person }}</dd>
        </div>
    @endif
</dl>

@if($task['description'] !== '')
    <section class="tssg-calendar-detail__section">
        <h3 class="tssg-calendar-detail__section-title">About</h3>
        <p class="tssg-calendar-detail__text">{{ $task['description'] }}</p>
    </section>
@endif

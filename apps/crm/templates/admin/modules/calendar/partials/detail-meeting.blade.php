<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail-meeting.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A meeting's facts in the detail sheet: who it is with, who hosts
    it, how long and where, and what it is about. Every value is
    resolved by CalendarService::detail(); a blank one is left out.

    Variables (the detail array, spread):
      $client      (string) the client's name
      $clientUrl   (string) the client's page, '' below the core tier
      $person      (string) the host
      $personLabel (string) 'Host'
      $meeting     (array)  location, description, durationLabel
--}}

<dl class="tssg-calendar-detail__facts">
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

    @if($meeting['durationLabel'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Duration</dt>
            <dd>{{ $meeting['durationLabel'] }}</dd>
        </div>
    @endif

    @if($meeting['location'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Location</dt>
            <dd>{{ $meeting['location'] }}</dd>
        </div>
    @endif
</dl>

@if($meeting['description'] !== '')
    <section class="tssg-calendar-detail__section">
        <h3 class="tssg-calendar-detail__section-title">About</h3>
        <p class="tssg-calendar-detail__text">{{ $meeting['description'] }}</p>
    </section>
@endif

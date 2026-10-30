<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail-project.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A project's facts in the detail sheet: the client and the lead.
    The head above already shows its dates and where it stands.
    Every value is resolved by CalendarService::detail(); a blank one
    is left out.

    Variables (the detail array, spread):
      $client      (string) the client's name
      $clientUrl   (string) the client's page, '' below the core tier
      $person      (string) the lead
      $personLabel (string) 'Lead'
      $project     (array)  description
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

</dl>

@if($project['description'] !== '')
    <section class="tssg-calendar-detail__section">
        <h3 class="tssg-calendar-detail__section-title">About</h3>
        <p class="tssg-calendar-detail__text">{{ $project['description'] }}</p>
    </section>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail-tax_due.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A filing period's facts in the calendar's detail sheet
    (modules/taxes.md 8): the agency, the period, the net due, where
    the period stands, what was filed and paid, and Open filing site,
    which opens the agency's own site in a new tab when it has one.
    The head above shows the due date and links the title to the
    period's page; a period past its date and not paid says so. Every
    value comes from TaxPeriod::calendarDisplay(); a blank one is left
    out.

    Variables (the detail array, spread):
      $url         (string) the period's page, '' below its tier
      $person      (string) who filed the period
      $personLabel (string) 'Filed by'
      $subject     (array)  agency, agencyUrl, period, netDue, stateLabel,
                            dueDate, overdue, settled, paid, paidOn,
                            filedOn, confirmation, portalUrl
--}}

<dl class="tssg-calendar-detail__facts">
    @if($subject['agency'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Agency</dt>
            <dd>
                @if($subject['agencyUrl'] !== '')
                    <a href="{!! esc_url($subject['agencyUrl']) !!}" class="tssg-calendar-detail__link">{{ $subject['agency'] }}</a>
                @else
                    {{ $subject['agency'] }}
                @endif
            </dd>
        </div>
    @endif

    <div class="tssg-calendar-detail__fact">
        <dt>Period</dt>
        <dd>
            @if($url !== '')
                <a href="{!! esc_url($url) !!}" class="tssg-calendar-detail__link">{{ $subject['period'] }}</a>
            @else
                {{ $subject['period'] }}
            @endif
        </dd>
    </div>

    <div class="tssg-calendar-detail__fact">
        <dt>Net due</dt>
        <dd>{{ $subject['netDue'] }}</dd>
    </div>

    <div class="tssg-calendar-detail__fact">
        <dt>Status</dt>
        <dd>{{ $subject['stateLabel'] }}{{ $subject['overdue'] ? ', past due' : '' }}</dd>
    </div>

    @if($subject['filedOn'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Filed on</dt>
            <dd>{{ $subject['filedOn'] }}{{ $subject['confirmation'] !== '' ? ', confirmation ' . $subject['confirmation'] : '' }}</dd>
        </div>
    @endif

    @if($subject['paid'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Paid</dt>
            <dd>{{ $subject['paid'] }}{{ $subject['paidOn'] !== '' ? ' on ' . $subject['paidOn'] : '' }}</dd>
        </div>
    @endif

    @if($person !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>{{ $personLabel }}</dt>
            <dd>{{ $person }}</dd>
        </div>
    @endif
</dl>

@if($subject['portalUrl'] !== '' && !$subject['settled'])
    <section class="tssg-calendar-detail__section">
        <a href="{!! esc_url($subject['portalUrl']) !!}" class="tssg-btn tssg-btn-secondary" target="_blank" rel="noopener">Open filing site</a>
        <p class="tssg-calendar-detail__text">Opens the agency's own site in a new tab. Books files nothing: file there, then mark the period filed here.</p>
    </section>
@endif

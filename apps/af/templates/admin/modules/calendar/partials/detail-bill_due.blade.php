<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/calendar/partials/detail-bill_due.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A bill's facts in the calendar's detail sheet (modules/expenses.md
    8): the vendor, the reference, what is owed against the total, the
    status and who entered it. The head above already shows the due
    date; a bill past it with a balance says so. Every value comes from
    Bill::calendarDisplay(); a blank one is left out.

    Variables (the detail array, spread):
      $url         (string) the bill's page, '' below the core tier
      $person      (string) who entered the bill
      $personLabel (string) 'Entered by'
      $subject     (array)  reference, vendor, vendorUrl, total, balance,
                            statusLabel, dueDate, overdue, memo
--}}

<dl class="tssg-calendar-detail__facts">
    @if($subject['vendor'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Vendor</dt>
            <dd>
                @if($subject['vendorUrl'] !== '')
                    <a href="{!! esc_url($subject['vendorUrl']) !!}" class="tssg-calendar-detail__link">{{ $subject['vendor'] }}</a>
                @else
                    {{ $subject['vendor'] }}
                @endif
            </dd>
        </div>
    @endif

    <div class="tssg-calendar-detail__fact">
        <dt>Bill</dt>
        <dd>
            @if($url !== '')
                <a href="{!! esc_url($url) !!}" class="tssg-calendar-detail__link">{{ $subject['reference'] }}</a>
            @else
                {{ $subject['reference'] }}
            @endif
        </dd>
    </div>

    <div class="tssg-calendar-detail__fact">
        <dt>Owed</dt>
        <dd>{{ $subject['balance'] }}{{ $subject['balance'] !== $subject['total'] ? ' of ' . $subject['total'] : '' }}</dd>
    </div>

    @if($subject['statusLabel'] !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>Status</dt>
            <dd>{{ $subject['statusLabel'] }}{{ $subject['overdue'] ? ', past due' : '' }}</dd>
        </div>
    @endif

    @if($person !== '')
        <div class="tssg-calendar-detail__fact">
            <dt>{{ $personLabel }}</dt>
            <dd>{{ $person }}</dd>
        </div>
    @endif
</dl>

@if($subject['memo'] !== '')
    <section class="tssg-calendar-detail__section">
        <h3 class="tssg-calendar-detail__section-title">Memo</h3>
        <p class="tssg-calendar-detail__text">{{ $subject['memo'] }}</p>
    </section>
@endif

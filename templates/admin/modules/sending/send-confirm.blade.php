<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/sending/send-confirm.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The confirm (MAIL.md, Part 25): what each channel reaches of the
    people picked, the other channel offered in one press to whoever
    has no address on the one picked (never to an opt-out, decision
    108), who is left out and why, with Both whoever gets only one
    and why, the notes, then Send or a time, the sheet's foot
    (x-tssg.modal-footer, decision 163). The people are fixed under
    the token as drawn here (decision 109).

    The time is the email modal's own control, in its classes: a day
    and a time, tomorrow at 08:00 to start, five-minute steps.

    Variables from SendFlow::confirm():
      $lines        (array) "Email reaches 38 of 42"
      $offerLine    (string) '' for no offer
      $offerNames   (string) the people the offer names
      $offerButton  (string) the offer's press
      $left         (array) name, why
      $leftMore     (int) how many more are left out than are listed
      $missed       (array) name, why: with Both, whoever one channel misses
      $missedMore   (int) how many more than are listed
      $notes        (array) the kind's notes
      $nobody       (bool) nobody would get anything
      $canSchedule  (bool) a time is offered
      $day, $time, $today  the time control's start and floor
--}}

<div class="tssg-send-confirm" data-send-confirm>

    <ul class="tssg-send-confirm__lines">
        @foreach($lines as $line)
            <li>{{ $line }}</li>
        @endforeach
    </ul>

    @if($offerLine !== '')
        <div class="tssg-send-confirm__offer" data-send-offer>
            <p class="tssg-send-confirm__offer-line">{{ $offerLine }}</p>
            <p class="tssg-send-confirm__names">{{ $offerNames }}</p>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-send-switch>{{ $offerButton }}</button>
            </div>
            <p class="tssg-btn-row-hint">Nothing is sent to them unless this is pressed.</p>
        </div>
    @endif

    <h3 class="tssg-send-confirm__title">Left out, and why</h3>
    @if($left === [])
        <p class="tssg-send-confirm__none">Nobody.</p>
    @else
        <ul class="tssg-send-confirm__left">
            @foreach($left as $person)
                <li>
                    <span class="tssg-send-confirm__name">{{ $person['name'] }}</span>
                    <span class="tssg-send-confirm__why">{{ $person['why'] }}</span>
                </li>
            @endforeach
        </ul>
        @if($leftMore > 0)
            <p class="tssg-send-confirm__more">And {{ $leftMore }} more.</p>
        @endif
    @endif

    @if($missed !== [])
        <h3 class="tssg-send-confirm__title">Gets one of the two, and why</h3>
        <ul class="tssg-send-confirm__left">
            @foreach($missed as $person)
                <li>
                    <span class="tssg-send-confirm__name">{{ $person['name'] }}</span>
                    <span class="tssg-send-confirm__why">{{ $person['why'] }}</span>
                </li>
            @endforeach
        </ul>
        @if($missedMore > 0)
            <p class="tssg-send-confirm__more">And {{ $missedMore }} more.</p>
        @endif
    @endif

    @if($notes !== [])
        <ul class="tssg-send-confirm__notes">
            @foreach($notes as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
    @endif

    @if(!$nobody && $canSchedule)
        <div class="tssg-mail-compose__schedule" data-send-schedule hidden>
            <p class="tssg-mail-compose__schedule-title">Send it later</p>
            <div class="tssg-mail-compose__when">
                <div class="field">
                    <label for="tssg-send-day" class="field-label"><strong>Day</strong></label>
                    <input type="date" id="tssg-send-day" value="{{ $day }}" min="{{ $today }}" data-send-day>
                </div>
                <div class="field">
                    <label for="tssg-send-time" class="field-label"><strong>Time</strong></label>
                    <input type="time" id="tssg-send-time" value="{{ $time }}" step="300" data-send-time>
                </div>
            </div>
            <p class="tssg-mail-compose__schedule-hint">It goes to these people at that time. Anyone who opts out before then is still left out.</p>
        </div>
    @endif

    @if($nobody)
        <p class="tssg-send-confirm__none">Nobody picked can get this. Close it, or go back and pick again.</p>
    @else
        {{-- The sheet's foot: Send and Schedule, and while a time is
             picked Schedule and Cancel in their place --}}
        <x-tssg.modal-footer data-send-foot>
            <x-tssg.modal-button tone="primary" data-send-go>Send</x-tssg.modal-button>
            @if($canSchedule)
                <x-tssg.modal-button data-send-schedule-open>Schedule</x-tssg.modal-button>
                <x-tssg.modal-button tone="primary" data-send-schedule-go hidden>Schedule</x-tssg.modal-button>
                <x-tssg.modal-button data-send-schedule-cancel hidden>Cancel</x-tssg.modal-button>
            @endif
            <x-slot:line>
                <p class="tssg-send-error" data-send-error role="alert" hidden></p>
            </x-slot:line>
        </x-tssg.modal-footer>
    @endif
</div>

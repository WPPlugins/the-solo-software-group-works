<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/mail-checkup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered by TSSG\Works\Components\MailCheckup (MAIL.md, Part 8,
    The checkup).

    As a line ($line): one warning in the shared notice shell, drawn
    while a row of the last run needs fixing, for a Works Admin.

    As its summary ($summary): partials.mail-checkup-summary, which
    mail-checkup.js draws again after a run of the list under it.

    Whole: the rows (partials.mail-checkup-rows) in a body that
    mail-checkup.js draws again after a run, when they were read
    (left to the summary where one stands over the list), the
    sentence a failed run is answered with, and Check again.
    data-mail-checkup-run asks the script to run it once the list is
    shown, where there is no last run to draw.

    Variables from the component:
      $line       (bool)        the one-line warning
      $summary    (bool)        the summary alone
      $summarised (bool)        the list sits under a summary
      $run        (array|null)  the last run, Checkup::last()
      $failing    (int)         its rows that need fixing
      $tally      (array)       Checkup::summary() of the run, for the summary
      $url        (string)      the whole list, under Settings > Mail
      $visible    (bool)        whether the line is drawn
--}}

@if($line)
    @if($visible)
        <div class="tssg-notice tssg-notice-warning tssg-mail-checkup-line">
            <p>
                {{ $failing === 1 ? 'One thing stands' : $failing . ' things stand' }}
                between your emails and the inbox.
                <a href="{!! esc_url($url) !!}">See the checkup</a>
            </p>
        </div>
    @endif
@elseif($summary)
    <div class="tssg-mail-checkup-summary" data-mail-checkup-summary>
        @include('admin.modules.mail.partials.mail-checkup-summary', $tally)
    </div>
@else
    <div class="tssg-mail-checkup"
         data-mail-checkup
         @if($run === null) data-mail-checkup-run @endif>

        <div data-mail-checkup-body>
            @include('admin.modules.mail.partials.mail-checkup-rows', ['run' => $run])
        </div>

        @unless($summarised)
            <p class="tssg-mail-checkup-at" data-mail-checkup-at @if($run === null) hidden @endif>{{ $run['checked'] ?? '' }}</p>
        @endunless

        <p class="field-message field-message--error tssg-mail-message"
           role="alert"
           data-mail-checkup-error
           hidden></p>

        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-mail-checkup-again>Check again</button>
        </div>
        <p class="tssg-btn-row-hint">A change to your domain's records can take an hour to show here.</p>
    </div>
@endif

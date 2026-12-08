<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-checkup-summary.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The checkup in a few words (Mail\Checkup::summary()), over a list
    folded under it: the header of Settings > Mail's Checkup section,
    so the folded section still says how mail stands. Drawn with the
    page by x-tssg.mail-checkup and again by MailCheckupHandler after
    a run.

    The bar is a segment a row in its state's colour, passed first:
    a glance, which the lines under it say in words for a reader who
    does not see it. No percentage, since the rows do not weigh the
    same. With no run the bar is one empty segment.

    Variables:
      $segments (list)   each row's state, in the bar's order
      $passed   (string) how many passed: "4 of 6 passed"
      $others   (list)   state and words of each kind of row that did not, worst first
      $checked  (string) when the run was read, '' with none
--}}

<div class="tssg-mail-health" aria-hidden="true">
    @forelse($segments as $state)
        <span class="tssg-mail-health-part is-{{ $state }}"></span>
    @empty
        <span class="tssg-mail-health-part"></span>
    @endforelse
</div>

<p class="tssg-mail-health-passed" data-mail-checkup-passed>{{ $passed }}</p>

@if($others !== [])
    <p class="tssg-mail-health-others">
        @foreach($others as $other)
            <span class="is-{{ $other['state'] }}">{{ $other['words'] }}</span>
        @endforeach
    </p>
@endif

@if($checked !== '')
    <p class="tssg-mail-health-at">{{ $checked }}</p>
@endif

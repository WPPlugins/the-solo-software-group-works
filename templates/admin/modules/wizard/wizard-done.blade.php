<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-done.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 8: done. Entering this panel fires the finish action,
    which stamps SETUP_COMPLETED and returns fresh checklist
    rows; wizard.js repaints these rows by data-check-key so
    the summary reflects everything saved during the run. The
    rows are the same SetupChecklist::rows() the dashboard
    card renders, so the two never disagree.

    Variables:
      $checkRows    (array)  SetupChecklist::rows()
      $dashboardUrl (string)
      $clientsUrl   (string)
      $notifiersUrl (string)
      $moveUrl      (string)  the Move from QuickBooks page, '' when no app brings a list in
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">
        <span class="w-copy-self">{{ __("You're set up", 'the-solo-software-group-works') }}</span>
        <span class="w-copy-other">{{ __('Setup complete', 'the-solo-software-group-works') }}</span>
    </h2>
    <p class="tssg-wizard-step-lead">
        {{ __('Here is where things stand. Anything skipped waits on the dashboard checklist.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        <ul class="tssg-wizard-summary" data-wizard-summary>
            @foreach($checkRows as $row)
                {{-- A row's label names what done looks like ("Stripe
                     connected"), and its dot says whether it is. The
                     dot's words are for a reader who does not see it;
                     wizard.js repaints them with the dot. --}}
                <li class="tssg-wizard-summary-row {{ $row['complete'] ? 'is-complete' : 'is-skipped' }}"
                    data-check-key="{{ $row['key'] }}">
                    <span class="tssg-wizard-summary-state" aria-hidden="true"></span>
                    <span class="tssg-wizard-summary-label">{{ $row['label'] }}</span>
                    <span class="screen-reader-text" data-wizard-summary-words>{{ $row['complete'] ? __('Done', 'the-solo-software-group-works') : __('Not done yet', 'the-solo-software-group-works') }}</span>
                    <a class="tssg-link tssg-wizard-summary-link"
                       href="{!! esc_url($row['url']) !!}">
                        {{ __('Set up', 'the-solo-software-group-works') }}
                    </a>
                </li>
            @endforeach
        </ul>

        <p class="description w-copy-other tssg-wizard-handoff">
            {{ __('When the owner signs in, the dashboard checklist greets them with whatever is left.', 'the-solo-software-group-works') }}
        </p>
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Where to start', 'the-solo-software-group-works') }}</h3>
        <ul class="tssg-wizard-start-links">
            <li>
                <a class="tssg-link" href="{!! esc_url($clientsUrl) !!}">{{ __('Add your first client', 'the-solo-software-group-works') }}</a>
                <span class="description">{{ __('Everything else, from proposals to invoices, hangs off a client.', 'the-solo-software-group-works') }}</span>
            </li>
            <li>
                <a class="tssg-link" href="{!! esc_url($notifiersUrl) !!}">{{ __('Review your notifiers', 'the-solo-software-group-works') }}</a>
                <span class="description">{{ __('Stock messages are ready to send; adjust wording to match your voice.', 'the-solo-software-group-works') }}</span>
            </li>
            @if($moveUrl !== '')
                <li>
                    <a class="tssg-link" href="{!! esc_url($moveUrl) !!}">{{ __('Move from QuickBooks', 'the-solo-software-group-works') }}</a>
                    <span class="description">{{ __('Bring your customers, your items and what is still owed over. Drop your exports in any order; each list is checked before it comes in, and nothing is added twice.', 'the-solo-software-group-works') }}</span>
                </li>
            @endif
        </ul>
    </div>

    <footer class="tssg-wizard-footer">
        <span class="tssg-wizard-footer-spacer"></span>
        <a class="tssg-btn tssg-btn-primary"
           href="{!! esc_url($dashboardUrl) !!}">
            {{ __('Open dashboard', 'the-solo-software-group-works') }}
        </a>
    </footer>

</div>

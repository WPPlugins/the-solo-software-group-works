<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Mail setup's body (MAIL.md, Part 5), on core's wizard shell: one
    render, one step visible at a time, driven by core's wizard.js.
    The root names Mail's own progress action and no skip: the
    masthead's way out is a link back to the page setup was opened
    from, the install wizard or the dashboard, else Settings > Mail
    ($wizardExitUrl; MAIL.md, decision 64), since leaving records
    nothing. It carries no data-finish either, because the last step
    has its own Finish. On screen the page is Set up automatic email
    (decision 58); the code keeps Mail setup.

    Every chip on the rail is a button, the last one included, and
    a step opened with nothing to show for it yet says what it
    waits for and leads there.

    mail-setup.js does the rest: it tries the servers for an address
    one request each, redraws the part of a step a press changed
    (data-mail-body, by the name the handler answers it under), and
    holds the Mailbox step's Next until a mailbox is connected.

    Variables from MailSetupController::render():
      $steps      (array)  step key => the rail's label
      $resumeStep (string) step key to open on
      $team       (array|null) Your team's, where the step is walked
    Step-specific variables are documented on each panel.
--}}

@extends('admin.layouts.wizard-layout')

@section('wizard-body')

    <div class="tssg-wizard tssg-mail-setup"
         data-wizard
         data-mail-setup
         data-action-progress="tssg_mail_setup_progress"
         data-resume-step="{{ $resumeStep }}">

        <ol class="tssg-wizard-progress">
            @foreach($steps as $stepKey => $stepLabel)
                <li class="tssg-wizard-progress-item {{ $stepKey === $resumeStep ? 'is-current' : '' }}"
                    data-progress-step="{{ $stepKey }}">
                    <button type="button"
                            class="tssg-wizard-progress-chip"
                            data-wizard-go>
                        <span class="tssg-wizard-progress-dot"></span>
                        <span class="tssg-wizard-progress-label">{{ $stepLabel }}</span>
                    </button>
                </li>
            @endforeach
        </ol>

        <div class="tssg-wizard-progress-track" aria-hidden="true">
            <span class="tssg-wizard-progress-track-fill"></span>
        </div>

        <section class="tssg-wizard-step"
                 data-step-key="where"
                 @if($resumeStep !== 'where') style="display:none" @endif>
            @include('admin.modules.mail.mail-setup-where')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="addresses"
                 @if($resumeStep !== 'addresses') style="display:none" @endif>
            @include('admin.modules.mail.mail-setup-addresses')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="test"
                 @if($resumeStep !== 'test') style="display:none" @endif>
            @include('admin.modules.mail.mail-setup-test')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="checkup"
                 @if($resumeStep !== 'checkup') style="display:none" @endif>
            @include('admin.modules.mail.mail-setup-checkup')
        </section>

        {{-- Your team, the paid edition's step, drawn where MailSetup::steps() walks it. --}}
        @if($team !== null)
            <section class="tssg-wizard-step"
                     data-step-key="team"
                     @if($resumeStep !== 'team') style="display:none" @endif>
                @includeIf('admin.modules.mail.mail-setup-team')
            </section>
        @endif

        <section class="tssg-wizard-step"
                 data-step-key="done"
                 @if($resumeStep !== 'done') style="display:none" @endif>
            @include('admin.modules.mail.mail-setup-done')
        </section>

    </div>

@endsection

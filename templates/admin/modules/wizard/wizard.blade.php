<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Install wizard body. One render, one step visible at a
    time: wizard.js drives the panels, the progress rail, and
    the flow actions; every field inside the panels autosaves
    through the standard settings paths on its own.

    The progress rail is a grid of labeled step chips over
    a completion track wizard.js fills to the current
    position; every chip is a button that jumps straight to
    its step. Done renders as a plain chip: completion only
    stamps through the Next path.

    Audience copy swaps ride the root's is-audience-other
    class: .w-copy-self and .w-copy-other spans pair up
    throughout the steps and CSS shows the matching one.

    data-finish="auto" is this wizard's own: reaching Done stamps
    setup complete. A wizard whose last step asks first, as an
    app's may, leaves it off (wizard.js).

    Variables from InstallWizardController::render():
      $steps      (array)  step key => label, composed
      $resumeStep (string) step key to open on
      $audience   (string) 'self' | 'other'
    Step-specific variables are documented on each panel.
--}}

@extends('admin.layouts.wizard-layout')

@section('wizard-body')

    <div class="tssg-wizard {{ $audience === 'other' ? 'is-audience-other' : '' }}"
         data-wizard
         data-finish="auto"
         data-resume-step="{{ $resumeStep }}"
         data-audience="{{ $audience }}">

        <ol class="tssg-wizard-progress">
            @foreach($steps as $stepKey => $stepLabel)
                <li class="tssg-wizard-progress-item {{ $stepKey === $resumeStep ? 'is-current' : '' }}"
                    data-progress-step="{{ $stepKey }}">
                    @if($stepKey === 'done')
                        <span class="tssg-wizard-progress-chip">
                            <span class="tssg-wizard-progress-dot"></span>
                            <span class="tssg-wizard-progress-label">{{ $stepLabel }}</span>
                        </span>
                    @else
                        <button type="button"
                                class="tssg-wizard-progress-chip"
                                data-wizard-go>
                            <span class="tssg-wizard-progress-dot"></span>
                            <span class="tssg-wizard-progress-label">{{ $stepLabel }}</span>
                        </button>
                    @endif
                </li>
            @endforeach
        </ol>

        <div class="tssg-wizard-progress-track" aria-hidden="true">
            <span class="tssg-wizard-progress-track-fill"></span>
        </div>

        <section class="tssg-wizard-step"
                 data-step-key="welcome"
                 @if($resumeStep !== 'welcome') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-welcome')
        </section>

        @if(isset($steps['license']))
            <section class="tssg-wizard-step"
                     data-step-key="license"
                     @if($resumeStep !== 'license') style="display:none" @endif>
                @includeIf('admin.modules.wizard.wizard-license')
            </section>
        @endif

        <section class="tssg-wizard-step"
                 data-step-key="business"
                 @if($resumeStep !== 'business') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-business')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="apps"
                 @if($resumeStep !== 'apps') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-apps')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="profile"
                 @if($resumeStep !== 'profile') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-profile')
            @include('admin.modules.wizard.wizard-owner')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="connections"
                 @if($resumeStep !== 'connections') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-connections')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="cron"
                 @if($resumeStep !== 'cron') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-cron')
        </section>

        @if(isset($steps['team']))
            <section class="tssg-wizard-step"
                     data-step-key="team"
                     @if($resumeStep !== 'team') style="display:none" @endif>
                @includeIf('admin.modules.wizard.wizard-team')
            </section>
        @endif

        <section class="tssg-wizard-step"
                 data-step-key="done"
                 @if($resumeStep !== 'done') style="display:none" @endif>
            @include('admin.modules.wizard.wizard-done')
        </section>

    </div>

@endsection

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Books setup wizard's body (modules/setup.md 4), on core's
    wizard shell: one render, one step visible at a time, driven by
    core's wizard.js. The root names Books' own progress action and
    core's decline as the masthead's way out (Not now); it carries
    no data-finish, because the last step asks before it finishes
    and posts its own request.

    Every chip on the rail is a button, the last one included:
    Finish now opens the last step early, and reaching it stamps
    nothing. Each step is a partial of its own, reached through
    @includeIf so the frame stands before a step is written.

    After Finish the page opens in review (is-review): every step
    reads as what was answered, and the masthead offers no skip.

    Variables from BooksSetupController::render():
      $steps      (array)  step key => the rail's label
      $resumeStep (string) step key to open on
      $appSlug    (string) Books' slug, sent with Not now
      $isLive     (bool)   Books is set up, so the page is a review
      $quickbooks (bool)   the Welcome step's switch, which one hint reads
      $chartReady (bool)   the chart exists, so an account can be added to it
      $subtypesJson, $typeLabelsJson, $typeNounsJson: the quick-add modal's maps
    Step-specific variables are documented on each panel.
--}}

@extends('admin.layouts.wizard-layout')

@section('wizard-body')

    <div class="tssg-wizard tssg-books-setup {{ $isLive ? 'is-review' : '' }} {{ $quickbooks ? 'is-from-quickbooks' : '' }}"
         data-wizard
         data-app="{{ $appSlug }}"
         data-action-progress="tssg_af_setup_progress"
         data-action-skip="tssg_app_setup_decline"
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
                 data-step-key="welcome"
                 @if($resumeStep !== 'welcome') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-welcome')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="business"
                 @if($resumeStep !== 'business') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-business')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="chart"
                 @if($resumeStep !== 'chart') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-chart')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="accounts"
                 @if($resumeStep !== 'accounts') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-accounts')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="taxes"
                 @if($resumeStep !== 'taxes') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-taxes')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="opening"
                 @if($resumeStep !== 'opening') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-opening')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="income"
                 @if($resumeStep !== 'income') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-income')
        </section>

        <section class="tssg-wizard-step"
                 data-step-key="done"
                 @if($resumeStep !== 'done') style="display:none" @endif>
            @includeIf('admin.modules.setup.books-setup-done')
        </section>

    </div>

    {{-- The ledger's quick-add modal, once for the page: the Chart
         step's Add an account and the Income step's New income
         account both open it (ledger.js). --}}
    @if($chartReady)
        @include('admin.modules.ledger.partials.account-quick-add-modal')
    @endif

@endsection

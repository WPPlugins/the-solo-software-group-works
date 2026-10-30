<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/wizard-layout.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Focused install wizard shell. Deliberately not the CRM
    admin layout: no nav header, AI widget, or notice region,
    so the wizard reads as one task.

    The masthead is two tiers echoing the CRM header: a
    utility bar with the brand mark left and Skip setup
    right, then the centered title and hint. In
    distraction-free mode no-toolbar.css insets the brand
    past the fixed menu handle, same as the CRM header.

    The crop modal and the upload clone templates ship here
    because the Business and Profile steps upload the logo and
    photo through the shared upload plus crop components;
    file-upload.js paints every settings preview by cloning
    those templates, so a page carrying the field without them
    blanks the zone on upload. The confirm modal backs the
    license panel's deactivate flow on a re-run.

    Variables from InstallWizardController::render():
      $brandUrl   (string) plugin brand mark image URL
      $uploadHint (string) size and format hint for empty zones
--}}

<div class="wrap tssg-wrap tssg-wizard-wrap">

    <div class="tssg-wizard-shell">

        <header class="tssg-wizard-masthead">

            <div class="tssg-wizard-masthead-bar">
                <div class="tssg-wizard-brandmark">
                    <img class="tssg-wizard-brand"
                         src="{!! esc_url($brandUrl) !!}"
                         alt="{{ $productName }}" />
                </div>

                <button type="button"
                        class="tssg-wizard-skip-all"
                        data-wizard-skip-all>
                    {{ __('Skip setup', 'the-solo-software-group-works') }}
                </button>
            </div>

            <div class="tssg-wizard-masthead-text">
                <h1 class="tssg-wizard-title">{{ sprintf(__('Set up %s', 'the-solo-software-group-works'), $productName) }}</h1>
                <p class="tssg-wizard-subtitle">{{ __('A few minutes now, everything adjustable later in Settings.', 'the-solo-software-group-works') }}</p>
            </div>

        </header>

        @yield('wizard-body')

    </div>

</div>

<x-tssg.confirm-modal />

{{-- Managed AI disclosure, in a partial the free build strips. --}}
@includeIf('admin.modules.wizard.wizard-ai-consent')

@include('admin.partials.image-crop-modal')

@include('admin.partials.settings-upload-templates')

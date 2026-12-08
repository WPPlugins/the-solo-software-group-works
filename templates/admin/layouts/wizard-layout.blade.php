<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/wizard-layout.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Focused wizard shell: core's install wizard, and an app's own
    setup wizard drawn on the same frame (INSTALL_WIZARD.md, The
    shell). Deliberately not the CRM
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
    blanks the zone on upload. A wizard with no upload field
    leaves $wizardUploads unset and carries neither. The confirm
    modal backs the license panel's deactivate flow on a re-run.

    Variables from the wizard's controller:
      $brandUrl        (string) plugin brand mark image URL
      $productName     (string) the brand mark's alt text
      $uploadHint      (string) size and format hint for empty zones
      $wizardTitle     (string) the masthead's title; "Set up <product>" when unset
      $wizardSubtitle  (string) the line under it; the install wizard's when unset
      $wizardSkipLabel (string) the masthead's way out; "Skip setup" when unset, no button when ''
      $wizardExitUrl   (string) where the way out leads, for a wizard that records nothing on
                                leaving: it is then a link, in the same place and the same dress
      $wizardUploads   (bool)   the page has an upload field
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

                {{-- A wizard with nothing left to skip (an app's, opened
                     again after its Finish) passes an empty label. One
                     whose way out writes nothing passes where it leads. --}}
                @if(($wizardExitUrl ?? '') !== '')
                    <a class="tssg-wizard-skip-all" href="{!! esc_url($wizardExitUrl) !!}">{{ $wizardSkipLabel ?? '' }}</a>
                @elseif(($wizardSkipLabel ?? null) !== '')
                    <button type="button"
                            class="tssg-wizard-skip-all"
                            data-wizard-skip-all>
                        {{ $wizardSkipLabel ?? __('Skip setup', 'the-solo-software-group-works') }}
                    </button>
                @endif
            </div>

            <div class="tssg-wizard-masthead-text">
                <h1 class="tssg-wizard-title">{{ $wizardTitle ?? sprintf(__('Set up %s', 'the-solo-software-group-works'), $productName) }}</h1>
                <p class="tssg-wizard-subtitle">{{ $wizardSubtitle ?? __('A few minutes now, everything adjustable later in Settings.', 'the-solo-software-group-works') }}</p>
            </div>

        </header>

        @yield('wizard-body')

    </div>

</div>

<x-tssg.confirm-modal />

{{-- Managed AI disclosure, in a partial the free build strips. --}}
@includeIf('admin.modules.wizard.wizard-ai-consent')

@if(!empty($wizardUploads))
    @include('admin.partials.image-crop-modal')

    @include('admin.partials.settings-upload-templates')
@endif

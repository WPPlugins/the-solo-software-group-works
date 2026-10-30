<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-welcome.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 1: audience toggle (label suppressed), the one
    required Essentials field, and the auto-run environment
    check. Company name autosaves
    like every settings field; wizard.js gates Next on it being
    non-empty and commits the site-title prefill.

    Variables:
      $audience       (string) 'self' | 'other'
      $companyName    (string) stored value or site-title prefill
      $companyPrefill (bool)   rendered value is an uncommitted prefill
      $envChecks      (array)  SetupEnvironment::checks() rows
      $envAllPass     (bool)
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">{{ __('Welcome', 'the-solo-software-group-works') }}</h2>

    <div class="tssg-wizard-audience">
        <x-tssg.segmented-toggle
            :model="(object) ['wizard_audience' => $audience]"
            name="wizard_audience"
            label=""
            :options="[
                'self'  => __('I run this business', 'the-solo-software-group-works'),
                'other' => __('I\'m setting this up for someone else', 'the-solo-software-group-works'),
            ]"
            :allow-clear="false"
            input-attr="wizard-field"
        />
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">{{ __('Essentials', 'the-solo-software-group-works') }}</h3>

        <table class="form-table" role="presentation">
            <tbody>
                <x-tssg.setting-input
                    name="settings[company_name]"
                    :label="__('Company Name', 'the-solo-software-group-works')"
                    :value="$companyName"
                    :required="true"
                    autosaveKey="company_name"
                    data-prefill="{{ $companyPrefill ? '1' : '0' }}"
                    :description="__('Appears on documents, public links, and emails your clients see.', 'the-solo-software-group-works')"
                />
            </tbody>
        </table>
    </div>

    <div class="tssg-wizard-card tssg-wizard-env {{ $envAllPass ? 'is-all-pass' : '' }}"
         data-wizard-env>

        <h3 class="tssg-wizard-card-title">{{ __('Environment check', 'the-solo-software-group-works') }}</h3>

        <p class="tssg-wizard-env-allpass">
            {{ __('Everything looks good. This server is ready.', 'the-solo-software-group-works') }}
        </p>

        <ul class="tssg-wizard-env-rows">
            @foreach($envChecks as $check)
                <li class="tssg-wizard-env-row {{ $check['pass'] ? 'is-pass' : 'is-fail' }}"
                    data-check-id="{{ $check['id'] }}">
                    <span class="tssg-wizard-env-state"></span>
                    <span class="tssg-wizard-env-label">{{ $check['label'] }}</span>
                    <span class="tssg-wizard-env-hint">{{ $check['hint'] }}</span>
                    @if($check['action'] === 'permalinks')
                        <button type="button"
                                class="tssg-btn tssg-btn-secondary tssg-wizard-env-fix"
                                data-wizard-permalinks>
                            {{ __('Enable pretty permalinks', 'the-solo-software-group-works') }}
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>

        <p class="tssg-wizard-env-actions">
            <button type="button"
                    class="tssg-btn tssg-btn-secondary"
                    data-wizard-env-recheck>
                {{ __('Re-check', 'the-solo-software-group-works') }}
            </button>
            <span class="tssg-action-flash" data-wizard-env-status></span>
        </p>
    </div>

    <footer class="tssg-wizard-footer">
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next
                data-wizard-require="company_name">
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>

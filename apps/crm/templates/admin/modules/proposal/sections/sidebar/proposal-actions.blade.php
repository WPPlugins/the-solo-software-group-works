<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/sidebar/proposal-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Actions panel, tiered:

    Tier 1 (primary)  Preview (stable) and Send / Resend, which sits
                      in the #tssg-region-send-action region because
                      its gating follows state that changes without a
                      reload. Mark as Sent and Mark as Declined sit
                      there beside it; the decline modal's shell is
                      under the panel, outside the region.
    Tier 2 (module)   Change order, duplicate, convert, create job.
                      All need a status only reachable through a
                      reload or a redirect, so none of them refresh.
    Tier 3 (global)   Save as Preset and Schedule Meeting (embedded
                      modals), public link, feedback strip. Stable so
                      their bindings survive.

    Data: $model, $sendRecipient, $servicePlansAvailable,
    $servicePlansLocked, $servicesAvailable, $servicesLocked
    (AbstractProposalEditController). The actions that would
    create a paid record type render live when available. When
    the build carries the module but the license does not cover
    it, the proposal-actions-locked partial draws them disabled,
    since converting a quote into a plan the license cannot open
    would strand it. That partial is absent from the free build,
    where a module the zip does not carry draws nothing.
--}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-proposal-actions-panel"
    :data-attrs="[
        'proposal-id'     => $model->id,
        'proposal-type'   => $model->type,
        'ajax-action'     => 'tssg_proposal_send',
        'id-param'        => 'proposal_id',
        'model-id'        => $model->id,
        'module-label'    => 'Proposal',
        'refresh-action'  => 'tssg_proposal_view_refresh',
        'recipient-name'  => $sendRecipient['name'],
        'recipient-email' => $sendRecipient['email'],
    ]">

    {{-- Rejection reason --}}
    @if($model->status === 'rejected' && $model->reject_reason)
        <div class="tssg-notice tssg-notice-warning">
            <strong>Rejection reason:</strong> {{ $model->reject_reason }}
        </div>
    @endif

    {{-- Primary --}}
    <div class="tssg-action-tier tssg-action-tier-primary">

        {{-- Preview --}}
        <button type="button"
                class="tssg-send-btn tssg-btn-primary"
                id="tssg-proposal-preview-btn">
            <span class="dashicons dashicons-visibility"></span>
            Preview
        </button>

        {{-- Send / Resend (AJAX-refreshed in place) --}}
        <div class="tssg-refresh-region" id="tssg-region-send-action">
            @include('admin.modules.proposal.sections.sidebar.proposal-send-action')
        </div>

    </div>

    {{-- Module --}}
    <div class="tssg-action-tier tssg-action-tier-module">

        {{-- Create Change Order --}}
        @if($model->canCreateAddendum() || $model->status === 'rejected')
            <button type="button"
                    class="tssg-send-btn tssg-btn-secondary"
                    id="tssg-proposal-addendum">
                <span class="dashicons dashicons-plus-alt2"></span>
                Create Change Order
            </button>
        @endif

        {{-- Duplicate --}}
        <button type="button"
                class="tssg-send-btn"
                id="tssg-proposal-duplicate">
            <span class="dashicons dashicons-admin-page"></span>
            Duplicate
        </button>

        {{-- Convert (allowed pairs; the server enforces the matrix) --}}
        @if($model->type === 'estimate')
            <button type="button"
                    class="tssg-send-btn tssg-proposal-convert-btn"
                    data-convert-to="quote"
                    data-convert-label="Quote">
                <span class="dashicons dashicons-migrate"></span>
                Convert to Quote
            </button>
            @if($servicePlansAvailable ?? false)
                <button type="button"
                        class="tssg-send-btn tssg-proposal-convert-btn"
                        data-convert-to="service_plan"
                        data-convert-label="Service Plan">
                    <span class="dashicons dashicons-migrate"></span>
                    Convert to Service Plan
                </button>
            @elseif($servicePlansLocked ?? false)
                @includeIf('admin.modules.proposal.partials.proposal-actions-locked', ['variant' => 'convert-estimate'])
            @endif
        @elseif($model->type === 'quote')
            @if($servicePlansAvailable ?? false)
                <button type="button"
                        class="tssg-send-btn tssg-proposal-convert-btn"
                        data-convert-to="service_plan"
                        data-convert-label="Service Plan">
                    <span class="dashicons dashicons-migrate"></span>
                    {{ $model->isLocked() ? 'Create Service Plan from this' : 'Convert to Service Plan' }}
                </button>
            @elseif($servicePlansLocked ?? false)
                @includeIf('admin.modules.proposal.partials.proposal-actions-locked', ['variant' => 'convert-quote'])
            @endif
        @endif

        {{-- Create Job (dropdown: Project / Service; one button when
             the build has no services to offer). Not offered on
             service plans: acceptance provisions the service, and a
             second one from here would duplicate it. --}}
        @if($model->id && $model->type !== 'service_plan' && !($servicesAvailable ?? false) && !($servicesLocked ?? false))
            <div class="tssg-create-job-wrap">
                <button type="button"
                        class="tssg-send-btn tssg-create-job-btn tssg-create-job-option"
                        data-job-type="project">
                    <span class="dashicons dashicons-clipboard"></span>
                    <span class="tssg-create-job-label">Create Job</span>
                </button>
            </div>
        @elseif($model->id && $model->type !== 'service_plan')
            <div class="tssg-create-job-wrap">
                <button type="button"
                        class="tssg-send-btn tssg-create-job-btn"
                        id="tssg-create-job-btn"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="tssg-create-job-dropdown">
                    <span class="dashicons dashicons-clipboard"></span>
                    <span class="tssg-create-job-label">Create Job</span>
                    <span class="tssg-create-job-caret">
                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                    </span>
                </button>

                <div class="tssg-create-job-dropdown"
                     id="tssg-create-job-dropdown"
                     role="menu"
                     hidden>
                    <button type="button"
                            class="tssg-create-job-option"
                            data-job-type="project"
                            role="menuitem">
                        <span class="dashicons dashicons-portfolio"></span>
                        Project
                    </button>
                    @if($servicesAvailable ?? false)
                        <button type="button"
                                class="tssg-create-job-option"
                                data-job-type="service"
                                role="menuitem">
                            <span class="dashicons dashicons-admin-tools"></span>
                            Service
                        </button>
                    @elseif($servicesLocked ?? false)
                        @includeIf('admin.modules.proposal.partials.proposal-actions-locked', ['variant' => 'service-option'])
                    @endif
                </div>
            </div>
        @endif

    </div>

    {{-- Global --}}
    <div class="tssg-action-tier tssg-action-tier-global">

        {{-- Send Email: the email modal with the proposal named (MAIL.md, Part 11) --}}
        <x-tssg.record-send-email :record="$model" />

        {{-- Save as Preset --}}
        @includeIf('admin.partials.save-as-preset-slot')

        {{-- Schedule Meeting --}}
        @if($model->id && $model->client_id)
            @include('admin.partials.schedule-meeting-button', [
                'clientId'     => $model->client_id,
                'prefillTitle' => $model->title ?? '',
            ])
        @endif

        {{-- Public link wrap. Always rendered; the partial hides itself when the
             URL is empty so doc-send.js can reveal it on first send instead of
             building HTML in JS. --}}
        @include('admin.partials.public-link', [
            'url' => $model->publicUrl(),
        ])

        {{-- Feedback --}}
        @include('admin.partials.send-feedback')

    </div>

</x-tssg.sidebar-panel>

{{-- Modal shell, outside the send region so its bindings survive the swaps. --}}
@include('admin.modules.proposal.partials.proposal-decline-modal')

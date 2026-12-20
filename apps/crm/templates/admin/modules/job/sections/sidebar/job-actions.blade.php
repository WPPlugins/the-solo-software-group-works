<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/sections/sidebar/job-actions.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.sidebar-panel title="Actions"
    layout="actions"
    id="tssg-job-actions-panel"
    :data-attrs="[
        'job-id'   => $model->id,
        'job-type' => $model->type,
    ]">

    {{-- Billing (services only): shown even while the service is a
         draft, since setting up billing is what activates it and a
         clientless source picks up its client later. Doubles as the
         refresh region job.js swaps after a stream action, so the
         tier class stays on the wrapper and survives the swap. --}}
    @if($model->type === 'service')
        <div id="tssg-region-service-billing" class="tssg-action-tier">
            @includeIf('admin.modules.job.sections.sidebar.service-billing-panel')
        </div>
    @endif

    {{-- The rest of the action set stays hidden until the record
         graduates from draft. --}}
    <div class="tssg-draft-gate" @if($model->isDraft()) hidden @endif>

        {{-- Primary: a project can be marked complete once it is
             active. Services carry no status buttons; their state
             follows billing, set from the billing panel above. --}}
        <div class="tssg-action-tier tssg-action-tier-primary">

            @if($model->canComplete())
                <button type="button"
                        class="tssg-send-btn tssg-btn-primary tssg-job-status-btn"
                        data-action="complete">
                    <span class="dashicons dashicons-yes-alt"></span>
                    Mark Complete
                </button>
            @endif

            {{-- Renewing on the client's behalf. Appears only inside
                 the renewal window, so the button and the client's
                 own renewal link always offer the same term, and only
                 for a Works Admin, whose action it is. --}}
            @if(!empty($canRenewNow))
                <button type="button"
                        class="tssg-send-btn tssg-btn-money tssg-service-renew-btn"
                        data-service-id="{{ $model->id }}">
                    <span class="dashicons dashicons-update"></span>
                    Renew through {{ $renewedEndFormatted }}
                </button>
            @endif

        </div>

        {{-- Module --}}
        <div class="tssg-action-tier tssg-action-tier-module">

            {{-- Change Order --}}
            @if($model->canCreateChangeOrder())
                <button type="button"
                        class="tssg-send-btn tssg-btn-secondary tssg-job-change-order-btn"
                        data-proposal-id="{{ $model->proposal_id }}">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    Create Change Order
                </button>
            @endif

        </div>

        {{-- Global --}}
        <div class="tssg-action-tier tssg-action-tier-global">

            {{-- Send Email: the email modal with the job named (MAIL.md, Part 11) --}}
            <x-tssg.record-send-email :record="$model" />

            {{-- Save as Preset --}}
            @includeIf('admin.partials.save-as-preset-slot')

            {{-- Schedule Meeting (partial includes the modal itself) --}}
            @if($model->id && $model->client_id)
                @include('admin.partials.schedule-meeting-button', [
                    'clientId'     => $model->client_id,
                    'jobId'        => $model->id,
                    'prefillTitle' => $model->title ?? '',
                ])
            @endif

            @include('admin.partials.send-feedback', ['id' => 'tssg-job-feedback'])

        </div>

    </div>

</x-tssg.sidebar-panel>

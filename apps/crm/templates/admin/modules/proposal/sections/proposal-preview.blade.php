<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-preview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Fullscreen preview modal. Config read by doc-preview.js; the
     in-person sign panel and Get Signature flow by proposal-sign.js. --}}

<div id="tssg-preview-modal" class="tssg-preview-modal"
     data-ajax-action="tssg_proposal_send"
     data-id-param="proposal_id"
     data-model-id="{{ $model->id }}"
     data-preview-btn="tssg-proposal-preview-btn"
     data-send-btn="tssg-proposal-send"
     data-sign-action="tssg_proposal_sign_in_person"
     data-client-name="{{ $signerName }}"
     data-type-label="{{ $typeLabelLower }}"
     data-signer-commercial="{{ $signerIsCommercial ? '1' : '0' }}"
     style="display: none;">

    <div class="tssg-preview-modal-overlay"></div>

    <div class="tssg-preview-modal-content">

        <div class="tssg-preview-modal-header">
            <span class="tssg-preview-modal-title">Proposal Preview</span>
            <button type="button"
                    class="tssg-preview-modal-close"
                    id="tssg-preview-close"
                    aria-label="Close preview">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="tssg-preview-modal-body" id="tssg-preview-modal-body">
            <p class="tssg-preview-placeholder" id="tssg-preview-placeholder">
                Loading preview...
            </p>
        </div>

        {{-- In-person sign panel (shown in sign mode) --}}
        <div class="tssg-sign-panel" id="tssg-sign-panel" style="display: none;">
            <p class="tssg-sign-lingo">
                By signing below, the client agrees to the terms and conditions
                shown in this {{ $typeLabelLower }}. Once it is signed, the client
                receives the acceptance confirmation by email, with the deposit
                invoice's pay link when there is one.
            </p>

            {{-- Drawn signature (default) --}}
            <div class="tssg-sign-pad-wrap" id="tssg-sign-pad-wrap">
                <x-tssg.signature-pad />
            </div>

            {{-- Printed name and date below the pad. In type mode the
                 name input doubles as the typed signature. --}}
            <div class="tssg-sign-meta">
                {{-- All three controls always render so the panel can switch
                     between residential (prefilled name with edit-in-place) and
                     commercial (blank required field) when the client changes
                     without a reload. The initial visibility is the resting
                     state for the load-time client type. --}}
                <div class="tssg-sign-printed">
                    <span class="tssg-sign-printed-name"
                          id="tssg-sign-printed-name"
                          @if($signerIsCommercial) hidden @endif>{{ $signerName }}</span>
                    <input type="text"
                           id="tssg-sign-name"
                           class="tssg-sign-name"
                           value="{{ $signerName }}"
                           placeholder="{{ $signerPlaceholder }}"
                           aria-label="Printed name"
                           autocomplete="off"
                           @unless($signerIsCommercial) hidden @endunless>
                    <button type="button"
                            class="tssg-sign-edit-name"
                            id="tssg-sign-edit-name"
                            aria-label="Edit name"
                            @if($signerIsCommercial) hidden @endif>
                        <span class="dashicons dashicons-edit"></span>
                    </button>
                </div>
                <span class="tssg-sign-date">{{ $todayLong }}</span>
            </div>

            <button type="button" class="tssg-sign-mode-toggle" id="tssg-sign-mode-toggle">
                Type signature instead
            </button>

            <p class="tssg-sign-error" id="tssg-sign-error"></p>
        </div>

        {{-- Bottom action bar --}}
        <div class="tssg-preview-actionbar" id="tssg-preview-actionbar">

            <div class="tssg-preview-actionbar-group" data-sign-mode="preview">
                <div class="tssg-refresh-region" id="tssg-region-preview-send">
                    @include('admin.modules.proposal.sections.proposal-preview-send')
                </div>

                <button type="button"
                        class="tssg-actionbar-btn"
                        id="tssg-preview-print">
                    <span class="dashicons dashicons-printer"></span>
                    <span>Print</span>
                </button>

                @if($signEligible)
                    <button type="button"
                            class="tssg-actionbar-btn tssg-actionbar-btn-secondary"
                            id="tssg-preview-get-signature"
                            @if(!$model->client_id) hidden @endif>
                        <span class="dashicons dashicons-edit"></span>
                        <span>Get Signature</span>
                    </button>
                @endif
            </div>

            <div class="tssg-preview-actionbar-group" data-sign-mode="sign" style="display: none;">
                <button type="button"
                        class="tssg-actionbar-btn tssg-actionbar-btn-primary"
                        id="tssg-sign-submit">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span>Accept and Record Signature</span>
                </button>
                <button type="button"
                        class="tssg-actionbar-btn tssg-actionbar-btn-danger"
                        id="tssg-sign-cancel">
                    <span class="dashicons dashicons-no"></span>
                    <span>Cancel</span>
                </button>
            </div>

        </div>

    </div>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/invoice-preview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{-- Fullscreen preview modal. Config read by doc-preview.js. --}}

<div id="tssg-preview-modal" class="tssg-preview-modal"
     data-ajax-action="tssg_invoice_send"
     data-id-param="invoice_id"
     data-model-id="{{ $model->id }}"
     data-preview-btn="tssg-invoice-preview-btn"
     data-send-btn="tssg-invoice-send"
     style="display: none;">

    <div class="tssg-preview-modal-overlay"></div>

    <div class="tssg-preview-modal-content">

        <div class="tssg-preview-modal-header">
            <span class="tssg-preview-modal-title">Invoice Preview</span>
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

        {{-- Bottom action bar (matches proposal preview) --}}
        <div class="tssg-preview-actionbar" id="tssg-preview-actionbar">
            <div class="tssg-preview-actionbar-group">
                @if($model->canSend() || $model->canResend())
                    <button type="button"
                            class="tssg-actionbar-btn tssg-actionbar-btn-primary"
                            id="tssg-preview-send">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <span>Looks Good, Send!</span>
                    </button>
                @endif

                <button type="button"
                        class="tssg-actionbar-btn"
                        id="tssg-preview-print">
                    <span class="dashicons dashicons-printer"></span>
                    <span>Print</span>
                </button>
            </div>
        </div>

    </div>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/confirm-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    TSSG Global Confirm Modal
    ─────────────────────────
    Rendered once per page. Controlled entirely by JS via window.TSSGModal.

    JS API:
        TSSGModal.confirm({ title, message, messageClass, confirmLabel, cancelLabel, confirmClass, onConfirm, onCancel }
        TSSGModal.alert({ title, message, onClose })
        
    messageClass options:
      'tssg-modal-notes'         callout list of things to know before confirming

    confirmClass options:
      'tssg-modal-btn-danger'    — red  (irreversible actions: hard delete)
      'tssg-modal-btn-warning'   — gold (soft delete, restore)
      'tssg-modal-btn-primary'   — navy (generic confirm)
--}}

<div id="tssg-confirm-modal"
     class="tssg-modal-overlay"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-modal-title"
     aria-describedby="tssg-modal-message"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-modal-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-modal-title">Confirm Action</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-modal-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body">
            <p class="tssg-modal-message" id="tssg-modal-message"></p>
        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-modal-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-danger"
                    id="tssg-modal-confirm">
                Confirm
            </button>
        </div>

    </div>{{-- /.tssg-modal-card --}}

</div>{{-- /#tssg-confirm-modal --}}

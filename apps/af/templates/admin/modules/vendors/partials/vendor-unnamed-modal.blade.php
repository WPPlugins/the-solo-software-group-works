<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-unnamed-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Done on a draft that has details and no name: name it, or discard
    it. On the tssg-modal-* classes of header.css; vendors.js binds it
    through TSSGFormModal, holds Done with tssg:before-leave while the
    unnamed banner shows, and posts tssg_af_vendor_discard (the account
    page's mould).

    Variables: $model (the draft)
--}}

<div id="tssg-unnamed-modal"
     class="tssg-modal-overlay tssg-vendor-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-unnamed-modal-title"
     data-vendor-id="{{ (int) $model->id }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-unnamed-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-unnamed-modal-title">This vendor has no name</h2>
            <button type="button" class="tssg-modal-close" id="tssg-unnamed-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message">
                A vendor joins the list once it has a name. Add one to keep what you've entered, or discard this vendor.
            </p>

            <div class="tssg-send-feedback" id="tssg-unnamed-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-unnamed-discard">Discard</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-unnamed-name">Add a name</button>
        </div>

    </div>
</div>

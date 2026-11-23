<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-archive-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Archive, from the vendor page's Actions panel: what archiving
    does, then Archive. On the tssg-modal-* classes of header.css;
    vendors.js binds it through TSSGFormModal and posts
    tssg_af_vendor_archive, and a refusal ("Home Depot has 2 open
    bills. Pay or void them first.") reads here in place.

    Variables: $model (the vendor)
--}}

<div id="tssg-vendor-archive-modal"
     class="tssg-modal-overlay tssg-vendor-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-vendor-archive-title"
     data-vendor-id="{{ (int) $model->id }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-vendor-archive-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-vendor-archive-title">Archive {{ $model->displayTitle() }}?</h2>
            <button type="button" class="tssg-modal-close" id="tssg-vendor-archive-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message">
                Archiving takes {{ $model->displayTitle() }} out of every picker and off the live list. Its bills, payments and history stay, and it can be restored.
            </p>

            <div class="tssg-send-feedback" id="tssg-vendor-archive-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-vendor-archive-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-vendor-archive-submit">Archive</button>
        </div>

    </div>
</div>

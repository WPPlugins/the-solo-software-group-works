<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/vendor-quick-add-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The vendor quick-add modal (VendorQuickAddModal) on the tssg-modal-*
    classes of header.css; vendors.js binds it through TSSGFormModal
    and posts tssg_af_vendor_create. More options is a link to the full
    vendor page carrying what has been typed, never a button that
    navigates.

    Variables: $categoryOptions (AccountOptions::categoryGroups()), $newUrl (the
    signed Add New link)
--}}

<div id="tssg-vendor-quick-add"
     class="tssg-modal-overlay tssg-vendor-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-vendor-quick-add-title"
     data-new-url="{!! esc_url($newUrl) !!}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-vendor-quick-add-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-vendor-quick-add-title">Add vendor</h2>
            <button type="button" class="tssg-modal-close" id="tssg-vendor-quick-add-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-vendor-modal-field">
                <label for="tssg-vendor-quick-add-name">Name</label>
                <input type="text" id="tssg-vendor-quick-add-name" class="widefat" maxlength="255" placeholder="e.g. Home Depot" autocomplete="off">
            </div>

            <div class="tssg-vendor-modal-field">
                <label for="tssg-vendor-quick-add-category">Default category</label>
                <select id="tssg-vendor-quick-add-category" class="widefat" autocomplete="off">
                    <option value="">None</option>
                    @include('admin.modules.expenses.partials.category-options', ['options' => $categoryOptions, 'selected' => 0])
                </select>
                <span class="field-hint">The category a new bill or expense for this vendor starts with.</span>
            </div>

            <div class="tssg-vendor-modal-field">
                <label for="tssg-vendor-quick-add-terms">Terms (days)</label>
                <input type="number" id="tssg-vendor-quick-add-terms" class="widefat" value="30" min="0" max="365" step="1" inputmode="numeric" autocomplete="off">
            </div>

            <div class="tssg-send-feedback" id="tssg-vendor-quick-add-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-vendor-quick-add-cancel">Cancel</button>
            <a href="{!! esc_url($newUrl) !!}" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-vendor-quick-add-more">More options</a>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-vendor-quick-add-submit">Add vendor</button>
        </div>

    </div>
</div>

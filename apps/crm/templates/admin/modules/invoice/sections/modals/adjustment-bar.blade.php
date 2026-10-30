<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/modals/adjustment-bar.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Adjustment bar shown while the admin is in invoice-adjust mode.

    Rides the shared .tssg-action-bar shell, so it sits where the list
    bulk bar sits and behaves the same on both breakpoints: one row on
    desktop, two tiers on mobile. Tier 1 is the running summary plus a
    dismiss circle; tier 2 is the actions.

    Mounted from the edit page's overlays section so it stays outside
    #poststuff, which the lock dims and disables.

    data-default-text is the resting summary copy. JS restores it when
    the selection empties, so the string lives here only.
--}}

<div class="tssg-action-bar tssg-adj-bar" id="tssg-adj-bar" hidden
     role="toolbar" aria-label="Invoice adjustment">

    <span class="tssg-action-bar-tier1">
        <span class="tssg-action-bar-summary"
              id="tssg-adj-summary"
              data-default-text="Select line items to remove">
            Select line items to remove
        </span>
        <button type="button"
                class="tssg-action-bar-dismiss"
                id="tssg-adj-dismiss"
                title="Cancel adjustment"
                aria-label="Cancel adjustment">
            &times;
        </button>
    </span>

    <div class="tssg-action-bar-tier2">
        <button type="button"
                class="tssg-action-bar-btn"
                id="tssg-adj-cancel">
            Cancel
        </button>
        <button type="button"
                class="tssg-action-bar-btn is-primary"
                id="tssg-adj-apply"
                disabled>
            Adjust
        </button>
    </div>
</div>

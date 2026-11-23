<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/vendors/partials/vendor-view-toggle.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Live / Archived with counts, the chart's toggle (modules/ledger.md,
    Live / Archived) on the Vendors list: the segmented toggle's radio
    variant in a GET form on the list's archived parameter, which
    vendors.js submits on change, so the other view is one reload away.
    A trashed vendor is under the Trash view tab, not here.

    Variables: $showArchived, $liveCount, $archivedCount
--}}

<form method="get"
      action="{!! esc_url(admin_url('admin.php')) !!}"
      class="tssg-vendors-view">
    <input type="hidden" name="page" value="tssg-vendors-list">
    <div class="tssg-segmented-toggle" role="radiogroup" aria-label="Which vendors to show">
        <label class="tssg-segmented-toggle__option">
            <input type="radio" name="archived" value="" {{ $showArchived ? '' : 'checked' }}>
            <span>Live<span class="tssg-vendors-view-count">{{ $liveCount }}</span></span>
        </label>
        <label class="tssg-segmented-toggle__option">
            <input type="radio" name="archived" value="1" {{ $showArchived ? 'checked' : '' }}>
            <span>Archived<span class="tssg-vendors-view-count">{{ $archivedCount }}</span></span>
        </label>
    </div>
    <noscript>
        <button type="submit" class="tssg-btn tssg-btn-secondary">Show</button>
    </noscript>
</form>

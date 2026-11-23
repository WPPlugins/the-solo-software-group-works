<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/chart-view-toggle.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Live / Archived with counts: the segmented toggle's radio variant
    (segmented-toggle.css) in a GET form on the list's archived
    parameter, which ledger.js submits on change, so the other view is
    one reload away and the list framework's row reads never run for
    the switch. On a type's own page the counts are the type's.

    Variables: $showArchived, $liveCount, $archivedCount, $chartMode, $chartType
--}}

<form method="get"
      action="{!! esc_url(admin_url('admin.php')) !!}"
      class="tssg-ledger-view">
    <input type="hidden" name="page" value="tssg-accounting">
    <input type="hidden" name="tab" value="accounts">
    @if($chartMode === 'type')
        <input type="hidden" name="type" value="{{ $chartType }}">
    @endif
    <div class="tssg-segmented-toggle" role="radiogroup" aria-label="Which accounts to show">
        <label class="tssg-segmented-toggle__option">
            <input type="radio" name="archived" value="" {{ $showArchived ? '' : 'checked' }}>
            <span>Live<span class="tssg-ledger-view-count">{{ $liveCount }}</span></span>
        </label>
        <label class="tssg-segmented-toggle__option">
            <input type="radio" name="archived" value="1" {{ $showArchived ? 'checked' : '' }}>
            <span>Archived<span class="tssg-ledger-view-count">{{ $archivedCount }}</span></span>
        </label>
    </div>
    <noscript>
        <button type="submit" class="tssg-btn tssg-btn-secondary">Show</button>
    </noscript>
</form>

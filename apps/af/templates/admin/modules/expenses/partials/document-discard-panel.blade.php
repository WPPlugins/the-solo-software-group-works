<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/document-discard-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Actions panel of the expense and trip editors while the record
    is a draft: Discard, which opens the Done prompt's modal
    (document-unnamed-modal) and throws the draft away on purpose,
    rather than leaving it for the daily cleanup. expenses.js hides the
    panel the moment the draft is counted; the bill editor carries the
    same button in its own actions region (bill-actions).

    Variables: $noun ('expense' or 'trip')
--}}

<x-tssg.sidebar-panel title="Actions" layout="actions" id="tssg-document-actions-panel">
    <div class="tssg-action-tier">
        <div class="tssg-action-item">
            <button type="button" class="tssg-send-btn tssg-document-discard-btn">
                <span class="dashicons dashicons-trash"></span>
                Discard
            </button>
            <span class="field-hint">Throws this unfinished {{ $noun }} away. Nothing has been counted, and nothing is left behind.</span>
        </div>
    </div>
</x-tssg.sidebar-panel>

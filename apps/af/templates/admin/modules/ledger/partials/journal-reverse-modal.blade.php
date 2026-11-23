<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/journal-reverse-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Reverse modal on the entry page, the refund modal's shape on
    the tssg-modal-* classes of header.css: the date the reversal
    takes and a memo, which the reversal keeps as its own. The date
    starts at the entry's own date, or the first open day when that is
    locked, and runs from the entry's date to the end of the next
    fiscal year; a date after today is posted once the person selects
    Reverse Entry a second time. ledger.js binds it through
    TSSGFormModal and posts tssg_af_journal_reverse.

    Variables: $model (JournalEntry), $dateLabel, $reverseDates
--}}

<div id="tssg-reverse-modal"
     class="tssg-modal-overlay tssg-ledger-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-reverse-modal-title"
     data-today="{{ $reverseDates['today'] }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-reverse-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-reverse-modal-title">Reverse {{ $model->reference }}</h2>
            <button type="button" class="tssg-modal-close" id="tssg-reverse-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <input type="hidden" id="tssg-reverse-entry-id" value="{{ $model->id }}">

            <p class="tssg-modal-message">
                {{ $model->reference }}, dated {{ $dateLabel }}. A new entry swaps every line's sides and points back at this one, which stays as posted.
            </p>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-reverse-date">Reversal date</label>
                <input type="date"
                       id="tssg-reverse-date"
                       class="widefat"
                       value="{{ $reverseDates['value'] }}"
                       data-default="{{ $reverseDates['value'] }}"
                       min="{{ $reverseDates['min'] }}"
                       max="{{ $reverseDates['max'] }}">
                <span class="field-hint">
                    On or after {{ $reverseDates['entryLabel'] }}.
                    @if($reverseDates['lockLabel'] !== '')
                        The ledger is locked through {{ $reverseDates['lockLabel'] }}, so the date falls after it.
                    @endif
                </span>
            </div>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-reverse-memo">Why it is reversed</label>
                <textarea id="tssg-reverse-memo"
                          class="widefat"
                          rows="3"
                          maxlength="255"
                          placeholder="The reason, as the journal will keep it"></textarea>
            </div>

            <div class="tssg-send-feedback" id="tssg-reverse-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-reverse-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-danger" id="tssg-reverse-submit">Reverse Entry</button>
        </div>

    </div>
</div>

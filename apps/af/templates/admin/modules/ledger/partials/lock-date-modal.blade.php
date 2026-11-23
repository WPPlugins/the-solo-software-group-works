<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/lock-date-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Move the lock date (a Works Admin): the new date and a reason the
    activity log keeps with the old and new dates. While a lock is set,
    Remove the lock takes it away with the same reason, through its own
    action so a cleared date and Move never unlock the ledger; with a
    closed year it first says that nothing then guards that year. On
    the tssg-modal-* classes of header.css; ledger.js binds it through
    TSSGFormModal and posts tssg_af_lock_date_move or
    tssg_af_lock_date_remove.

    The date is held between the day before the Books start date and
    today, as PeriodService::moveLockDate() holds it.

    Variables: $lockDate (Y-m-d or ''), $lockDateLabel, $closedYears,
    $lockDateMin (Y-m-d or ''), $lockDateMax (Y-m-d)
--}}

<div id="tssg-lock-modal"
     class="tssg-modal-overlay tssg-ledger-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-lock-modal-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-lock-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-lock-modal-title">Move the lock date</h2>
            <button type="button" class="tssg-modal-close" id="tssg-lock-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <p class="tssg-modal-message">
                The ledger is locked through {{ $lockDateLabel === 'None' ? 'no date yet' : $lockDateLabel }}.
                Every month ending on or before the new date locks; the months after it open.
            </p>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-lock-date">Lock through</label>
                <input type="date" id="tssg-lock-date" class="widefat" value="{{ $lockDate }}" min="{{ $lockDateMin }}" max="{{ $lockDateMax }}">
            </div>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-lock-reason">Reason</label>
                <textarea id="tssg-lock-reason"
                          class="widefat"
                          rows="2"
                          maxlength="255"
                          placeholder="Optional, kept in the activity log"></textarea>
            </div>

            @if($lockDate !== '' && $closedYears !== [])
                <p class="field-hint tssg-lock-remove-warning">
                    Fiscal year {{ implode(', ', $closedYears) }} {{ count($closedYears) === 1 ? 'is' : 'are' }} closed. Without a lock, entries can post into {{ count($closedYears) === 1 ? 'it' : 'them' }}.
                </p>
            @endif

            <div class="tssg-send-feedback" id="tssg-lock-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            @if($lockDate !== '')
                <button type="button" class="tssg-modal-btn tssg-modal-btn-danger tssg-lock-remove" id="tssg-lock-remove">Remove the lock</button>
            @endif
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-lock-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-lock-submit">Move</button>
        </div>

    </div>
</div>

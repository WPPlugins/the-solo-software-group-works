<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/month-lock-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The question Lock October asks first (modules/month-end.md 4), when
    anything on the checklist is open or an earlier month would lock
    with it: the open items by name, the earlier months, and the two
    answers. On the tssg-modal-* classes of header.css, the lock date
    modal's mould; ledger.js binds it through TSSGFormModal and posts
    tssg_af_month_lock. The page reloads after it, so the list is the
    one the person read.

    Variables: $monthEnd (state 'open', with month, label, toLabel,
    alsoLocks, alsoLocksMany, open)
--}}

<div id="tssg-month-lock-modal"
     class="tssg-modal-overlay tssg-ledger-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-month-lock-title"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-month-lock-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-month-lock-title">Lock {{ $monthEnd['label'] }}?</h2>
            <button type="button" class="tssg-modal-close" id="tssg-month-lock-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            @if($monthEnd['open'] !== [])
                <p class="tssg-modal-message">
                    {{ count($monthEnd['open']) === 1 ? 'One item is' : count($monthEnd['open']) . ' items are' }} still open for {{ $monthEnd['label'] }}:
                </p>
                <ul class="tssg-month-lock-open">
                    @foreach($monthEnd['open'] as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
            @if($monthEnd['alsoLocks'] !== '')
                <p class="tssg-modal-message">Locking {{ $monthEnd['label'] }} also locks {{ $monthEnd['alsoLocks'] }}, which {{ $monthEnd['alsoLocksMany'] ? 'are' : 'is' }} not locked yet.</p>
            @endif
            <p class="tssg-modal-message">Nothing can be posted on or before {{ $monthEnd['toLabel'] }} once it is locked, and the lock's entry in the activity log names what was open.</p>

            <div class="tssg-send-feedback" id="tssg-month-lock-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-month-lock-cancel">Go back</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-month-lock-submit">Lock {{ $monthEnd['label'] }}</button>
        </div>

    </div>
</div>

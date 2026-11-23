<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/account-quick-add-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The quick-add modal (modules/ledger.md 4), a Works Admin's: the
    group feet and the creatable pickers open it, ledger.js binds it
    through TSSGFormModal and posts tssg_af_account_create. The type
    is fixed by whoever opened it and chosen only when nothing did
    (the journal line's picker); the subtypes follow the type from the
    map the modal carries. More options is a link to the full account
    page carrying what has been typed, never a button that navigates.

    Variables: $subtypesJson (type => subtype => label), $typeLabelsJson,
    $typeNounsJson
--}}

<div id="tssg-quick-add-modal"
     class="tssg-modal-overlay tssg-ledger-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-quick-add-title"
     data-subtypes="{{ $subtypesJson }}"
     data-type-labels="{{ $typeLabelsJson }}"
     data-type-nouns="{{ $typeNounsJson }}"
     hidden>

    <div class="tssg-modal-backdrop" id="tssg-quick-add-backdrop" aria-hidden="true"></div>

    <div class="tssg-modal-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-quick-add-title">Add account</h2>
            <button type="button" class="tssg-modal-close" id="tssg-quick-add-close" aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">
            <div class="tssg-ledger-modal-field">
                <label for="tssg-quick-add-name">Name</label>
                <input type="text" id="tssg-quick-add-name" class="widefat" maxlength="255" placeholder="e.g. Fuel" autocomplete="off">
            </div>

            <div class="tssg-ledger-modal-field" id="tssg-quick-add-type-field" hidden>
                <label for="tssg-quick-add-type">Type</label>
                <select id="tssg-quick-add-type" class="widefat">
                    @foreach(\TSSG\Works\Af\Model\Account::TYPE_LABELS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-quick-add-subtype">Subtype</label>
                <select id="tssg-quick-add-subtype" class="widefat"></select>
                <span class="field-hint">Where this account sits within its group on reports.</span>
            </div>

            <div class="tssg-ledger-modal-field">
                <label for="tssg-quick-add-code">Code</label>
                <input type="text" id="tssg-quick-add-code" class="widefat" maxlength="20" placeholder="Optional" autocomplete="off">
            </div>

            <div class="tssg-send-feedback" id="tssg-quick-add-feedback" style="display: none;">
                <span class="tssg-send-feedback-msg"></span>
            </div>
        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-quick-add-cancel">Cancel</button>
            <a href="#" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-quick-add-more" hidden>More options</a>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-quick-add-submit">Add account</button>
        </div>

    </div>
</div>

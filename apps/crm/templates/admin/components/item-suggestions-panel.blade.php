<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/item-suggestions-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Suggested from your invoices (CRM_V2.md, section 12), above the
    Items rows of the Library. Rendered by
    TSSG\Works\Crm\Components\ItemSuggestionsPanel, which reads the
    suggestions; nothing is drawn when none waits or a Works Admin
    has hidden the panel. The shared notice shell, with one row a
    suggestion; item-suggestions.js posts Add and Hide and shows the
    rows that wait.

    A Works Admin's X in the corner hides the panel for everyone. It
    is the only place Hide is offered, and the toast it raises offers
    Undo; afterwards the Library's header carries Suggestions, which
    brings the panel back (PresetListController::getListActions()).
--}}

@if($rows !== [])
    <div class="tssg-notice tssg-notice-info tssg-item-suggestions" id="tssg-item-suggestions">

        @if($canHide)
            <button type="button"
                    class="tssg-item-suggestions__close"
                    aria-label="Hide suggestions for everyone"
                    title="Hide suggestions for everyone">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        @endif

        <div class="tssg-notice-title">
            <span class="dashicons dashicons-lightbulb"></span>
            <strong>Suggested from your invoices</strong>
        </div>

        <p class="tssg-notice-body">Titles typed on two or more lines that have no item yet. Add one and it can be picked on a line.</p>

        <ul class="tssg-item-suggestions__rows">
            @foreach($rows as $row)
                <li class="tssg-item-suggestion" data-title="{{ $row['title'] }}" @if($row['waits']) hidden @endif>
                    <span class="tssg-item-suggestion__text">
                        <span class="tssg-item-suggestion__title">{{ $row['title'] }}</span>
                        <span class="tssg-item-suggestion__uses">{{ $row['line'] }}</span>
                    </span>
                    <button type="button"
                            class="tssg-btn tssg-btn-secondary tssg-item-suggestion__add"
                            aria-label="Add {{ $row['title'] }} to the Library">Add</button>
                </li>
            @endforeach
        </ul>

        @if($waiting > 0)
            <div class="tssg-item-suggestions__actions">
                <button type="button" class="tssg-btn tssg-item-suggestions__more">Show {{ $waiting }} more</button>
            </div>
        @endif
    </div>
@endif

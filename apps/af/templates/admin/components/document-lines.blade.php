<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/document-lines.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The line cards of an expense or a bill (DocumentLines): the
    section carries line-items-core.js's data attributes, each card is
    partials.document-line, Split or Add line asks the handler for a
    new card, and an expense shows its total under the cards.
--}}

<x-tssg.section
    :title="$title"
    :id="$sectionId"
    :hint="$hint"
    data-ajax-action="{{ $ajaxAction }}"
    data-parent-id="{{ (int) $document->id }}"
    data-parent-id-name="{{ $parentIdName }}"
    data-child-id-name="{{ $childIdName }}"
    data-new-label="New line"
    data-document-kind="{{ $kind }}">

    <div class="tssg-line-items-list tssg-document-lines-list">
        @foreach($lines as $line)
            @include('admin.modules.expenses.partials.document-line', $lineData($line))
        @endforeach
    </div>

    <p class="tssg-empty-state" @if($lines !== []) style="display:none" @endif>
        No lines yet.
    </p>

    @if(!$locked)
        <div class="tssg-line-items-actions">
            <button type="button" class="tssg-btn-add-line-item">
                <span class="dashicons dashicons-plus-alt2"></span>
                {{ $addLabel }}
            </button>
        </div>
    @endif

    @if($showTotal)
        <div class="tssg-document-total" id="tssg-document-total">
            <span class="tssg-document-total-label">Total</span>
            <span class="tssg-document-total-value" id="tssg-document-total-value">{{ $total }}</span>
        </div>
    @endif

</x-tssg.section>

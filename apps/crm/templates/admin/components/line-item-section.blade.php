<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/line-item-section.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section
    :title="$title"
    :id="$sectionId"
    :hint="$hint"
    data-ajax-action="{{ $ajaxAction }}"
    data-parent-id="{{ $parentId }}"
    data-parent-id-name="{{ $parentIdName }}"
    data-child-id-name="{{ $childIdName }}"
    data-new-label="{{ $newLabel }}"
>

    <div class="tssg-line-items-list">
        {{ $slot }}
    </div>

    <p class="tssg-empty-state"
       @if(!$empty) style="display:none" @endif>
        No {{ strtolower($addLabel) }}s yet. Click "Add {{ $addLabel }}" to get started.
    </p>

    @if(!$locked)
        <div class="tssg-line-items-actions">
            <button type="button" class="tssg-btn-add-line-item">
                <span class="dashicons dashicons-plus-alt2"></span>
                Add {{ $addLabel }}
            </button>
        </div>
    @endif

</x-tssg.section>

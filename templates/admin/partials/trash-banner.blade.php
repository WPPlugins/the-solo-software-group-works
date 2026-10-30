<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/trash-banner.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Trash Banner

    Shown on edit pages when the model has been soft-deleted.
    Locks the form read-only and provides Restore and Delete
    Permanently actions.

    Layout:
      Card-footer approach: status info on top, button strip
      spanning the full card width at the bottom. On mobile
      the buttons stack vertically, each full-width.

    Button structure (TSSG arrow-split pattern):
      .btn-icon-panel  colored left block, clip-path chevron
      .btn-label       dark navy right block with uppercase label

    Variables (AbstractEditController):
      $model          (AbstractModel)  has id and deleted_at
      $modelClass     (string)         FQN for the JS handler
      $deletedAgo     (string)         pre-formatted "X minutes" / "1 day"
      $listUrl        (string|null)    post-delete redirect
      $canRestore     (bool)           Access delete tier for the model, and
                                       manage on a scoped record (a service
                                       or service log: managers and the lead)
      $canHardDelete  (bool)           admin tier

    Both cap flags fail closed; below the delete tier the banner
    is a read-only notice with no action strip.

    JS and CSS enqueued via Enqueue.php. Nonces from tssgNonces.
--}}

<div id="tssg-trash-banner"
     data-model-id="{{ $model->id }}"
     data-model-class="{{ $modelClass }}"
     data-list-url="{!! esc_url($listUrl ?? '') !!}">

    {{-- Status info --}}
    <div class="trash-banner-body">
        <div class="trash-banner-left">
            <div class="trash-banner-dot"></div>
            <div class="trash-banner-text">
                <span class="trash-banner-title">This record is in the trash</span>
                <span class="trash-banner-sub">
                    Deleted {{ $deletedAgo }} ago
                    &nbsp;&middot;&nbsp; Read-only while in trash
                </span>
            </div>
        </div>
    </div>

    {{-- Action strip: full-width card footer, edge-to-edge --}}
    @if(($canRestore ?? false) || ($canHardDelete ?? false))
    <div class="trash-banner-actions">

        @if($canRestore ?? false)
        {{-- Restore: gold icon panel (recovering value = gold) --}}
        <button type="button"
                id="trash-banner-restore"
                class="trash-banner-btn trash-banner-btn-restore">
            <span class="btn-icon-panel">
                <span class="dashicons dashicons-undo"></span>
            </span>
            <span class="btn-label">Restore</span>
        </button>
        @endif

        @if($canHardDelete ?? false)
        {{-- Delete Permanently: error red icon panel (irreversible) --}}
        <button type="button"
                id="trash-banner-hard-delete"
                class="trash-banner-btn trash-banner-btn-danger">
            <span class="btn-icon-panel">
                <span class="dashicons dashicons-trash"></span>
            </span>
            <span class="btn-label">Delete Permanently</span>
        </button>
        @endif

    </div>
    @endif

</div>

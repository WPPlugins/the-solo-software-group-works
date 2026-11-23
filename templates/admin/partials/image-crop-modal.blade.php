<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/image-crop-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Image crop modal. Rendered once on settings pages (and by the setup
    wizard layout) and controlled by image-crop.js (window.TSSGImageCrop).
    Mode (square vs free) is set per field by the calling code, so there
    is no server data here. The stage holds an empty mount: Cropper.js 2
    builds its element tree (cropper-canvas and children) inside it when
    the modal opens, and image-crop.js empties it again on close. The
    mount is a stop for Tab, where the arrow keys do what a drag does,
    and image-crop.js names it for the mode it opens in. The
    remove-background checkbox shows in logo (free) mode only.
--}}

<div id="tssg-image-crop-modal"
     class="tssg-modal-overlay tssg-image-crop-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-image-crop-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-image-crop-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-image-crop-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-image-crop-title">Crop Image</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-image-crop-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body tssg-image-crop-body">

            <div class="tssg-image-crop-stage">
                <div class="tssg-image-crop-mount"
                     id="tssg-image-crop-mount"
                     role="group"
                     tabindex="0"
                     aria-label="Crop area"></div>
            </div>

            <div class="tssg-image-crop-controls">
                <span class="dashicons dashicons-format-image tssg-image-crop-zoom-sm"
                      aria-hidden="true"></span>
                <input type="range"
                       class="tssg-image-crop-zoom"
                       id="tssg-image-crop-zoom"
                       min="0" max="1000" value="0" step="1"
                       aria-label="Zoom">
                <span class="dashicons dashicons-format-image tssg-image-crop-zoom-lg"
                      aria-hidden="true"></span>
                <button type="button"
                        class="tssg-image-crop-reset"
                        data-crop-action="reset">Reset</button>
            </div>

            <label class="tssg-image-crop-bg-toggle" for="tssg-image-crop-bg">
                <input type="checkbox"
                       class="tssg-image-crop-bg-input"
                       id="tssg-image-crop-bg">
                <span class="tssg-image-crop-bg-toggle__check" aria-hidden="true">
                    <span class="dashicons dashicons-yes"></span>
                </span>
                <span class="tssg-image-crop-bg-toggle__label">Remove background</span>
            </label>

            <div class="tssg-image-crop-status" id="tssg-image-crop-status" hidden>
                <span class="tssg-image-crop-spinner" aria-hidden="true"></span>
                <span class="tssg-image-crop-status__text"></span>
            </div>

        </div>

        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-image-crop-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-primary"
                    id="tssg-image-crop-apply">
                Apply
            </button>
        </div>

    </div>
</div>

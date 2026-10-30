<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/file-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    File Modal

    Full-screen lightbox for gallery files. Handles images (centered in
    the media stage) and documents (centered info card with
    download/open). Action controls anchor to the screen edges. Supports
    slide navigation, swipe gestures, inline title editing (all types)
    and description editing (images only), tap-to-close on the empty
    letterbox, and the browser back button to close.

    Rendered once globally in admin.blade.php. JavaScript in file-modal.js
    reads from this DOM.
--}}

<div id="tssg-file-modal" class="tssg-file-modal" style="display:none;">

    <div class="tssg-file-modal-overlay"></div>

    <div class="tssg-file-modal-content">

        {{-- Header actions (download + close) --}}
        <div class="tssg-file-modal-header-actions">
            <a class="tssg-file-modal-download" href="" download title="Download"
               style="display:none;">
                <span class="dashicons dashicons-download"></span>
            </a>
            <button type="button" class="tssg-file-modal-close" aria-label="Close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <button type="button" class="tssg-file-modal-prev hidden" aria-label="Previous">
            <span class="dashicons dashicons-arrow-left-alt2"></span>
        </button>

        <button type="button" class="tssg-file-modal-next hidden" aria-label="Next">
            <span class="dashicons dashicons-arrow-right-alt2"></span>
        </button>

        {{-- Media stage (centers image or document card) --}}
        <div class="tssg-file-modal-stage">

            {{-- Image display --}}
            <div class="tssg-file-modal-img-wrapper">
                <img src="" alt="" class="tssg-file-modal-img">
            </div>

            {{-- Generic document info (used for PDFs and all non-image files) --}}
            <div class="tssg-file-modal-doc-wrapper" style="display:none;">
                <span class="tssg-file-modal-doc-icon dashicons dashicons-media-default"></span>
                <span class="tssg-file-modal-doc-name"></span>
                <span class="tssg-file-modal-doc-meta"></span>
                <div class="tssg-file-modal-doc-buttons">
                    <a class="tssg-file-modal-doc-open" href="" target="_blank" rel="noopener">
                        <span class="dashicons dashicons-external"></span>
                        Open
                    </a>
                    <a class="tssg-file-modal-doc-download" href="" download>
                        <span class="dashicons dashicons-download"></span>
                        Download
                    </a>
                </div>
            </div>

        </div>

        {{-- Info panel (title, description, save status) --}}
        <div class="tssg-file-modal-info">
            <div class="tssg-file-modal-title-wrapper">
                <div class="tssg-file-modal-title"
                     contenteditable="true"
                     data-placeholder="Untitled"></div>
                <span class="dashicons dashicons-edit tssg-file-modal-title-edit-icon"></span>
            </div>
            <textarea class="tssg-file-modal-description"
                      placeholder="Add a description..."
                      rows="3"></textarea>
            <div class="tssg-file-modal-save-status"></div>
        </div>

    </div>

</div>

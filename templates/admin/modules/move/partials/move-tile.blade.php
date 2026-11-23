<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/partials/move-tile.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    One uploaded file as the move page draws it (MOVE.md, The page):
    the upload component's own tile, so a file here looks as an upload
    looks anywhere in Works. While the file travels the ring fills;
    once it is read the tile is its thumbnail with the X that takes it
    away, its name, and one line of where it stands. Under the page's
    drop zone a tile also carries the way down to its section; on a
    card the line under the tile says how the file got there.

    The X is drawn as the upload component draws its own and is the
    move's (.tssg-move-tile-remove): file-upload.js acts on every
    .file-preview-remove on a page, and would detach an attachment
    that is not there.

    move.js fills every part as text and moves the tile between its
    states (is-uploading, is-error, and data-state for the rest). The
    markup is drawn once in each card and once as the zone's template.
--}}

<div class="file-upload-tile tssg-move-tile is-doc" data-move-tile>
    <div class="file-upload-tile__media">
        <div class="file-upload-tile__icon">
            <span class="dashicons dashicons-media-spreadsheet" data-move-tile-icon aria-hidden="true"></span>
        </div>
        <div class="file-upload-tile__overlay">
            <div class="file-upload-tile__ring" data-move-tile-ring></div>
            <span class="dashicons dashicons-warning file-upload-tile__err-icon" aria-hidden="true"></span>
        </div>
        <span class="tssg-move-tile-mark dashicons dashicons-yes" aria-hidden="true"></span>
        <button type="button" class="tssg-move-tile-remove" data-move-tile-remove hidden>
            <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            <span class="screen-reader-text" data-move-tile-remove-label>Remove the file</span>
        </button>
    </div>
    <div class="file-upload-tile__info">
        <span class="file-upload-tile__name" data-move-tile-name></span>
        <span class="file-upload-tile__status" data-move-tile-status></span>
        <a href="#" class="tssg-link tssg-move-tile-go" data-move-tile-go hidden></a>
    </div>
</div>

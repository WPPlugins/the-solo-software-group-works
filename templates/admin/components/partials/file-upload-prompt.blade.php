<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/file-upload-prompt.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Upload zone empty-state prompt. Rendered server-side on
    initial page load AND mirrored inside the
    #tmpl-file-upload-prompt <template> that file-upload.js
    clones when the admin clicks Remove on a settings-mode
    upload.

    The prompt is the zone's control from a keyboard, since a drop
    needs a pointer: file-upload.js opens the picker on Enter or
    Space, as a click on the zone does.

    Variables:
      $multiple  bool   whether the field accepts multiple files
--}}

<div class="upload-prompt" role="button" tabindex="0">
    <span class="dashicons dashicons-upload"></span>
    <p class="upload-text">
        <strong>Click to upload</strong> or drag and drop
    </p>
    <p class="upload-hint">
        {{ $multiple ? 'Multiple files allowed' : 'Single file only' }}
    </p>
</div>

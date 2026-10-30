<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/file-upload-prompt.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Upload zone empty-state prompt. Rendered server-side on
    initial page load AND mirrored inside the
    #tmpl-file-upload-prompt <template> that file-upload.js
    clones when the admin clicks Remove on a settings-mode
    upload.

    Variables:
      $multiple  bool   whether the field accepts multiple files
--}}

<div class="upload-prompt">
    <span class="dashicons dashicons-upload"></span>
    <p class="upload-text">
        <strong>Click to upload</strong> or drag and drop
    </p>
    <p class="upload-hint">
        {{ $multiple ? 'Multiple files allowed' : 'Single file only' }}
    </p>
</div>

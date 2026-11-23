<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/settings-upload-templates.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Hidden clone templates for the settings single-file upload fields
    (company logo, profile photo). Rendered once per settings page and
    consumed by file-upload.js via cloneTemplate(). Kept here rather than
    in the per-field component so the ids are not duplicated across
    fields. Both branding fields are image-only, so the empty-zone hint
    is the shared image hint passed in as $uploadHint.
--}}

<template id="tmpl-settings-file-preview">
    <div class="file-preview">
        <button type="button" class="setting-preview-edit change-file"
                aria-label="Change image" title="Change">
            <span class="dashicons dashicons-edit"></span>
        </button>
        <button type="button" class="setting-preview-remove remove-file"
                aria-label="Remove image" title="Remove">
            <span class="dashicons dashicons-no-alt"></span>
        </button>
        <img src="__URL__" alt="Uploaded file">
    </div>
</template>

<template id="tmpl-upload-zone-empty">
    <div class="upload-prompt" role="button" tabindex="0">
        <span class="dashicons dashicons-upload"></span>
        <p class="upload-text"><strong>Click to upload</strong> or drag and drop</p>
        <p class="upload-hint">{{ $uploadHint }}</p>
    </div>
</template>

<template id="tmpl-settings-file-loading">
    <div class="setting-preview-loading">
        <span class="setting-preview-spinner" aria-hidden="true"></span>
        <span class="setting-preview-loading__text">__TEXT__</span>
    </div>
</template>

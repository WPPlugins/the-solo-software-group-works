<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setting-file-upload.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<tr>
    <th scope="row">
        <label for="{{ $id }}">{{ $label }}</label>
    </th>
    <td class="setting-field">
        <div class="tssg-file-upload"
             data-upload-dir="{{ $uploadDir }}"
             @if($crop) data-crop="{{ $crop }}" @endif>

            {{-- Hidden input for URL (autosaves) --}}
            <input type="hidden"
                   name="{{ $name }}"
                   id="{{ $id }}_url"
                   value="{!! esc_url($currentUrl ?? '') !!}"
                   @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif
                   class="autosave-setting file-url-input">

            {{-- File input (hidden, triggered by upload zone) --}}
            <input type="file"
                   id="{{ $id }}"
                   accept="{{ $accept }}"
                   class="file-input-hidden"
                   style="display: none;">

            {{-- Upload area --}}
            <div class="upload-zone" data-target="{{ $id }}">
                @if($currentUrl && $showPreview)
                    <div class="file-preview">
                        <button type="button" class="setting-preview-edit change-file"
                                aria-label="Change image" title="Change">
                            <span class="dashicons dashicons-edit"></span>
                        </button>
                        <button type="button" class="setting-preview-remove remove-file"
                                aria-label="Remove image" title="Remove">
                            <span class="dashicons dashicons-no-alt"></span>
                        </button>
                        <img src="{!! esc_url($currentUrl) !!}" alt="{{ $label }}">
                    </div>
                @else
                    <div class="upload-prompt" role="button" tabindex="0">
                        <span class="dashicons dashicons-upload"></span>
                        <p class="upload-text">
                            <strong>Click to upload</strong> or drag and drop
                        </p>
                        <p class="upload-hint">{{ $hint }}</p>
                    </div>
                @endif
            </div>
        </div>

        @if($description)
            <p class="description">{{ $description }}</p>
        @endif

        {{-- JS injects .field-message here on validation error/warning --}}
    </td>
</tr>

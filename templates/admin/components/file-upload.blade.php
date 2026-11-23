<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/file-upload.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="{{ $wrapperClass() }}">
    @if($label)
        <label class="field-label">
            <strong>{{ $label }}</strong>
        </label>
    @endif

    <div class="tssg-file-upload"
         data-upload-dir="{{ $uploadDir }}"
         data-multiple="{{ $multiple ? 'true' : 'false' }}">

        {{-- Hidden file input --}}
        <input type="file"
               id="{{ $name }}"
               name="{{ $name }}{{ $multiple ? '[]' : '' }}"
               {{ $multiple ? 'multiple' : '' }}
               @if($accept) accept="{{ $accept }}" @endif
               data-field="{{ $name }}"
               class="file-input-hidden"
               hidden>

        {{-- Upload zone --}}
        <div class="upload-zone" data-target="{{ $name }}">
            @include('admin.components.partials.file-upload-prompt', [
                'multiple' => $multiple,
            ])
        </div>

        {{-- Active upload tiles. Populated by file-upload.js while a
             batch is in flight; each tile resolves to a preview card
             below on success or to a loud error state on failure. --}}
        <div class="tssg-file-upload-queue"></div>

        {{-- File previews container --}}
        <div class="file-previews-wrapper">
            @if($searchableThumbSelect)
                {{-- Client-side thumbnail filter. JS shows it only when the
                     gallery has more than two files (the pagination
                     threshold) and toggles the field open on the icon. --}}
                <div class="file-previews-search" data-file-search
                     @if(count($currentFiles()) <= 2) style="display:none" @endif>
                    <button type="button"
                            class="file-search-toggle"
                            aria-label="Search files"
                            aria-expanded="false">
                        <span class="dashicons dashicons-search"></span>
                    </button>
                    <div class="file-search-field" style="display:none">
                        <input type="text"
                               class="file-search-input"
                               placeholder="Search files"
                               autocomplete="off"
                               aria-label="Search files">
                        <button type="button"
                                class="file-search-clear"
                                aria-label="Clear search"
                                style="display:none">
                            <span class="dashicons dashicons-no-alt"></span>
                        </button>
                    </div>
                    <span class="file-search-empty" style="display:none">No matches</span>
                </div>
            @endif

            <div class="file-previews {{ count($currentFiles()) > 2 ? 'has-more' : '' }}" data-visible="6" data-increment="20">
                @foreach($currentFiles() as $file)
                    <div class="file-preview-item" data-file-id="{{ $file['id'] }}">
                        <div class="file-preview-image"
                             data-file-id="{{ $file['id'] }}"
                             @if($isImage($file)) data-image-url="{!! esc_url($file['url']) !!}" @endif
                             data-file-url="{!! esc_url($file['url']) !!}"
                             data-file-type="{{ $file['mime_type'] ?? '' }}"
                             data-file-name="{{ $file['name'] }}"
                             data-file-size="{{ $file['size'] ?? 0 }}"
                             data-title="{{ $file['title'] ?? '' }}"
                             data-description="{{ $file['description'] ?? '' }}">

                            @if($isImage($file))
                                <img src="{!! esc_url($file['url']) !!}" alt="{{ $file['title'] ?? $file['name'] }}">
                            @else
                                <div class="file-preview-icon">
                                    <span class="dashicons {{ $fileIcon($file['mime_type'] ?? '') }}"></span>
                                </div>
                            @endif

                            <button type="button"
                                    class="file-preview-remove"
                                    data-file-id="{{ $file['id'] }}"
                                    title="Remove">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>

                            <a href="{!! esc_url($file['url']) !!}"
                               class="file-preview-download"
                               download="{{ $file['name'] }}"
                               title="Download">
                                <span class="dashicons dashicons-download"></span>
                            </a>
                        </div>
                        <div class="file-info">
                            <span class="file-name">{{ $file['title'] ?? $file['name'] }}</span>
                            <span class="dashicons dashicons-edit file-name-edit-icon"
                                  role="button"
                                  tabindex="0"
                                  data-file-id="{{ $file['id'] }}"
                                  title="Edit name"></span>
                        </div>
                    </div>
                @endforeach
            </div>

            @if(count($currentFiles()) > 2)
                <button type="button" class="file-previews-toggle">
                    <span class="toggle-text">More</span>
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
            @endif
        </div>

        @include('admin.components.partials.field-error')

    </div>
</div>

{{-- Hidden templates cloned by file-upload.js. --}}

<template id="tmpl-file-preview-image">
    <div class="file-preview-item" data-file-id="__FILE_ID__">
        <div class="file-preview-image"
             data-file-id="__FILE_ID__"
             data-image-url="__URL__"
             data-file-url="__URL__"
             data-file-type="__FILE_TYPE__"
             data-file-name="__FILE_NAME__"
             data-file-size="__FILE_SIZE__"
             data-title=""
             data-description="">
            <img src="__URL__" alt="__FILE_NAME__">
            <button type="button" class="file-preview-remove" data-file-id="__FILE_ID__" title="Remove">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
            <a href="__URL__" class="file-preview-download" download="__FILE_NAME__" title="Download">
                <span class="dashicons dashicons-download"></span>
            </a>
        </div>
        <div class="file-info">
            <span class="file-name">__FILE_NAME__</span>
            <span class="dashicons dashicons-edit file-name-edit-icon"
                  role="button"
                  tabindex="0"
                  data-file-id="__FILE_ID__"
                  title="Edit name"></span>
        </div>
    </div>
</template>

<template id="tmpl-file-preview-generic">
    <div class="file-preview-item" data-file-id="__FILE_ID__">
        <div class="file-preview-image"
             data-file-id="__FILE_ID__"
             data-file-url="__URL__"
             data-file-type="__FILE_TYPE__"
             data-file-name="__FILE_NAME__"
             data-file-size="__FILE_SIZE__"
             data-title=""
             data-description="">
            <div class="file-preview-icon">
                <span class="dashicons __ICON_CLASS__"></span>
            </div>
            <button type="button" class="file-preview-remove" data-file-id="__FILE_ID__" title="Remove">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
            <a href="__URL__" class="file-preview-download" download="__FILE_NAME__" title="Download">
                <span class="dashicons dashicons-download"></span>
            </a>
        </div>
        <div class="file-info">
            <span class="file-name">__FILE_NAME__</span>
            <span class="dashicons dashicons-edit file-name-edit-icon"
                  role="button"
                  tabindex="0"
                  data-file-id="__FILE_ID__"
                  title="Edit name"></span>
        </div>
    </div>
</template>

<template id="tmpl-file-previews-toggle">
    <button type="button" class="file-previews-toggle">
        <span class="toggle-text">More</span>
        <span class="dashicons dashicons-arrow-down-alt2"></span>
    </button>
</template>

<template id="tmpl-file-upload-prompt">
    @include('admin.components.partials.file-upload-prompt', [
        'multiple' => $multiple,
    ])
</template>

{{-- Per-file upload tile. JS sets the name, toggles is-image/is-doc
     for the thumbnail vs icon, eases the ring via --pct, and moves
     between is-uploading / is-finishing / is-error states. --}}
<template id="tmpl-file-upload-tile">
    <div class="file-upload-tile is-uploading">
        <div class="file-upload-tile__media">
            <img class="file-upload-tile__thumb" src="" alt="">
            <div class="file-upload-tile__icon">
                <span class="dashicons"></span>
            </div>
            <div class="file-upload-tile__overlay">
                <div class="file-upload-tile__ring"></div>
                <span class="dashicons dashicons-warning file-upload-tile__err-icon"></span>
            </div>
        </div>
        <div class="file-upload-tile__info">
            <span class="file-upload-tile__name"></span>
            <span class="file-upload-tile__status"></span>
        </div>
        <div class="file-upload-tile__actions">
            <button type="button" class="button button-small file-upload-tile__retry">Retry</button>
            <button type="button" class="button button-small button-link-delete file-upload-tile__dismiss">Dismiss</button>
        </div>
    </div>
</template>

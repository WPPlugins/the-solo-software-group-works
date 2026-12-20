<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/email-editor.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The email editor: Write, HTML and Preview over one stored field.

    Nothing stored is printed as markup. The blocks ride in
    data-blocks as JSON, and email-editor.js draws each from its
    parts with its own elements. The textarea in the HTML pane is
    the field autosave watches in every view; the Write view keeps
    it in step.

    The wrapper keeps the class and the data-category the Insert
    Field scripts read (merge-tag-insert.js).

    Variables from EmailEditor.php:
      $model    (object) the record
      $tags     (array) grouped merge tags for the picker
      $name     (string) the body field
      $category (string) the record's category, for the tag warning
      $rows     (int) the HTML view's height in rows
      $compose  (bool) the email modal's: Write alone, no Insert Field
      $previewHint (string) the line under the Preview
      $blocks() (array) the stored body as blocks
      $adds()   (array) palette key => label, Insert's rows
      $icon($key) (string) the dashicon a row of Insert wears
      $insertId() (string) the Insert menu's id
      $signatureBlocks() (array) the email modal's signature as blocks
      $colors() (array) variant => label
    Slots:
      $corner   drawn in the Write view's bottom-right corner, over
                the canvas: the email modal's AI Fix (MAIL.md,
                decision 173)
      $after    drawn under the editor
--}}

<div class="tssg-message-editor-wrap tssg-email-editor"
     data-category="{{ $category }}"
     data-field-name="{{ $name }}"
     data-blocks="{{ wp_json_encode($blocks()) }}"
     @if($signatureBlocks() !== []) data-ee-signature="{{ wp_json_encode($signatureBlocks()) }}" @endif>

    <div class="tssg-editor-header">
        <label class="field-label">
            <strong>Body</strong>
        </label>

        <div class="tssg-editor-tabs" @if($compose) hidden @endif>
            <button type="button"
                    class="tssg-editor-tab is-active"
                    data-tab="visual">
                Write
            </button>
            <button type="button"
                    class="tssg-editor-tab"
                    data-tab="raw">
                HTML
            </button>
            <button type="button"
                    class="tssg-editor-tab"
                    data-tab="preview">
                Preview
            </button>
        </div>
    </div>

    <div class="tssg-editor-toolbar tssg-ee-toolbar">
        <div class="tssg-ee-tools" data-ee-visual-only>
            <button type="button"
                    class="tssg-ee-tool"
                    data-ee-tool="bold"
                    aria-label="Bold"
                    title="Bold">
                <span class="dashicons dashicons-editor-bold"></span>
            </button>
            <button type="button"
                    class="tssg-ee-tool"
                    data-ee-tool="italic"
                    aria-label="Italic"
                    title="Italic">
                <span class="dashicons dashicons-editor-italic"></span>
            </button>
            <button type="button"
                    class="tssg-ee-tool"
                    data-ee-tool="link"
                    aria-label="Link"
                    title="Link">
                <span class="dashicons dashicons-admin-links"></span>
            </button>

            {{-- Insert: a block after the one the caret is in --}}
            <div class="tssg-ee-insert" data-ee-insert>
                <button type="button"
                        class="tssg-ee-tool"
                        data-ee-insert-open
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-controls="{{ $insertId() }}"
                        aria-label="Insert"
                        title="Insert">
                    <span class="dashicons dashicons-plus-alt2"></span>
                </button>
                <div class="tssg-ee-insert-menu" id="{{ $insertId() }}" role="menu" aria-label="Insert" data-ee-insert-menu hidden>
                    @foreach($adds() as $key => $addLabel)
                        <button type="button"
                                class="tssg-ee-insert-item"
                                role="menuitem"
                                tabindex="-1"
                                data-ee-add="{{ $key }}">
                            <span class="dashicons {{ $icon($key) }}" aria-hidden="true"></span>
                            <span>{{ $addLabel }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        @unless($compose)
            <x-tssg.merge-tag-picker
                :tags="$tags"
                :target="$name"
            />
        @endunless
    </div>

    {{-- Where a link leads, opened by the Link tool --}}
    <div class="tssg-ee-linkbar" data-ee-linkbar hidden>
        <label class="tssg-ee-field">
            <span class="tssg-ee-field-label">Link address</span>
            <input type="text"
                   class="tssg-ee-input"
                   data-ee-link-address
                   inputmode="url"
                   autocomplete="off"
                   autocapitalize="off"
                   spellcheck="false"
                   placeholder="https://">
        </label>
        <div class="tssg-ee-linkbar-actions">
            <button type="button" class="tssg-ee-pill" data-ee-link="apply">Apply</button>
            <button type="button" class="tssg-ee-pill" data-ee-link="remove">Remove link</button>
            <button type="button" class="tssg-ee-pill" data-ee-link="cancel">Cancel</button>
        </div>
    </div>

    {{-- Write --}}
    <div class="tssg-editor-pane is-active"
         data-pane="visual">

        <div class="tssg-ee-write">
            <div class="tssg-ee-canvas" data-ee-canvas></div>
            {{ $corner ?? '' }}
        </div>

        <p class="tssg-ee-status" data-ee-status role="status" hidden></p>
    </div>

    {{-- HTML --}}
    <div class="tssg-editor-pane"
         data-pane="raw"
         hidden>

        <x-tssg.textarea
            :model="$model"
            :name="$name"
            label=""
            placeholder="Write your email body here.
Use {tags} for dynamic content."
            :rows="$rows"
        />
    </div>

    {{-- Preview --}}
    <div class="tssg-editor-pane"
         data-pane="preview"
         hidden>

        <p class="tssg-ee-preview-subject" data-ee-preview-subject hidden></p>

        <div class="tssg-email-preview"
             data-ee-preview>
            <p class="tssg-preview-empty">
                No content to preview yet.
            </p>
        </div>

        <p class="tssg-ee-preview-hint">{{ $previewHint }}</p>
    </div>

    {{-- A field nobody knows, named under whichever view is up
         (populated by merge-tag-insert.js) --}}
    <div class="tssg-tag-context-warn"
         id="tssg-tag-context-warn"
         hidden>
    </div>

    {{ $after ?? '' }}

    {{-- A block's frame: its content and its own tools --}}
    <template data-ee-template="block">
        <div class="tssg-ee-block">
            <div class="tssg-ee-content"></div>
            <div class="tssg-ee-block-tools">
                <button type="button" class="tssg-ee-tool" data-ee-act="row-add" aria-label="Add a row" title="Add a row" hidden>
                    <span class="dashicons dashicons-plus-alt2"></span>
                </button>
                <button type="button" class="tssg-ee-tool" data-ee-act="row-remove" aria-label="Remove this row" title="Remove this row" hidden>
                    <span class="dashicons dashicons-minus"></span>
                </button>
                <button type="button" class="tssg-ee-tool" data-ee-act="edit-html" aria-label="Edit as HTML" title="Edit as HTML" hidden>
                    <span class="dashicons dashicons-editor-code"></span>
                </button>
                <button type="button" class="tssg-ee-tool" data-ee-act="up" aria-label="Move up" title="Move up">
                    <span class="dashicons dashicons-arrow-up-alt2"></span>
                </button>
                <button type="button" class="tssg-ee-tool" data-ee-act="down" aria-label="Move down" title="Move down">
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
                <button type="button" class="tssg-ee-tool tssg-ee-tool-danger" data-ee-act="delete" aria-label="Delete" title="Delete">
                    <span class="dashicons dashicons-trash"></span>
                </button>
            </div>
        </div>
    </template>

    {{-- A button's own fields --}}
    <template data-ee-template="fields-button">
        <div class="tssg-ee-fields">
            <label class="tssg-ee-field">
                <span class="tssg-ee-field-label">Leads to</span>
                <input type="text"
                       class="tssg-ee-input"
                       data-ee-set="url"
                       inputmode="url"
                       autocomplete="off"
                       autocapitalize="off"
                       spellcheck="false"
                       placeholder="https:// or a field such as {portal_link}">
            </label>
            <label class="tssg-ee-field">
                <span class="tssg-ee-field-label">Color</span>
                <select class="tssg-ee-input" data-ee-set="variant">
                    <option value="" data-ee-as-written hidden>As written</option>
                    @foreach($colors() as $variant => $colorLabel)
                        <option value="{{ $variant }}">{{ $colorLabel }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </template>

    {{-- A picture's own fields --}}
    <template data-ee-template="fields-image">
        <div class="tssg-ee-fields">
            <div class="tssg-ee-field">
                <button type="button" class="tssg-ee-pill" data-ee-act="upload">Upload a picture</button>
                <input type="file"
                       class="tssg-ee-file"
                       data-ee-file
                       accept="image/jpeg,image/png"
                       hidden>
                <span class="tssg-ee-field-note" data-ee-upload-note>JPEG or PNG.</span>
            </div>
            <label class="tssg-ee-field">
                <span class="tssg-ee-field-label">Picture address</span>
                <input type="text"
                       class="tssg-ee-input"
                       data-ee-set="src"
                       inputmode="url"
                       autocomplete="off"
                       autocapitalize="off"
                       spellcheck="false"
                       placeholder="https://">
            </label>
            <label class="tssg-ee-field">
                <span class="tssg-ee-field-label">Description, for a reader who cannot see it</span>
                <input type="text"
                       class="tssg-ee-input"
                       data-ee-set="alt"
                       autocomplete="off">
            </label>
            <label class="tssg-ee-field" data-ee-when="link">
                <span class="tssg-ee-field-label">Leads to</span>
                <input type="text"
                       class="tssg-ee-input"
                       data-ee-set="link"
                       inputmode="url"
                       autocomplete="off"
                       autocapitalize="off"
                       spellcheck="false"
                       placeholder="https://">
            </label>
        </div>
    </template>

    {{-- A callout's own field --}}
    <template data-ee-template="fields-panel">
        <div class="tssg-ee-fields">
            <label class="tssg-ee-field">
                <span class="tssg-ee-field-label">Color</span>
                <select class="tssg-ee-input" data-ee-set="variant">
                    <option value="" data-ee-as-written hidden>As written</option>
                    @foreach($colors() as $variant => $colorLabel)
                        <option value="{{ $variant }}">{{ $colorLabel }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </template>
</div>

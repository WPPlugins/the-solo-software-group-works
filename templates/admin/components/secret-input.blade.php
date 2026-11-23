<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/secret-input.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A saved key is its last four in words, with Replace and, where the
     key may be removed, Remove; its field is empty and hidden until
     Replace opens it, with Cancel beside it. A field with no saved key is
     the field and Show alone. The input opts out of password managers, so
     a save never raises a save-credential prompt. secret-input.js moves
     between the two, asks before Remove and repaints the line after a
     save. --}}
<div class="tssg-secret" data-secret-saved="{{ $saved ? '1' : '0' }}">
    <p class="tssg-secret-saved" @unless($saved) hidden @endunless>
        <span class="tssg-secret-saved-text">Saved<span class="tssg-secret-ends-line" @if($ends === '') hidden @endif>, ends in <span class="tssg-secret-ends">{{ $ends }}</span></span></span>
        <button type="button"
                class="tssg-link tssg-secret-replace"
                aria-controls="{{ $id }}"
                aria-expanded="false"
                aria-label="{{ $replaceLabel() }}"
                @unless($replaceable) hidden @endunless>Replace</button>
        @if($removeName)
            <button type="button"
                    class="tssg-link tssg-secret-remove"
                    data-remove-question="{{ $removeQuestion() }}"
                    aria-label="{{ $removeLabel() }}">Remove</button>
        @endif
    </p>

    <div class="tssg-secret-entry" @if($saved) hidden @endif>
        <input type="password"
               id="{{ $id }}"
               @if($name) name="{{ $name }}" @endif
               value=""
               autocomplete="off"
               spellcheck="false"
               data-lpignore="true"
               data-1p-ignore
               data-bwignore
               data-save-when-left
               @if($placeholder) placeholder="{{ $placeholder }}" @endif
               @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif
               class="{{ $inputClass }} @if($autosaveKey) autosave-setting @endif">

        @if($reveal)
            <button type="button"
                    class="tssg-btn-inline tssg-reveal-toggle"
                    data-target="{{ $id }}"
                    aria-label="Show value"
                    aria-pressed="false">
                Show
            </button>
        @endif

        <button type="button" class="tssg-link tssg-secret-cancel" @unless($saved) hidden @endunless>Cancel</button>
    </div>
</div>

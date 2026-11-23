<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/signature-pad.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Canvas signature pad. The hidden input and self-init are rendered
     only in autosave mode (inputName + autosaveKey set); in manual
     mode the consuming script drives the pad and reads toDataURL().
     Autosave pads start locked; Edit unlocks, Confirm commits and
     re-locks, and Clear is independent. Manual pads stay drawable.
     The canvas is named for a reader. Drawing needs a pointer, so a
     screen that takes a signature offers a typed one beside the pad
     (Type signature instead), and My Profile's falls back to the
     person's display name. --}}

<div class="tssg-signature-pad @if($autoInit) is-locked @endif"
     data-signature-pad
     @if($autoInit) data-signature-pad-autoinit @endif
     @if($height) data-height="{{ $height }}" @endif>

    @if($label !== '')
        <span class="tssg-sig-pad-label">{{ $label }}</span>
    @endif

    <div class="tssg-sig-pad-surface">
        <canvas class="tssg-sig-pad-canvas" role="img" aria-label="{{ $label ?: 'Signature' }}"></canvas>
        <span class="tssg-sig-pad-baseline" aria-hidden="true"></span>
        <span class="tssg-sig-pad-placeholder @if(($value ?? '') !== '') is-hidden @endif" aria-hidden="true">Sign here</span>
        @if($autoInit)
            <button type="button" class="tssg-sig-pad-edit" aria-label="{{ $editLabel }}" title="{{ $editLabel }}">
                <span class="dashicons dashicons-edit"></span>
            </button>
        @endif
        <button type="button" class="tssg-sig-pad-clear" aria-label="{{ $clearLabel }}" title="{{ $clearLabel }}">
            <span class="dashicons dashicons-no-alt"></span>
        </button>
    </div>

    @if($autoInit)
        <button type="button" class="tssg-sig-pad-confirm" hidden>Confirm signature</button>
    @endif

    @if($inputName)
        <input type="hidden"
               name="{{ $inputName }}"
               id="{{ $inputId }}"
               value="{{ $value }}"
               class="tssg-signature-input autosave-setting"
               @if($autosaveKey) data-{{ $saveAttr }}="{{ $autosaveKey }}" @endif>
    @endif
</div>

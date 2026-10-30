<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/html-preview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Sandboxed frame for stored message HTML.

    The bare sandbox attribute is the restriction: adding any
    token to it (allow-scripts above all) reopens what this
    component exists to close.

    srcdoc carries the whole document, so the frame makes no
    request and there is no URL to guess or share.
--}}

@if($hasContent())
    <iframe class="tssg-html-preview"
            sandbox
            referrerpolicy="no-referrer"
            loading="lazy"
            title="Message body preview"
            srcdoc="{{ $document() }}"></iframe>
@endif

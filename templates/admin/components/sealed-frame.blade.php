<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/sealed-frame.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A sandboxed frame for markup the page does not trust.

    The sandbox attribute is the restriction. Bare for Works' own
    stored markup; three tokens for markup from outside, each
    accounted for in SealedFrame's docblock. Adding one to either
    (allow-scripts above all) reopens what this component exists to
    close.

    srcdoc carries the whole document, so the frame makes no request
    and there is no URL to guess or share. A frame the script fits
    to its content loads at once; one of a fixed height may wait
    until it is scrolled to.
--}}

@if($hasContent())
    <iframe {{ $attributes->class(['tssg-sealed-frame', 'tssg-sealed-frame--fit' => $fits()]) }}
            data-sealed-frame
            data-policy="{{ $policy }}"
            @if($fits()) data-fit @endif
            @if($isBare()) sandbox @else sandbox="{{ $sandbox() }}" @endif
            referrerpolicy="no-referrer"
            @if($isBare()) loading="lazy" @endif
            title="{{ $title }}"
            srcdoc="{{ $srcdoc() }}"></iframe>
@endif

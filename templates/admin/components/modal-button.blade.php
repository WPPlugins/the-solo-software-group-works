<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/modal-button.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One press of an overlay's footer (ModalButton): a button in its
    tone, or a link where it leads somewhere.
--}}

@if($href !== '')
<a href="{!! esc_url($href) !!}" {{ $attributes->class($classes()) }}>{{ $slot }}</a>
@else
<button type="{{ $type }}" {{ $attributes->class($classes()) }}>{{ $slot }}</button>
@endif

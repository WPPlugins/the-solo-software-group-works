<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/modal-footer.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    An overlay's presses (ModalFooter): the row of modal buttons at
    its foot, one width and centered, and under it the line slot where
    one is given. Wide, the one press runs across the footer.
    Attributes the caller passes (an id, a data hook, a class) land on
    the footer itself, which a script shows and hides.
--}}

<div {{ $attributes->class(['tssg-modal-footer', 'tssg-modal-footer--wide' => $wide]) }}>
    <div class="tssg-modal-footer__row">
        {{ $slot }}
    </div>
    @isset($line)
        <div class="tssg-modal-footer__line">{{ $line }}</div>
    @endisset
</div>

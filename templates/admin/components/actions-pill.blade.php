<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/actions-pill.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Scroll shortcut to the edit page's Actions panel. Hidden on
    desktop by CSS and removed entirely by actions-pill.js when the
    page has no actions panel to reach.
--}}

<button type="button"
        id="tssg-actions-pill"
        class="tssg-actions-pill"
        aria-label="Jump to actions"
        hidden>
    <x-tssg.icon name="actions" />
</button>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/sections/modals/adjustment-checkbox-tpl.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Hidden template element. JS clones it per line item row when
    entering invoice-adjust mode and stamps data-item-id onto
    the inner checkbox. Single source of truth for the markup --
    no inline-HTML string builder in invoice.js.
--}}

<template id="tssg-adjust-checkbox-tpl">
    <label class="tssg-adjust-checkbox">
        <input type="checkbox" class="tssg-adjust-cb-input" value="">
    </label>
</template>

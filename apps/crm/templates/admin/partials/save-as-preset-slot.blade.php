<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/save-as-preset-slot.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Save as Preset button in the proposal, job, and invoice
    action sidebars; the component embeds its own modal. A separate
    file because presets are a paid module; the free build strips it.

    Variables (from the sidebar's scope): $model
--}}

<x-tssg.save-as-preset-button :model="$model" />

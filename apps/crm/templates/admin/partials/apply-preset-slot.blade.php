<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/apply-preset-slot.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The apply-preset bar at the top of the proposal, job, and invoice
    edit pages. A separate file because presets are a paid module;
    the free build strips it and each page's @includeIf renders
    nothing.

    Variables (from the page's scope): $model, $isLocked
--}}

<x-tssg.apply-preset-bar :model="$model" :is-locked="$isLocked ?? false" />

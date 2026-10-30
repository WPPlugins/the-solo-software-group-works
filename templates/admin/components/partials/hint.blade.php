<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/hint.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Reusable field hint partial.
    Include at the bottom of any field component blade that uses HasHint.

    Usage:
        @include('admin.components.partials.hint')

    Expects $hasHint() and $hint from the parent component scope.
    Renders nothing when no hint is set.
--}}

@if($hasHint())
    <span class="field-hint">{{ $hint }}</span>
@endif

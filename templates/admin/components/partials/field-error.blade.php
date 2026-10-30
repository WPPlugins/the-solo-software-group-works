<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/partials/field-error.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Reusable error/warning/info message partial.
    Include at the bottom of any field component blade that uses HasValidationError.

    Usage:
        @include('admin.components.partials._field-error')

    Expects $error() to be available from the parent component scope.
    Renders nothing if $error() returns null.

    JS also targets this slot — it injects a matching <span> here dynamically
    during autosave. Class names must stay in sync with validation.js:
        .field-message
        .field-message--error
        .field-message--warning
        .field-message--info
--}}

@if($error())
    <span class="field-message field-message--{{ $error()->level }}" role="alert">
        {{ $error()->message }}
    </span>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/section.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Backward-compatible enhancement: collapsible=false
     (default) renders identically to the prior version.
     collapsible=true wraps the body and adds the
     is-collapsible marker class so section-collapse.js
     and section-collapse.css activate.

     wrapperClass() returns the resolved class string so
     callers can pass :initialCollapsed="true" to set the
     starting collapsed state. A class the caller passes (a
     subsection marker, say) merges into the same attribute
     rather than printing a second class attribute, which the
     browser would drop.

     A section for a feature this build does not carry renders
     nothing. One it carries but the license does not cover keeps
     its header and swaps the body for the lock note, which lives
     in a strip-listed partial so the free build never ships it. --}}

@if($carried)
<div {{ $attributes->class([$wrapperClass()]) }}
     @if($id) id="{{ $id }}" @endif>

    @if($title || isset($titleActions))
        <div class="section-header">
            @if($title)
                <h3 class="section-title">{{ $title }}</h3>
            @endif
            @if($hint)
                <p class="section-hint">{{ $hint }}</p>
            @endif
            {{ $titleActions ?? '' }}
        </div>
    @endif

    @if($locked)
        @includeIf('admin.partials.license-locked-slot', ['feature' => $feature])
    @elseif($collapsible)
        <div class="section-body">
            {{ $slot }}
        </div>
    @else
        {{ $slot }}
    @endif

</div>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/char-counter.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Live character counter for textareas.
    JS updates .tssg-char-current on every keystroke.

    Variables from CharCounter.php:
      $target   (string) textarea field name
      $selector (string|null) a selector instead of the field name
      $current  (int) initial char count
      $warn     (int) yellow threshold
      $max      (int) red threshold
      $near     (int|null) where a quiet counter appears
      $segments (bool) the SMS shape: the limit is one segment
      $quiet    (bool) hidden until near
--}}

<div class="tssg-char-counter {{ $statusClass() }}"
     data-target="{{ $target }}"
     @if($selector) data-selector="{{ $selector }}" @endif
     data-warn="{{ $warn }}"
     data-max="{{ $max }}"
     @if($near !== null) data-near="{{ $near }}" @endif
     data-segments="{{ $segments ? '1' : '0' }}">
    <span class="tssg-char-current">
        {{ $current }}
    </span>
    /
    <span class="tssg-char-limit">
        {{ $limit() }}
    </span>
    characters
    @if($segments && $current > $warn)
        <span class="tssg-char-segments">
            ({{ ceil($current / $warn) }} segments)
        </span>
    @endif
</div>

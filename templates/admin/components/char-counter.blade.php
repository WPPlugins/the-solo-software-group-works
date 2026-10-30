<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/char-counter.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Live character counter for textareas.
    JS updates .tssg-char-current on every keystroke.

    Variables from CharCounter.php:
      $target  (string) textarea field name
      $current (int) initial char count
      $warn    (int) yellow threshold
      $max     (int) red threshold
--}}

<div class="tssg-char-counter {{ $statusClass() }}"
     data-target="{{ $target }}"
     data-warn="{{ $warn }}"
     data-max="{{ $max }}">
    <span class="tssg-char-current">
        {{ $current }}
    </span>
    /
    <span class="tssg-char-limit">
        {{ $warn }}
    </span>
    characters
    @if($current > $warn)
        <span class="tssg-char-segments">
            ({{ ceil($current / $warn) }} segments)
        </span>
    @endif
</div>

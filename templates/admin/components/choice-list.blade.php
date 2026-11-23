<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/choice-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The group around a list of Choice rows: a radiogroup named by
    the heading that asks the question, or by a label of its own.

    Variables from ChoiceList.php:
      $labelledBy, $label
--}}

<div {{ $attributes->merge(['class' => 'tssg-choice-list']) }}
     role="radiogroup"
     @if($labelledBy) aria-labelledby="{{ $labelledBy }}" @elseif($label) aria-label="{{ $label }}" @endif>
    {{ $slot }}
</div>

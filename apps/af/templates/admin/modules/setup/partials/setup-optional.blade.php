<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/setup-optional.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The line under an optional step's title (modules/setup.md 4):
    that the step is optional, and where the same thing is done
    later, so nobody takes a step for something Books needs before
    it can be used. Every step after Chart carries it.

    Variables:
      $later (string) where it is done later: "on the Banking page"
--}}

<p class="tssg-setup-optional">
    <span class="tssg-badge tssg-setup-optional__pill">Optional</span>
    Do it here, or skip it and do it later {{ $later }}.
</p>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/html-preview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A stored message body in the sealed frame, under the policy for
    Works' own markup: a bare sandbox, a fixed height, and the class
    messaging.css sizes it by. An empty body draws nothing.
--}}

<x-tssg.sealed-frame :html="$html"
                     title="Message body preview"
                     policy="own"
                     class="tssg-html-preview" />

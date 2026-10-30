<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/send-feedback.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-send-feedback"
     @if($id ?? null) id="{{ $id }}" @endif
     style="display:none">
    <span class="tssg-send-feedback-msg"></span>
</div>

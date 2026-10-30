<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/info-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.sidebar-panel :title="$title" :id="$id">
    <div class="tssg-info-grid">
        {{ $slot }}
    </div>
</x-tssg.sidebar-panel>

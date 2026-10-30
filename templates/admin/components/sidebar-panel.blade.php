<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/sidebar-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-sidebar-panel"
     @if($id) id="{{ $id }}" @endif
     @if($isActionsPanel()) data-actions-anchor @endif
     @foreach($dataAttrs as $key => $val) data-{{ $key }}="{{ $val }}" @endforeach
     {{ $attributes }}>
    <div class="tssg-sidebar-panel-body">
        <h3 class="tssg-sidebar-panel-title">{{ $title }}</h3>

        @if($description)
            <p class="tssg-sidebar-description">{{ $description }}</p>
        @endif

        @if($layout === 'actions')
            <div class="tssg-sidebar-actions">{{ $slot }}</div>
        @else
            {{ $slot }}
        @endif

        @if($tip)
            <p class="tssg-sidebar-tip">{{ $tip }}</p>
        @endif
    </div>
</div>

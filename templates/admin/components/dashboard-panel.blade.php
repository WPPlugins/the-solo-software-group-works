<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/dashboard-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Rendered by TSSG\Works\Components\DashboardPanel: one dashboard
    panel, already drawn, in the frame the dashboard orders it by.
    A movable panel carries its key and its place in the app's
    default order, and a bar that stays hidden until the person
    arranges the dashboard: then the bar stands in for the panel,
    the line item's handle beside the panel's name, so every panel
    is one short row and the whole list fits a phone's screen. The
    handle is a keyboard control too: focused, Alt with Up or Down
    moves the panel and saves the order as a drop does
    (dashboard-arrange.js through TSSGLineItems.bindDragDrop).
--}}

<div class="tssg-dashboard-panel{{ $pinned ? ' tssg-dashboard-panel--pinned' : '' }}"
     data-panel="{{ $key }}"
     @unless($pinned) data-default="{{ $default }}" @endunless>

    @unless($pinned)
        <div class="tssg-dashboard-panel__bar">
            <span class="tssg-dashboard-panel__grip dashicons dashicons-menu"
                  role="button"
                  tabindex="0"
                  aria-label="{{ sprintf(__('Move %s', 'the-solo-software-group-works'), $label) }}"
                  aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
                  title="{{ __('Drag to reorder, or use Alt with the arrow keys', 'the-solo-software-group-works') }}"></span>
            <span class="tssg-dashboard-panel__label">{{ $label }}</span>
        </div>
    @endunless

    <div class="tssg-dashboard-panel__body">
        {{ $body }}
    </div>
</div>

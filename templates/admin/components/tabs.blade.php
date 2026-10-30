<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/tabs.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="tssg-tabs" id="{{ $id }}" data-url-sync="{{ $syncUrl ? '1' : '0' }}">
    <!-- Tab Navigation -->
    <nav class="tssg-tabs-nav">
        @foreach($tabs as $key => $label)
            <button 
                type="button"
                class="tssg-tab-button {{ $active === $key ? 'active' : '' }}"
                data-tab="{{ $key }}"
                aria-selected="{{ $active === $key ? 'true' : 'false' }}"
                role="tab">
                {{ $label }}
            </button>
        @endforeach
    </nav>

    <!-- Tab Content Panels -->
    <div class="tssg-tabs-content">
        @foreach($tabs as $key => $label)
            <div 
                class="tssg-tab-panel {{ $active === $key ? 'active' : '' }}"
                data-panel="{{ $key }}"
                role="tabpanel"
                @if($active !== $key) hidden @endif>
                @if(isset($$key))
                    {{ $$key }}
                @elseif(isset($panels[$key]))
                    @includeIf($panels[$key], $panelData[$key] ?? [])
                @endif
            </div>
        @endforeach
    </div>
</div>

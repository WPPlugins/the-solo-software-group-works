<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/paginated-search.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<div class="search-box">
    <div class="search-input-wrapper">
        <!-- Search input -->
        <input 
            type="text" 
            id="{{ $inputId }}"
            class="tssg-search-input"
            placeholder="{{ $placeholder }}" 
            aria-label="{{ $placeholder }}"
            value="{{ $currentSearch }}"
            autocomplete="off"
        />
        
        <!-- Clear 'x' -->
        @if($currentSearch !== '')
            <button 
              type="button" 
              class="search-clear-icon" 
              title="Clear search (ESC)">
                ×
            </button>
        @endif
    </div>
</div>
<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/list-nav.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One row above the search field: model tabs first, then links to
    related lists. Both groups scroll together as a single strip, so
    neither wraps to a second row on a phone.
--}}

@if($hasAnything())
    <nav class="tssg-list-nav tssg-scroll-strip" aria-label="{{ $ariaLabel }}">

        @if($hasTabs())
            <span class="tssg-list-nav-tabs">
                @foreach($tabs as $key => $tab)
                    <a href="{!! esc_url($tabUrl($key)) !!}"
                       class="tssg-list-tab {{ $isActive($key) ? 'is-active' : '' }}"
                       data-tab="{{ $key }}"
                       @if(!empty($tab['modelClass']))
                           data-model-class="{{ $tab['modelClass'] }}"
                       @endif
                       aria-current="{{ $isActive($key) ? 'page' : 'false' }}">
                        {{ $tabLabel($key, $tab) }}
                        <span class="tssg-list-tab-count">{{ $tabCount($key) }}</span>
                    </a>
                @endforeach
            </span>
        @endif

        @if($hasPills())
            <span class="tssg-list-nav-pills">
                @foreach($pills as $pill)
                    @if(!empty($pill['slug']))
                        <a href="{!! esc_url($pillUrl($pill)) !!}"
                           class="tssg-log-pill {{ !empty($pill['tone']) ? 'tssg-log-pill-' . $pill['tone'] : '' }}">
                            {{ $pill['label'] }}
                            <span class="tssg-log-pill-count">
                                {{ $pill['count'] ?? 0 }}
                            </span>
                        </a>
                    @endif
                @endforeach
            </span>
        @endif

    </nav>
@endif

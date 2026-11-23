<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/books-glance-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The At a glance row (BooksGlancePanel): three figures, each a link
    to the list behind it, on the shelf the dashboard's widgets share.

    Variables: $canShow, $tiles
--}}

@if($canShow)
    <section class="tssg-books-glance" aria-label="Books at a glance">
        @foreach($tiles as $tile)
            <a href="{!! esc_url($tile['url']) !!}" class="tssg-books-glance__tile is-{{ $tile['tone'] }}">
                <span class="tssg-books-glance__label">{{ $tile['label'] }}</span>
                <span class="tssg-books-glance__value">{{ $tile['value'] }}</span>
                <span class="tssg-books-glance__sub">{{ $tile['sub'] }}</span>
            </a>
        @endforeach
    </section>
@endif

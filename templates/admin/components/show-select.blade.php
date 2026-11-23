<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/show-select.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A page's own choice of what it shows (ShowSelect): a GET form on
     the page's address, the label over the select as a filter is
     drawn, submitted on change by paginated-search.js and by its Show
     button without script. With form false the field is drawn alone,
     inside a toolbar that is the form and submits it. --}}

@if($form)
    <form method="get"
          action="{!! esc_url(admin_url('admin.php')) !!}"
          class="tssg-show-select">
        <input type="hidden" name="page" value="{{ $page }}">
        @foreach($params as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach

        @include('admin.components.partials.show-select-field')

        <noscript>
            <button type="submit" class="tssg-btn tssg-btn-secondary">Show</button>
        </noscript>
    </form>
@else
    <div class="tssg-show-select tssg-show-select--field">
        @include('admin.components.partials.show-select-field')
    </div>
@endif

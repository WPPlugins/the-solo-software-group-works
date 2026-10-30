<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/related-records-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client sidebar panel: recent proposals, jobs, and invoices.
    Each group shows up to four records, then links to the full
    module list. data-related-group drives the per-module header
    accent in related-records.css.

    Data from RelatedRecordsPanel component:
      $groups  array of group structures (RelatedRecordsService)
--}}

@if(!empty($groups))
    <x-tssg.sidebar-panel title="Related">
        @foreach($groups as $group)
            <div class="tssg-related-group" data-related-group="{{ $group['key'] }}">
                @include('admin.modules.client.partials.related-records-group', ['group' => $group])
            </div>
        @endforeach
    </x-tssg.sidebar-panel>
@endif

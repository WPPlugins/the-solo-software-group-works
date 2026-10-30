<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/activity-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.sidebar-panel title="Activity"
    id="tssg-activity-panel"
    :data-attrs="[
        'model-class' => $modelClass ?? '',
        'model-id'    => $modelId ?? 0,
    ]">

    @if(!empty($activity))
        <div class="tssg-activity-timeline">
            @foreach($activity as $event)
                <div class="tssg-activity-entry">
                    <div class="tssg-activity-dot"></div>
                    <div class="tssg-activity-content">
                        <span class="tssg-activity-desc">
                            {{ $event->linkedDescription() }}
                        </span>
                        <span class="tssg-activity-meta">
                            {{ $event->linkedActorName() }}
                            &middot;
                            {{ $formatEventDate($event->created_at) }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <p class="tssg-sidebar-empty-state">{{ $emptyText }}</p>
    @endif

</x-tssg.sidebar-panel>

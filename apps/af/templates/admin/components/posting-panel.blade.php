<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/posting-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Posting panel on the three editors (PostingPanel): the state
    in its four words, the entry behind it, Opening balance with the
    day its entry carries for a bill from before the Books start
    date, Post now while a posting waits, the two refresh attributes
    core's activity-refresh.js reads to redraw it, and the three
    expenses.js reads to post what was saved as the page is left.
--}}

<x-tssg.sidebar-panel title="Posting"
                      id="tssg-posting-panel"
                      :data-attrs="['panel-refresh' => $action, 'model-id' => $modelId, 'post-action' => $postAction, 'post-on-leave' => $postOnLeave ? '1' : '0', 'post-waiting' => $postWaiting ? '1' : '0']"
                      description="What stands in the books for this {{ $noun }}.">
    @if(!$ready)
        <p class="tssg-sidebar-empty-state">Books isn't set up yet, so nothing has posted.</p>
    @else
        <div class="tssg-info-grid">
            <x-tssg.info-item label="State" type="badge" :badge-class="$badgeClass()" :value="$state" />
            @if($opening)
                <x-tssg.info-item label="Posts as" :value="$postsAs" :full-width="true" />
            @endif
            @if($reference !== '')
                <x-tssg.info-item label="Entry" :value="$reference" :link="$entryUrl" />
                <x-tssg.info-item label="Dated" :value="$entryDate" />
            @endif
        </div>
        <p class="tssg-sidebar-description">{{ $note }}</p>
        @if($showPostNow)
            <button type="button"
                    class="tssg-btn tssg-btn-secondary tssg-posting-post-now"
                    data-post-action="{{ $postAction }}"
                    data-model-id="{{ $modelId }}">
                <span class="dashicons dashicons-update"></span>
                Post now
            </button>
        @endif
    @endif
</x-tssg.sidebar-panel>

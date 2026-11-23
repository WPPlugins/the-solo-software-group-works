<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setup-checklist.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered by TSSG\Works\Components\SetupChecklist. The
    component computes visibility and the rows; this view
    renders nothing once every row is complete or the card
    is dismissed, unless an update failure stands. A dismissed
    card shown for that failure ($upgradeOnly) carries only the
    update row and no dismiss button. Uses the shared notice
    shell and the generic dismissible hook (key: setup_checklist).
--}}

@if($visible)
    <div class="tssg-notice tssg-notice-info tssg-setup-checklist"
         data-dismissible-root
         data-dismissible-key="setup_checklist">

        <div class="tssg-notice-title">
            <span class="dashicons dashicons-yes-alt"></span>
            <strong>{{ $upgradeOnly ? __('Finish the plugin update', 'the-solo-software-group-works') : __('Finish setting up', 'the-solo-software-group-works') }}</strong>
        </div>

        <ul class="tssg-setup-checklist-rows">
            @foreach($items as $row)
                {{-- A row's label names what done looks like, and its
                     mark says whether it is; the words after it are
                     the mark's, for a reader who does not see it. --}}
                <li class="tssg-setup-checklist-row {{ $row['complete'] ? 'is-complete' : '' }}"
                    data-check-key="{{ $row['key'] }}">
                    <span class="dashicons {{ $row['complete'] ? 'dashicons-yes-alt' : 'dashicons-marker' }}" aria-hidden="true"></span>
                    @if($row['complete'])
                        <span class="tssg-setup-checklist-label">{{ $row['label'] }}</span>
                    @else
                        <a class="tssg-setup-checklist-label"
                           href="{!! esc_url($row['url']) !!}">{{ $row['label'] }}</a>
                    @endif
                    <span class="screen-reader-text">{{ $row['complete'] ? __('Done', 'the-solo-software-group-works') : __('Not done yet', 'the-solo-software-group-works') }}</span>
                </li>
            @endforeach
        </ul>

        @unless($upgradeOnly)
            <button type="button"
                    class="tssg-notice-dismiss"
                    data-dismissible-action="dismiss">
                {{ __("I'll finish later, dismiss", 'the-solo-software-group-works') }}
            </button>
        @endunless
    </div>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/correspondence.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Conversation panel (MAIL.md, Part 11, and decisions 211 and
    212). The component draws nothing for a person who may not open
    the record, and leaves out every email from a mailbox they may not
    open, so everything here is theirs to read. A conversation is one
    row, the whole row a link where the viewer may open it: who and
    when, then the subject and how many emails it holds, with the
    unread dot before who. The newest three show; See all leads to the
    Mail page narrowed to the record, or in the free edition shows the
    rest in place (correspondence.js). The automatic emails and the
    texts are each one line with their count, opened in place. The
    panel's data attributes are what the script redraws it by after an
    email or a send leaves.
--}}

<x-tssg.sidebar-panel :title="$title" :data-attrs="$dataAttrs()">
    <div class="tssg-correspondence">

        @if($canSend)
            <div class="tssg-btn-row tssg-btn-row--wide tssg-correspondence-head">
                <button type="button"
                        class="tssg-btn tssg-btn-primary"
                        data-correspondence-send
                        data-model="{{ $modelClass }}"
                        data-id="{{ $modelId }}">
                    <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                    Send Email
                </button>
            </div>
        @endif

        @if($isEmpty())
            <p class="tssg-sidebar-empty-state">{{ $emptyLine() }}</p>
        @endif

        @if($conversations !== [])
            <ul class="tssg-correspondence-list" aria-label="Conversations">
                @foreach($conversations as $row)
                    @include('admin.components.partials.correspondence-row', ['row' => $row])
                @endforeach
            </ul>

            @if($seeAll() !== '')
                <p class="tssg-correspondence-all">
                    @if($more !== '')
                        <a class="tssg-link" href="{!! esc_url($more) !!}">{{ $seeAll() }}</a>
                    @else
                        <button type="button" class="tssg-link" data-correspondence-show>{{ $seeAll() }}</button>
                    @endif
                </p>
            @endif
        @endif

        @if($automatic !== [])
            <details class="tssg-correspondence-group">
                <summary>
                    <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                    <span class="tssg-correspondence-group-name">Automatic emails</span>
                    <span class="tssg-correspondence-group-count">{{ count($automatic) }}</span>
                </summary>
                <ul class="tssg-correspondence-list">
                    @foreach($automatic as $row)
                        @include('admin.components.partials.correspondence-row', ['row' => $row])
                    @endforeach
                </ul>
            </details>
        @endif

        @if($texts !== [])
            <details class="tssg-correspondence-group">
                <summary>
                    <span class="dashicons dashicons-smartphone" aria-hidden="true"></span>
                    <span class="tssg-correspondence-group-name">Texts</span>
                    <span class="tssg-correspondence-group-count">{{ count($texts) }}</span>
                </summary>
                <ul class="tssg-correspondence-list">
                    @foreach($texts as $row)
                        @include('admin.components.partials.correspondence-row', ['row' => $row])
                    @endforeach
                </ul>
            </details>
        @endif

        {{-- Export mail (MAIL.md, Part 15): the paid edition's, on a
             client the viewer may open. --}}
        @if($exportMail)
            @includeIf('admin.modules.mail.partials.correspondence-export', ['modelClass' => $modelClass, 'modelId' => $modelId])
        @endif

    </div>
</x-tssg.sidebar-panel>

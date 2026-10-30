<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/setup-guide.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Collapsed by default: someone who has already connected the
    service should not have to scroll past instructions they no
    longer need.
--}}

@if($hasGuide())
    <details class="tssg-setup-guide">
        <summary class="tssg-setup-guide-toggle">
            <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
            {{ $title() }}
        </summary>

        <div class="tssg-setup-guide-body">
            @if($intro())
                <p class="tssg-setup-guide-intro">{{ $intro() }}</p>
            @endif

            <ol class="tssg-setup-guide-steps">
                @foreach($steps() as $step)
                    <li class="tssg-setup-guide-step">
                        <span class="tssg-setup-guide-step-text">{{ $step['text'] }}</span>
                        @if(!empty($step['note']))
                            <span class="tssg-setup-guide-step-note">{{ $step['note'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>

            @if($link())
                <p class="tssg-setup-guide-link">
                    <a href="{!! esc_url($link()['url']) !!}"
                       class="tssg-link"
                       target="_blank"
                       rel="noopener noreferrer">
                        {{ $link()['label'] }}
                    </a>
                </p>
            @endif
        </div>
    </details>
@endif

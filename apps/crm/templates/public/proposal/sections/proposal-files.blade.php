<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/sections/proposal-files.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Renders attached files on the client-facing proposal page.
      - PDFs: embedded iframe with download fallback
      - Images: inline display
      - Other docs: download card with icon, name, size

    Variables:
      $fileDisplays (array[]) - precomputed in ProposalViewController
        Each entry: url, name, displayType (pdf|image|download), ext, sizeLabel
--}}

@if(!empty($fileDisplays))
    <div class="pv-files" id="pv-files">
        <h3>Attached Documents</h3>

        @foreach($fileDisplays as $fd)
            @if($fd['displayType'] === 'pdf')
                <div class="pv-file-embed">
                    <div class="pv-file-embed-header">
                        <span class="pv-file-embed-name">{{ $fd['name'] }}</span>
                        <a href="{!! esc_url($fd['url']) !!}" download class="pv-file-download-link">Download</a>
                    </div>
                    <iframe src="{!! esc_url($fd['url']) !!}#toolbar=0&navpanes=0"
                            class="pv-file-pdf"
                            title="{{ $fd['name'] }}"></iframe>
                </div>

            @elseif($fd['displayType'] === 'image')
                <div class="pv-file-image">
                    <img src="{!! esc_url($fd['url']) !!}" alt="{{ $fd['name'] }}" loading="lazy">
                    <div class="pv-file-image-caption">
                        <span>{{ $fd['name'] }}</span>
                        <a href="{!! esc_url($fd['url']) !!}" download class="pv-file-download-link">Download</a>
                    </div>
                </div>

            @else
                <a href="{!! esc_url($fd['url']) !!}" download class="pv-file-card">
                    <span class="pv-file-card-ext">{{ $fd['ext'] }}</span>
                    <span class="pv-file-card-info">
                        <span class="pv-file-card-name">{{ $fd['name'] }}</span>
                        @if($fd['sizeLabel'])
                            <span class="pv-file-card-size">{{ $fd['sizeLabel'] }}</span>
                        @endif
                    </span>
                    <span class="pv-file-card-action">Download</span>
                </a>
            @endif
        @endforeach
    </div>
@endif

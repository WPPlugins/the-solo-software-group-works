<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/report-links.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The reports a page leads to (REPORTS.md, Pages that lead to a
    report), as one line of plain links above the page's list.
    Reports\ReportLinks has already left out any the person may not
    open, so the line draws nothing when none is left.

    Variables: $reportLinks (list of label, url)
--}}

@if(($reportLinks ?? []) !== [])
    <p class="tssg-report-links">
        <span class="tssg-report-links-label">Reports</span>
        @foreach($reportLinks as $link)
            <a class="tssg-link" href="{!! esc_url($link['url']) !!}">{{ $link['label'] }}</a>
        @endforeach
    </p>
@endif

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/report-table.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- A report's rows (ReportTable): a table at every width, its first
     column held in place while the rest scrolls sideways inside the
     wrapper. Never the card list. Each section is a tbody of its own
     (groups()), which a printed sheet keeps on one page. --}}

<div class="tssg-list-table-wrapper tssg-report-table-wrapper">
    <table class="tssg-list-table tssg-list-table--held tssg-report-table">
        <thead>
            <tr>
                @foreach($columns as $column)
                    <th scope="col" class="{{ $column['class'] }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        @if($isEmpty())
            <tbody>
                <tr class="tssg-report-row tssg-report-row--empty">
                    <td colspan="{{ $span() }}">{{ $emptyMessage }}</td>
                </tr>
            </tbody>
        @endif

        @foreach($groups() as $group)
            <tbody class="{{ $group['class'] }}">
                @foreach($group['rows'] as $row)
                    <tr class="{{ $row['class'] }}">
                        @foreach($row['cells'] as $cell)
                            <td class="{{ $cell['class'] }}" @if($cell['span'] > 1) colspan="{{ $cell['span'] }}" @endif>
                                @if($cell['href'] !== '')
                                    <a href="{!! esc_url($cell['href']) !!}" class="tssg-report-link">{{ $cell['text'] }}</a>
                                @else
                                    {{ $cell['text'] }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
</div>

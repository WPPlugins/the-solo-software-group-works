<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/ledger/partials/journal-unposted.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Posting issues panel: the posting rows started and never
    completed past the hourly task's interval (POSTING.md 4), which
    the next run finishes. Post now asks for an immediate run where
    the person may (PostingHandler, with the Periods tab).

    Variables: $unpostedRows list of ['label', 'type', 'startedAt'],
    $unpostedHours int, $canRunWalk bool.
--}}

<div class="section tssg-ledger-unposted">
    <div class="section-header">
        <h3 class="section-title">Posting issues</h3>
        <p class="section-hint">
            These documents started posting more than {{ $unpostedHours }} {{ $unpostedHours === 1 ? 'hour' : 'hours' }} ago and didn't finish.
            Books retries every hour, or post them now. The journal below shows what they've posted so far.
        </p>
    </div>

    @if(empty($unpostedRows))
        <p class="tssg-sidebar-empty-state">No posting issues. Everything has posted.</p>
    @else
        <div class="tssg-list-table-wrapper tssg-ledger-table-wrapper">
            <table class="tssg-list-table tssg-list-table--cards tssg-ledger-table">
                <thead>
                    <tr>
                        <th class="manage-column column-primary">Document</th>
                        <th class="manage-column">Type</th>
                        <th class="manage-column">Started</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($unpostedRows as $row)
                        <tr class="iedit level-0">
                            <td class="column-document column-primary" data-label="Document">{{ $row['label'] }}</td>
                            <td class="column-type tssg-card-start" data-label="Type">{{ $row['type'] }}</td>
                            <td class="column-started tssg-card-end" data-label="Started">{{ $row['startedAt'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($canRunWalk)
        <div class="tssg-ledger-group-foot">
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary tssg-ledger-post-now">
                    <span class="dashicons dashicons-update"></span>
                    Post now
                </button>
            </div>
            <p class="tssg-btn-row-hint tssg-ledger-run-feedback" aria-live="polite"></p>
        </div>
    @endif
</div>

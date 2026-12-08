<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-checkup-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The checkup's rows (Mail\Checkup::run()), drawn with the page by
    x-tssg.mail-checkup and again by MailCheckupHandler after a run.

    A row's dot and verdict say its state, the verdict in words for a
    reader who does not see the dot. Under the label: what Works
    found, what to do, the record to set and the way to where it is
    changed. A record's name and value are each a field with Copy
    (copy-button.js), since a DNS panel takes them one at a time.
    When the run was read is said by the list's own line or by the
    summary over it, not here.

    Variables:
      $run  (array|null)  rows, from Checkup::run() or ::last()
--}}

@if($run === null)
    <p class="tssg-mail-checkup-none">Works has not checked yet.</p>
@else
    <ul class="tssg-mail-checkup-rows">
        @foreach($run['rows'] as $row)
            <li class="tssg-mail-checkup-row is-{{ $row['state'] }}" data-checkup-key="{{ $row['key'] }}">
                <span class="tssg-mail-checkup-state" aria-hidden="true"></span>
                <span class="tssg-mail-checkup-label">{{ $row['label'] }}</span>
                <span class="tssg-mail-checkup-verdict">{{ $row['verdict'] }}</span>

                <div class="tssg-mail-checkup-detail">
                    <p class="tssg-mail-checkup-says">{{ $row['says'] }}</p>

                    @if($row['fix'] !== '')
                        <p class="tssg-mail-checkup-fix">{{ $row['fix'] }}</p>
                    @endif

                    @if($row['paste'] !== null)
                        <div class="tssg-mail-checkup-paste">
                            <p class="tssg-mail-checkup-where">
                                A {{ $row['paste']['type'] }} record, set where your domain's DNS is
                                managed: often your web host, or the company the domain was bought from.
                            </p>

                            <label for="tssg-mail-checkup-{{ $row['key'] }}-name">Name</label>
                            <div class="tssg-copy-row">
                                <input type="text"
                                       readonly
                                       id="tssg-mail-checkup-{{ $row['key'] }}-name"
                                       class="regular-text code"
                                       value="{{ $row['paste']['name'] }}">
                                <button type="button"
                                        class="tssg-btn-inline tssg-copy-btn"
                                        data-copy-target="tssg-mail-checkup-{{ $row['key'] }}-name">
                                    Copy
                                </button>
                            </div>

                            <label for="tssg-mail-checkup-{{ $row['key'] }}-value">Value</label>
                            <div class="tssg-copy-row">
                                <input type="text"
                                       readonly
                                       id="tssg-mail-checkup-{{ $row['key'] }}-value"
                                       class="regular-text code"
                                       value="{{ $row['paste']['value'] }}">
                                <button type="button"
                                        class="tssg-btn-inline tssg-copy-btn"
                                        data-copy-target="tssg-mail-checkup-{{ $row['key'] }}-value">
                                    Copy
                                </button>
                            </div>
                        </div>
                    @endif

                    @if($row['link'] !== null)
                        <a class="tssg-link tssg-mail-checkup-go" href="{!! esc_url($row['link']['url']) !!}">{{ $row['link']['label'] }}</a>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif

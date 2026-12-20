<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-checkup-rows.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The checkup's rows (Mail\Checkup::run()), drawn with the page by
    x-tssg.mail-checkup and again by MailCheckupHandler after a run.

    A row's dot and verdict say its state, the verdict in words for a
    reader who does not see the dot. Under the label: what Works
    found, What is this? (what the row checks, opened by
    mail-checkup.js; MAIL.md, decision 67), the records the row
    shows under the line that says what they are, what to do, the
    record to set, where it is set, and the way to where it is
    changed: for a record, the page of the company that manages the
    domain's DNS, where Works knows it. A record's name and value are
    each a field with Copy (copy-button.js), since a DNS panel takes
    them one at a time. Last, in the paid edition, the fix Works
    makes itself in one press: partials.mail-checkup-press, reached
    through @includeIf, since the free build carries no such partial.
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

                    <p class="tssg-mail-checkup-what-line">
                        <button type="button"
                                class="tssg-link"
                                aria-expanded="false"
                                aria-controls="tssg-mail-checkup-{{ $row['key'] }}-what"
                                data-mail-checkup-what>What is this?</button>
                    </p>
                    <p class="tssg-mail-checkup-what" id="tssg-mail-checkup-{{ $row['key'] }}-what" hidden>{{ $row['what'] }}</p>

                    @if($row['found'] !== [])
                        <p class="tssg-mail-checkup-found-label">{{ $row['found_label'] }}</p>
                        <ul class="tssg-mail-checkup-found">
                            @foreach($row['found'] as $record)
                                <li><code>{{ $record }}</code></li>
                            @endforeach
                        </ul>
                    @endif

                    @if($row['fix'] !== '')
                        <p class="tssg-mail-checkup-fix">{{ $row['fix'] }}</p>
                    @endif

                    @if($row['paste'] !== null)
                        <div class="tssg-mail-checkup-paste">
                            <p class="tssg-mail-checkup-where">{{ $row['paste']['where'] }}</p>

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

                    @includeIf('admin.modules.mail.partials.mail-checkup-press', ['press' => $row['press'], 'main' => $row['state'] !== 'pass'])
                </div>
            </li>
        @endforeach
    </ul>
@endif

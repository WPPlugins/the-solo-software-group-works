<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/setup-done-body.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The last step's body, drawn with the page and again by
    SetupHandler::status() each time the step is opened, so it reads
    what the steps before it saved (BooksSetupController::doneData()).

    Before Finish: one row an answer with its state and Change, the
    start date and the currency in bold, what will post, and the one
    warning. After it: Books is set up, the first read's progress
    line while it runs, and where to start.

    An answer that is several things, the paying accounts, is drawn
    one to a line (items), never as one run of names.

    Variables:
      $isLive        (bool)
      $doneRows      (list)   SetupService::summary(): key, label, state, value, items, step, strong
      $doneMissing   (string) the step Finish still needs, '' when none
      $doneWillPost  (list)   what will post, a sentence a line
      $doneStartUrls (list)   label, note, url: where to start, after Finish
      $doneReading   (string) the first read's progress line, '' when it is not running
      $billingUrl    (string) Settings > Billing, where the currency is changed before Finish
--}}

@if($isLive)

    @if($doneReading !== '')
        <div class="tssg-wizard-card" data-books-reading>
            <p class="tssg-setup-waits" data-books-reading-line>{{ $doneReading }}</p>
        </div>
    @endif

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">Where to start</h3>
        <ul class="tssg-wizard-start-links">
            @foreach($doneStartUrls as $link)
                <li>
                    <a class="tssg-link" href="{!! esc_url($link['url']) !!}">{{ $link['label'] }}</a>
                    <span class="description">{{ $link['note'] }}</span>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="tssg-wizard-card">
        <h3 class="tssg-wizard-card-title">How Books was set up</h3>
        <ul class="tssg-wizard-summary">
            @foreach($doneRows as $row)
                <li class="tssg-wizard-summary-row {{ $row['state'] === 'done' ? 'is-complete' : 'is-skipped' }} {{ $row['items'] !== [] ? 'tssg-setup-answer' : '' }}">
                    <span class="tssg-wizard-summary-state"></span>
                    <span class="tssg-wizard-summary-label">
                        {{ $row['label'] }}:
                        @if($row['items'] !== [])
                            <span class="tssg-setup-answer__items">
                                @foreach($row['items'] as $item)
                                    <span class="tssg-setup-answer__item">{{ $item }}</span>
                                @endforeach
                            </span>
                        @elseif($row['strong'])
                            <strong>{{ $row['value'] }}</strong>
                        @else
                            {{ $row['value'] }}
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </div>

@else

    <div class="tssg-wizard-card">
        <ul class="tssg-wizard-summary">
            @foreach($doneRows as $row)
                <li class="tssg-wizard-summary-row tssg-setup-answer {{ $row['state'] === 'done' ? 'is-complete' : 'is-skipped' }} {{ $row['state'] === 'missing' ? 'is-missing' : '' }}">
                    <span class="tssg-wizard-summary-state"></span>
                    <span class="tssg-wizard-summary-label">
                        <span class="tssg-setup-answer__label">{{ $row['label'] }}</span>
                        @if($row['items'] !== [])
                            <span class="tssg-setup-answer__value tssg-setup-answer__items">
                                @foreach($row['items'] as $item)
                                    <span class="tssg-setup-answer__item">{{ $item }}</span>
                                @endforeach
                            </span>
                        @elseif($row['strong'])
                            <strong class="tssg-setup-answer__value">{{ $row['value'] }}</strong>
                        @else
                            <span class="tssg-setup-answer__value">{{ $row['value'] }}</span>
                        @endif
                    </span>
                    @if($row['step'] !== '')
                        <button type="button" class="tssg-link tssg-setup-answer__change" data-setup-go="{{ $row['step'] }}">{{ $row['state'] === 'done' ? 'Change' : ($row['state'] === 'missing' ? 'Answer' : 'Add') }}</button>
                    @elseif($row['key'] === 'currency')
                        <a class="tssg-link tssg-setup-answer__change" href="{!! esc_url($billingUrl) !!}">Change</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    @if($doneMissing === '')
        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">When you finish</h3>
            @foreach($doneWillPost as $sentence)
                <p class="tssg-setup-preview__line">{{ $sentence }}</p>
            @endforeach
            <p class="tssg-setup-fixed-warning">
                <strong>The start date and the currency cannot be changed after you finish.</strong>
            </p>
        </div>
    @else
        <div class="tssg-wizard-card">
            <p class="tssg-setup-waits">
                Books needs {{ $doneMissing === 'business' ? 'the Business step answered' : 'the chart of accounts made' }} before it can finish.
            </p>
            <div class="tssg-btn-row">
                <button type="button" class="tssg-btn tssg-btn-secondary" data-setup-go="{{ $doneMissing }}">Open the {{ $doneMissing === 'business' ? 'Business' : 'Chart' }} step</button>
            </div>
        </div>
    @endif

@endif

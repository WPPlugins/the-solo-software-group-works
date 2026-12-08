<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/partials/mail-guide.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    How a mailbox is made where the business's mail is, or how a
    provider's password for a mail app is made (MailSetup::guide(),
    guideForAddress()): a host's or a provider's own steps. Drawn in
    the setup guide's dress (setup-guide.css) and open, since here
    the steps are what the person came for.

    Where Works cannot sign in at the provider at all, the guide is
    that provider's one sentence and the way round it.

    Drawn with the page, again by MailSetupHandler::locate() for
    another domain, and by MailboxHandler::servers() for an address
    a provider gave out.

    Where Create makes the mailbox in one press (partials.mail-setup-create),
    the guide is the way to make it by hand and is drawn folded;
    mail-create.js opens it where the host would not.

    Variables:
      $guide  (array)  title, intro, steps (text, note), link (label, url) or null, closed
      $create (?array) what Create offers, where it is offered; absent or null otherwise
--}}

@if($guide['closed'] !== '')

    <div class="tssg-notice tssg-notice-warning">
        <p>{{ $guide['closed'] }}</p>
        <p>A mailbox somewhere else can still send your automatic mail. Connect one below.</p>
    </div>

@elseif($guide['steps'] !== [])

    <details class="tssg-setup-guide tssg-mail-guide" @if(($create ?? null) === null) open @endif>
        <summary class="tssg-setup-guide-toggle">
            <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
            {{ $guide['title'] }}
        </summary>

        <div class="tssg-setup-guide-body">
            @if($guide['intro'] !== '')
                <p class="tssg-setup-guide-intro">{{ $guide['intro'] }}</p>
            @endif

            <ol class="tssg-setup-guide-steps">
                @foreach($guide['steps'] as $step)
                    <li class="tssg-setup-guide-step">
                        <span class="tssg-setup-guide-step-text">{{ $step['text'] }}</span>
                        @if(!empty($step['note']))
                            <span class="tssg-setup-guide-step-note">{{ $step['note'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>

            @if($guide['link'] !== null)
                <p class="tssg-setup-guide-link">
                    <a href="{!! esc_url($guide['link']['url']) !!}"
                       class="tssg-link"
                       target="_blank"
                       rel="noopener noreferrer">
                        {{ $guide['link']['label'] }}
                    </a>
                </p>
            @endif
        </div>
    </details>

@endif

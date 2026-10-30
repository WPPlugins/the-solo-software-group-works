<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/messaging/partials/spam-guide.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Email-deliverability primer shown above the editor on email
    notifier edit pages. One-shot dismissible: once the admin
    acks, it stays gone for that user forever.

    Uses the shared notice shell (.tssg-notice) for chrome; the
    header and tips below keep their own spam-guide classes.
    Wired via the generic dismissible.js hook -- root carries
    data-dismissible-root + data-dismissible-key, button carries
    data-dismissible-action.

    Variable:
      $showSpamGuide  bool resolved by EmailEditController
                      (combines page-context and registry
                      dismiss check)
--}}

@if(($showSpamGuide ?? false))
    <div class="tssg-notice tssg-notice-info"
         id="tssg-spam-guide"
         data-dismissible-root
         data-dismissible-key="spam_guide">

        <div class="tssg-spam-guide-header">
            <span class="dashicons dashicons-shield"></span>
            <strong>Avoiding the Spam Folder</strong>
        </div>

        <ul class="tssg-spam-guide-list">
            <li>
                Set your <strong>From Address</strong>
                to an email on your own domain
                (not Gmail/Yahoo)
            </li>
            <li>
                Set up <strong>SPF, DKIM, and DMARC
                </strong> DNS records for your domain.
                Ask your host for help if needed
            </li>
            <li>
                Use an <strong>SMTP plugin</strong>
                like WP Mail SMTP or FluentSMTP for
                reliable delivery through SendGrid,
                Amazon SES, or your email provider
            </li>
            <li>
                Keep HTML simple. Avoid large images,
                too many links, or all-caps subject lines
            </li>
            <li>
                Marketing notifiers carry an
                <strong>unsubscribe link</strong> and your
                postal address automatically, in the email
                footer. Edit that footer under
                Settings &gt; Communication. Transactional
                mail leaves the unsubscribe off, where it
                would make an invoice look like a mailing list
            </li>
            <li>
                Send a <strong>test</strong> first and
                check your spam folder
            </li>
        </ul>

        <button type="button"
                class="tssg-notice-dismiss"
                data-dismissible-action="dismiss">
            Got it, don't show again
        </button>
    </div>
@endif

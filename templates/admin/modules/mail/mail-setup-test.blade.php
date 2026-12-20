<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-test.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 3, Test: one email sent through the connected mailbox to an
    address the person names, their own to start with
    (tssg_mailbox_test). It is composed as automatic email is, so
    what arrives shows the sender, the Reply-To and the footer a
    client will see. Optional, and the title says so: Next goes on
    without it, so the step has no Skip (MAIL.md, decision 68).

    The body (partials.mail-setup-test-body) is redrawn after a
    connect, since the test leaves through whichever mailbox is
    connected. The answer to a press is written into the body's own
    lines by mail-setup.js, so the address typed stays where it is.
    Settings > Mail's Send a test email opens the page here.

    Variables: those of partials.mail-setup-test-body
--}}

<div class="tssg-wizard-panel" data-mail-test>

    <div class="tssg-mail-step-head">
        <h2 class="tssg-wizard-step-title">Test</h2>
        <span class="tssg-badge tssg-mail-optional-pill">Optional</span>
    </div>
    <p class="tssg-wizard-step-lead">
        Send yourself an email and see what your clients get. You can also send one later from Settings, Mail.
    </p>

    <div data-mail-body="test">
        @include('admin.modules.mail.partials.mail-setup-test-body')
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
    </footer>

</div>

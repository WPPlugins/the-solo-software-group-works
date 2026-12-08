<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-test.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 3, Test: one email sent through the connected mailbox to an
    address the person names, their own to start with
    (tssg_mailbox_test). It is composed as automatic mail is, so
    what arrives shows the sender, the Reply-To and the footer a
    client will see. Optional, and said to be.

    The body (partials.mail-setup-test-body) is redrawn after a
    connect, since the test leaves through whichever mailbox is
    connected. The answer to a press is written into the body's own
    lines by mail-setup.js, so the address typed stays where it is.

    Variables: those of partials.mail-setup-test-body
--}}

<div class="tssg-wizard-panel" data-mail-test>

    <h2 class="tssg-wizard-step-title">Test</h2>
    <p class="tssg-wizard-step-lead">
        Send yourself an email through the mailbox and see it arrive.
    </p>

    <p class="tssg-mail-optional">
        <span class="tssg-badge tssg-mail-optional-pill">Optional</span>
        Do it here, or skip it and send a test whenever Mail setup is opened again.
    </p>

    <div data-mail-body="test">
        @include('admin.modules.mail.partials.mail-setup-test-body')
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
        <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
    </footer>

</div>

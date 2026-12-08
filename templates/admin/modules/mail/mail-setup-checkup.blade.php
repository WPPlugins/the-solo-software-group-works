<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-checkup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4, Checkup: what stands between the business's mail and the
    inbox, each with its fix (MAIL.md, Part 8, The checkup). The list
    is x-tssg.mail-checkup, the one Settings > Mail draws, and
    mail-checkup.js runs it when the step is opened with no last run
    to show. Optional, and said to be, since nothing here stops mail
    from leaving.

    Variables: none of the page's own; the component reads the last run.
--}}

<div class="tssg-wizard-panel" data-mail-checkup-step>

    <h2 class="tssg-wizard-step-title">Checkup</h2>
    <p class="tssg-wizard-step-lead">
        What stands between your emails and the inbox, each with its fix.
    </p>

    <p class="tssg-mail-optional">
        <span class="tssg-badge tssg-mail-optional-pill">Optional</span>
        Do it here, or any time under Settings, Mail.
    </p>

    <div class="tssg-wizard-card">
        <x-tssg.mail-checkup />
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button" class="tssg-btn-inline tssg-wizard-skip-step" data-wizard-skip>Skip</button>
        <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
    </footer>

</div>

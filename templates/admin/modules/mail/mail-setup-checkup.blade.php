<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/mail/mail-setup-checkup.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 4, Checkup: what could keep the business's emails out of the
    inbox, each with its fix (MAIL.md, Part 8, The checkup). It is the
    section Settings > Mail draws (partials.mail-checkup-section;
    decision 66), open here, with the summary over the rows, and
    mail-checkup.js runs it when the step is opened with no last run
    to show, or with one read against another mailbox. Optional, and
    the title says so: Next goes on without it, so the step has no
    Skip (decision 68).

    Variables: none of the page's own; the component reads the last run.
--}}

<div class="tssg-wizard-panel" data-mail-checkup-step>

    <div class="tssg-mail-step-head">
        <h2 class="tssg-wizard-step-title">Checkup</h2>
        <span class="tssg-badge tssg-mail-optional-pill">Optional</span>
    </div>
    <p class="tssg-wizard-step-lead">
        What could keep your emails out of the inbox, and the fix for each. It is under Settings, Mail too.
    </p>

    {{-- The section is the step's card, as it is on the tab. --}}
    @include('admin.modules.mail.partials.mail-checkup-section', ['folded' => false])

    <footer class="tssg-wizard-footer">
        <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
    </footer>

</div>

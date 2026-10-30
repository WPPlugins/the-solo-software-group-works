<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/wizard/wizard-cron.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 6: background tasks. Wraps the shared System-tab
    panel; cron-actions.js drives Run now, Copy, and
    Regenerate identically here. Purely informational, so
    the footer offers no separate Skip.

    Variables:
      $cron (array) last_run_human, url
--}}

<div class="tssg-wizard-panel">

    <h2 class="tssg-wizard-step-title">{{ __('Background tasks', 'the-solo-software-group-works') }}</h2>
    <p class="tssg-wizard-step-lead">
        {{ __('Reminders, automatic notices, and cleanup run on their own. Nothing here blocks setup.', 'the-solo-software-group-works') }}
    </p>

    <div class="tssg-wizard-card">
        @include('admin.modules.settings.partials.settings-background-tasks')
    </div>

    <footer class="tssg-wizard-footer">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-wizard-back>
            {{ __('Back', 'the-solo-software-group-works') }}
        </button>
        <span class="tssg-wizard-footer-spacer"></span>
        <button type="button"
                class="tssg-btn tssg-btn-primary"
                data-wizard-next>
            {{ __('Next', 'the-solo-software-group-works') }}
        </button>
    </footer>

</div>

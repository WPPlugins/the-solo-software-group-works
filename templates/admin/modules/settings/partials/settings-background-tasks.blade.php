<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/partials/settings-background-tasks.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Background tasks panel body, shared verbatim by the
    Settings > System tab and the install wizard's Background
    Tasks step. cron-actions.js binds Run now, Copy, and
    Regenerate by the ids below; each page renders the panel
    once.

    Variables (Scheduler::panel()):
      $cron['last_run_human'] (string)
      $cron['url']            (string)
      $cron['command']        (string) the line a host's cron runs
      $cron['held']           (bool) this host cannot send a page
                              before the work finishes
--}}

<div id="tssg-cron-panel" class="tssg-cron-panel">

    <p class="description">
        Scheduled work (reminders, automatic notices, log
        cleanup) runs automatically as your site gets traffic.
        There is nothing you need to set up. For tighter timing
        on a quiet site, point a real cron at the URL below.
    </p>

    @if ($cron['held'])
        <p class="description">
            This host cannot send a page before that work finishes,
            so now and then a page waits while it runs. A cron on
            the URL below takes the work off your pages.
        </p>
    @endif

    <p class="tssg-cron-status">
        Last run:
        <strong id="tssg-cron-last-run">{{ $cron['last_run_human'] }}</strong>
    </p>
    <div class="tssg-btn-row">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                id="tssg-cron-run">
            Run now
        </button>
    </div>
    <p id="tssg-cron-action-status"
       class="tssg-action-flash tssg-btn-row-hint"></p>

    <div class="tssg-copy-row">
        <input type="text"
               id="tssg-cron-url"
               class="regular-text code"
               readonly
               value="{!! esc_url($cron['url']) !!}">
        <button type="button"
                class="tssg-btn-inline tssg-copy-btn"
                data-copy-target="tssg-cron-url">
            Copy
        </button>
    </div>

    <p class="description">
        Set a cron to request that URL every 5 minutes. On
        cPanel hosts (Bluehost and most shared hosting), add a
        cron job running:
    </p>
    <p class="description">
        <code>{{ $cron['command'] }}</code>
    </p>
    <p class="description">
        No cPanel? A free service like cron-job.org works: paste
        the URL and set a 5-minute interval. On a VPS, a system
        crontab line does the same.
    </p>

    <div class="tssg-btn-row">
        <button type="button"
                class="tssg-btn tssg-btn-danger"
                id="tssg-cron-regenerate">
            Regenerate URL
        </button>
    </div>
    <p class="tssg-btn-row-hint">Invalidates the current URL.</p>

</div>

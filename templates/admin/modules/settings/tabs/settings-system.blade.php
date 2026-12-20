<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/tabs/settings-system.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The License and Background Tasks panel ids are load-bearing
     deep-link anchors: tssg-license is targeted by LicenseNotice and
     the license prompt / AI managed links, tssg-background-tasks by
     the dashboard setup checklist, and tssg-upgrade by the setup
     checklist's update row. tssg-about is reserved for the same
     use. --}}

<h2>System Settings</h2>
<p class="description">{{ $productName }} System settings</p>

{{-- Only while an update pass has failed; UpgradeRunner clears the
     record once a pass completes. Kept out of the background tasks
     partial, which the install wizard shares. --}}
@if(!empty($upgradeError))
    <x-tssg.section
        title="Update"
        id="tssg-upgrade"
        hint="The last update did not finish. It runs again on the first admin page load five minutes or more after the last attempt, or at once after the plugin is deactivated and activated again. Scheduled tasks wait until it finishes.">
        <div class="tssg-notice tssg-notice-warning">
            <div class="tssg-notice-title">
                <span class="dashicons dashicons-warning"></span>
                <strong>Updating from {{ $upgradeError['from'] }} to {{ $upgradeError['to'] }} stopped while {{ $upgradeError['stage'] }}.</strong>
            </div>
            <p class="description">Last attempt: {{ $upgradeError['when'] }}.</p>
            <p class="description tssg-upgrade-details">Details for support: <code>{{ $upgradeError['details'] }}</code></p>
        </div>
    </x-tssg.section>
@endif

{{-- The License panel lives in a partial the free build strips. --}}
@includeIf('admin.modules.settings.partials.settings-license-section')

<x-tssg.section
    title="General"
    hint="Workspace behavior and record retention.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-input-number
                name="settings[log_retention_days]"
                label="Log Retention (Days)"
                :value="$systemSettings['log_retention_days']"
                :min="0"
                :max="365"
                :step="1"
                autosave-key="log_retention_days"
                description="Days to keep message, activity, and queue logs (0 = forever, default 90)"
            />

            <x-tssg.setting-input-number
                name="settings[soft_delete_retention_days]"
                label="Soft Delete Retention (Days)"
                :value="$systemSettings['soft_delete_retention_days']"
                :min="1"
                :max="365"
                :step="1"
                autosave-key="soft_delete_retention_days"
                description="Permanently delete soft-deleted records and their files after this many days"
            />

            <x-tssg.setting-input-number
                name="settings[draft_retention_hours]"
                label="Draft Retention (Hours)"
                :value="$systemSettings['draft_retention_hours']"
                :min="1"
                :max="168"
                :step="1"
                autosave-key="draft_retention_hours"
                description="Automatically delete abandoned draft records after this many hours"
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section
    title="Data"
    id="tssg-data"
    hint="What happens to your records if the plugin is ever removed.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-checkbox
                name="settings[enable_delete_on_uninstall]"
                label="Delete Everything on Uninstall"
                :checked="$systemSettings['enable_delete_on_uninstall']"
                autosaveKey="enable_delete_on_uninstall"
                description="Off by default: deactivating or deleting the plugin leaves every client, proposal, invoice, file, and setting in place, so reinstalling picks up where you left off. Turn this on only when you want Delete on the Plugins screen to drop the plugin's tables, settings, roles, and uploaded files for good."
            />
        </tbody>
    </table>

    {{-- The mail export offered first (MAIL.md, Part 15). Paid. --}}
    @includeIf('admin.modules.mail.partials.mail-uninstall-export')
</x-tssg.section>

<x-tssg.section
    title="Visitor IP Source"
    id="tssg-visitor-ip"
    hint="Consent records, activity logs, and rate limits all save the address a visit came from. If a CDN or load balancer sits in front of this site, the address your server sees is that service, not the visitor, so this tells the plugin where to look for the real one.">
    <table class="form-table" role="presentation">
        <tbody>
            <x-tssg.setting-segmented-toggle
                setting-key="proxy_mode"
                label="What sits in front of this site"
                :options="$proxyModeOptions"
                :value="$systemSettings['proxy_mode']"
            />
        </tbody>

        <tbody data-reveal-key="proxy_mode"
               data-reveal-value="direct"
               @if($systemSettings['proxy_mode'] !== 'direct') style="display:none" @endif>
            <tr>
                <td colspan="2">
                    <div class="tssg-notice tssg-notice-{{ $proxyStatus['direct']['tone'] }}">
                        {{ $proxyStatus['direct']['message'] }}
                    </div>
                </td>
            </tr>
        </tbody>

        <tbody data-reveal-key="proxy_mode"
               data-reveal-value="cloudflare"
               @if($systemSettings['proxy_mode'] !== 'cloudflare') style="display:none" @endif>
            <tr>
                <td colspan="2">
                    <div class="tssg-notice tssg-notice-{{ $proxyStatus['cloudflare']['tone'] }}">
                        {{ $proxyStatus['cloudflare']['message'] }}
                    </div>
                </td>
            </tr>
        </tbody>

        <tbody data-reveal-key="proxy_mode"
               data-reveal-value="forwarded"
               @if($systemSettings['proxy_mode'] !== 'forwarded') style="display:none" @endif>
            <tr>
                <td colspan="2">
                    <div class="tssg-notice tssg-notice-{{ $proxyStatus['forwarded']['tone'] }}">
                        {{ $proxyStatus['forwarded']['message'] }}
                    </div>
                </td>
            </tr>

            <x-tssg.setting-textarea
                name="settings[proxy_trusted]"
                label="Proxy Addresses"
                :value="$systemSettings['proxy_trusted']"
                autosaveKey="proxy_trusted"
                :rows="3"
                description="Your host or network administrator supplies these. One address or range per line. Until a visit arrives from one of them, the plugin ignores what the proxy claims, because anyone can claim to be a visitor."
            />
        </tbody>
    </table>
</x-tssg.section>

<x-tssg.section title="Background Tasks" id="tssg-background-tasks">
    @include('admin.modules.settings.partials.settings-background-tasks')
</x-tssg.section>

{{-- One button a wizard, each named for what it sets up: core's own,
     then the wizard of each installed app that has one (Books). --}}
<x-tssg.section
    title="Setup"
    id="tssg-setup-section"
    hint="Re-run a guided setup any time. It opens with what is already set and never clears anything.">
    <div class="tssg-btn-row">
        <a href="{!! esc_url($setupWizardUrl) !!}" class="tssg-btn tssg-btn-secondary">Works setup</a>
        @foreach($appSetups as $appSetup)
            <a href="{!! esc_url($appSetup['url']) !!}" class="tssg-btn tssg-btn-secondary">{{ $appSetup['label'] }}</a>
        @endforeach
        @if($moveUrl !== '')
            <a href="{!! esc_url($moveUrl) !!}" class="tssg-btn tssg-btn-secondary">Move from QuickBooks</a>
        @endif
    </div>
    @if($moveUrl !== '')
        <p class="tssg-btn-row-hint">Coming from QuickBooks? Drop your exports in any order. Each list is checked before anything is imported, and Works keeps a record of what came in, so nothing is added twice.</p>
    @endif
</x-tssg.section>

{{-- Version, vendor, and the update controls. The panel asks core
     what it found; core already chose the channel by the Update
     URI header, so the same partial serves the paid and free
     builds. --}}
<x-tssg.section
    title="About"
    id="tssg-about"
    hint="The version you are running, and where it came from.">
    @include('admin.modules.settings.partials.settings-about')
</x-tssg.section>

{{-- The acceptance screen shows once and never returns, so this is
     where the documents someone agreed to stay reachable. The
     Sub-processors page is also what a customer needs in order to
     name us accurately in their own privacy notice. --}}
<x-tssg.section
    title="Legal"
    hint="The documents covering your use of {{ $productName }}.">
    <ul class="tssg-legal-links">
        @foreach($legalLinks as $legalLabel => $legalUrl)
            <li>
                <a class="tssg-link"
                   href="{!! esc_url($legalUrl) !!}"
                   target="_blank"
                   rel="noopener">{{ $legalLabel }}</a>
            </li>
        @endforeach
    </ul>

    @if($legalAcceptedOn !== '')
        <p class="description">Accepted by you on {{ $legalAcceptedOn }}.</p>
    @endif
</x-tssg.section>

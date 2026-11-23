<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/client-import-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client import wizard: upload -> map -> run.

    Driven by client-import.js via TSSGFormModal. Step panels are
    jQuery-toggled, so they hide with display:none, not the hidden
    attribute. The mapping row template carries the fully populated
    field select; the JS clones it per detected column.

    The phone contacts button reveals only on browsers with the
    Contact Picker API; the JS builds a canonical CSV from the
    picked contacts and stages it like any upload.

    A business leaving QuickBooks is pointed at the move's page
    first, where its customers come in beside its items and unpaid
    invoices with a record of what came in ($moveUrl, '' where the
    person may not open it).
--}}

<div id="tssg-client-import-modal"
     class="tssg-modal-overlay tssg-import-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-import-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-import-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-import-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-import-title">Import Clients</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-import-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">

            {{-- Step 1: upload --}}
            <div class="tssg-import-step" data-import-step="upload">
                <p class="tssg-import-intro">
                    Upload a {{ $formatsLabel }} file. Google Contacts and
                    Outlook exports map automatically.
                </p>

                <input type="file"
                       id="tssg-import-file"
                       accept="{{ $accept }}">

                <p class="field-hint">
                    Up to {{ $maxMb }} MB and {{ $maxRows }} rows. One import
                    runs at a time.
                    @unless($xlsxAvailable)
                        This server cannot read Excel or OpenDocument files;
                        save them as CSV first.
                    @endunless
                </p>

                @if($moveUrl !== '')
                    <p class="field-hint tssg-import-move">
                        Coming from QuickBooks?
                        <a href="{!! esc_url($moveUrl) !!}" class="tssg-link">Import customers, items and unpaid invoices together.</a>
                    </p>
                @endif

                <div class="tssg-import-picker-wrap"
                     id="tssg-import-picker-wrap"
                     style="display:none">
                    <button type="button"
                            class="tssg-modal-btn tssg-modal-btn-ghost"
                            id="tssg-import-contacts-btn">
                        Pick from phone contacts
                    </button>
                </div>
            </div>

            {{-- Step 2: map columns + options --}}
            <div class="tssg-import-step" data-import-step="map" style="display:none">
                <p class="tssg-import-count" id="tssg-import-count"></p>

                <div class="tssg-import-map-head">
                    <span>File column</span>
                    <span>Imports as</span>
                </div>
                <div id="tssg-import-map-rows"></div>

                <template id="tssg-import-map-row-tpl">
                    @include('admin.modules.client.partials.client-import-mapping-row', ['fields' => $fields])
                </template>

                <div class="tssg-import-options">
                    <div class="field">
                        <label class="field-label" for="tssg-import-type-strategy">Client type</label>
                        <select id="tssg-import-type-strategy" class="widefat">
                            <option value="auto">Detect per row (company name means business)</option>
                            <option value="residential">All individuals</option>
                            <option value="commercial">All businesses</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="field-label" for="tssg-import-duplicates">Duplicates (matched by email or phone). This choice applies to every row in the file.</label>
                        <select id="tssg-import-duplicates" class="widefat">
                            <option value="skip">Skip them</option>
                            <option value="update">Fill blank fields on the existing client</option>
                            <option value="create">Import them anyway as new clients</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="field-label" for="tssg-import-status">Default status</label>
                        <select id="tssg-import-status" class="widefat">
                            <option value="lead">Lead</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <label class="tssg-import-welcome-label">
                        <input type="checkbox" id="tssg-import-welcome">
                        Queue the welcome message for imported clients
                    </label>
                    <p class="field-hint">
                        Opt-in status is never imported; new clients follow your
                        consent defaults.
                    </p>
                </div>
            </div>

            {{-- Step 3: run + summary --}}
            <div class="tssg-import-step" data-import-step="run" style="display:none">
                <div class="tssg-import-progress">
                    <div class="tssg-import-progress-fill" id="tssg-import-progress-fill"></div>
                </div>
                <p class="tssg-import-progress-text" id="tssg-import-progress-text">Starting...</p>

                <div class="tssg-import-summary" id="tssg-import-summary" style="display:none">
                    <p class="tssg-import-summary-line" id="tssg-import-summary-line"></p>

                    {{-- Native button, not an anchor: the engine paints
                         its own square press highlight on anchors that
                         no CSS property suppresses, and wp-admin's
                         a:focus ring cannot be undone by :focus-visible
                         because that never fires on a touch tap.
                         nav-button.js navigates from data-nav-href. --}}
                    <div class="tssg-btn-row">
                        <button type="button"
                                id="tssg-import-errors-link"
                                class="tssg-modal-btn tssg-modal-btn-ghost"
                                style="display:none">Download row report (CSV)</button>

                        <button type="button"
                                id="tssg-import-welcome-btn"
                                class="tssg-modal-btn tssg-modal-btn-ghost"
                                style="display:none">Queue welcome messages</button>
                    </div>
                </div>
            </div>

            <div class="tssg-send-feedback" id="tssg-import-feedback" style="display:none">
                <span class="tssg-send-feedback-msg"></span>
            </div>

        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-import-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-import-primary">Upload</button>
        </div>

    </div>
</div>

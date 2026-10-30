<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/client/client-export-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Client export: format + scope, then a direct download.
    Driven by record-export.js via TSSGFormModal. The Selected
    scope row only shows when checked rows exist; the JS fills
    the count and lifts the live list state for Current filters.
--}}

<div id="tssg-client-export-modal"
     class="tssg-modal-overlay tssg-export-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-client-export-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-client-export-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-export-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-client-export-title">Export Clients</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-client-export-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">

            <div class="field">
                <span class="field-label">Format</span>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_client_export_format" value="csv" checked>
                    CSV (re-importable)
                </label>

                @if($xlsxAvailable)
                    <label class="tssg-export-radio">
                        <input type="radio" name="tssg_client_export_format" value="xlsx">
                        Excel (.xlsx)
                    </label>
                @endif

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_client_export_format" value="vcf">
                    vCard (.vcf) for phone contacts
                </label>
            </div>

            <div class="field">
                <span class="field-label">Which clients</span>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_client_export_scope" value="all" checked>
                    All clients
                </label>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_client_export_scope" value="filters">
                    Current view (search, filters, and view applied)
                </label>

                <label class="tssg-export-radio" id="tssg-client-export-selected-wrap" style="display:none">
                    <input type="radio" name="tssg_client_export_scope" value="selected">
                    Selected (<span id="tssg-client-export-selected-count">0</span>)
                </label>
            </div>

            <p class="field-hint">
                Exports include every client field plus status and consent
                columns. Tokens and verification data never export.
            </p>

        </div>

        <div class="tssg-modal-footer">
            <div class="tssg-send-feedback" id="tssg-client-export-feedback" style="display:none">
                <span class="tssg-send-feedback-msg"></span>
            </div>

            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-client-export-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-client-export-download">Download</button>
        </div>

    </div>
</div>

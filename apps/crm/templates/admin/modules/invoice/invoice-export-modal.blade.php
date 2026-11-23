<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/invoice/invoice-export-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Accounting export: dataset, format, scope, date range, preset
    options, and the QBO/Xero preflight. Driven by record-export.js
    via TSSGFormModal. Every dataset-specific behavior rides as
    data attributes on the option, so the JS only reads and
    toggles. Preset option blocks render per preset and show for
    the active one.
--}}

<div id="tssg-invoice-export-modal"
     class="tssg-modal-overlay tssg-export-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-invoice-export-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-invoice-export-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-export-card" role="document">

        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-invoice-export-title">Export Invoicing Data</h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-invoice-export-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        <div class="tssg-modal-body">

            <div class="field">
                <label class="field-label" for="tssg-invoice-export-dataset">Dataset</label>
                <select id="tssg-invoice-export-dataset" class="widefat">
                    @foreach($presets as $preset)
                        <option value="{{ $preset['id'] }}"
                                data-formats="{{ $preset['formats'] }}"
                                data-basis="{{ $preset['basis'] }}"
                                data-preflight="{{ $preset['preflight'] ? '1' : '0' }}"
                                data-helper="{{ $preset['helper'] }}">
                            {{ $preset['label'] }}
                        </option>
                    @endforeach
                </select>
                <p class="field-hint" id="tssg-invoice-export-helper" style="display:none"></p>
            </div>

            <div class="field">
                <span class="field-label">Format</span>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_invoice_export_format" value="csv" checked>
                    CSV
                </label>

                @if($xlsxAvailable)
                    <label class="tssg-export-radio" id="tssg-invoice-export-xlsx-wrap">
                        <input type="radio" name="tssg_invoice_export_format" value="xlsx">
                        Excel (.xlsx)
                    </label>
                @endif
            </div>

            <div class="field">
                <span class="field-label">Which invoices</span>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_invoice_export_scope" value="all" checked>
                    All (drafts and trash never export)
                </label>

                <label class="tssg-export-radio">
                    <input type="radio" name="tssg_invoice_export_scope" value="filters">
                    Current view (search and filters applied)
                </label>

                <label class="tssg-export-radio" id="tssg-invoice-export-selected-wrap" style="display:none">
                    <input type="radio" name="tssg_invoice_export_scope" value="selected">
                    Selected (<span id="tssg-invoice-export-selected-count">0</span>)
                </label>
            </div>

            <div class="field tssg-export-dates">
                <span class="field-label">
                    Date range (by <span id="tssg-invoice-export-basis">issue date</span>, either side open)
                </span>
                <div class="tssg-export-date-inputs">
                    <input type="date" id="tssg-invoice-export-from" class="widefat" aria-label="From date">
                    <input type="date" id="tssg-invoice-export-to" class="widefat" aria-label="To date">
                </div>
            </div>

            @foreach($presets as $preset)
                @if(!empty($preset['options']))
                    <div class="tssg-export-preset-options"
                         id="tssg-export-options-{{ $preset['id'] }}"
                         style="display:none">
                        @foreach($preset['options'] as $option)
                            <div class="field">
                                <label class="field-label"
                                       for="tssg-export-opt-{{ $option['key'] }}">{{ $option['label'] }}</label>

                                @if($option['type'] === 'select')
                                    <select id="tssg-export-opt-{{ $option['key'] }}"
                                            class="widefat tssg-export-option"
                                            data-option-key="{{ $option['key'] }}">
                                        @foreach($option['choices'] as $value => $choiceLabel)
                                            <option value="{{ $value }}"
                                                {{ $value === $option['default'] ? 'selected' : '' }}>
                                                {{ $choiceLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="text"
                                           id="tssg-export-opt-{{ $option['key'] }}"
                                           class="widefat tssg-export-option"
                                           data-option-key="{{ $option['key'] }}"
                                           value="{{ $option['default'] }}">
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach

            <div class="tssg-export-preflight" id="tssg-export-preflight" style="display:none">
                <p class="tssg-export-preflight-counts" id="tssg-export-preflight-counts"></p>
                <div class="tssg-export-preflight-warnings" id="tssg-export-preflight-warnings"></div>
                <div class="tssg-export-preflight-excluded" id="tssg-export-preflight-excluded"></div>
            </div>

            <div class="tssg-send-feedback" id="tssg-invoice-export-feedback" style="display:none">
                <span class="tssg-send-feedback-msg"></span>
            </div>

        </div>

        <div class="tssg-modal-footer">
            <button type="button" class="tssg-modal-btn tssg-modal-btn-ghost" id="tssg-invoice-export-cancel">Cancel</button>
            <button type="button" class="tssg-modal-btn tssg-modal-btn-primary" id="tssg-invoice-export-primary">Download</button>
        </div>

    </div>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/expenses/partials/document-line.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    One line card (modules/expenses.md 4): Category, Amount and
    Description on the .tssg-line-item contract line-items-core.js
    drives; a bill's card adds Qty x rate (the invoice line's toggle)
    and Add job, which opens Client, Job, Billable and Markup. Drawn by
    x-tssg.document-lines on load and by the line handlers for a new
    card, from DocumentLines::rowData().

    Variables: $line, $kind, $isBill, $locked, $categories,
    $categoryName, $amount, $formattedAmount, $placeholder,
    $useQtyRate, $quantity, $rate, $hasJob, $clientOptions, $jobOptions
--}}

<div class="tssg-line-item tssg-document-line"
     data-item-id="{{ $line->id }}"
     data-sort="{{ $line->sort_order ?? 0 }}">

    <div class="tssg-line-item__header">
        <span class="tssg-line-item__drag dashicons dashicons-menu" role="button" tabindex="0" aria-label="Move line" aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown" title="Drag to reorder, or use Alt with the arrow keys"></span>
        <span class="tssg-line-item__title-preview">{{ $categoryName !== '' ? $categoryName : 'Pick a category' }}</span>
        <span class="tssg-line-item__amount-preview">{{ $formattedAmount }}</span>
        <button type="button" class="tssg-line-item__toggle" title="Expand/collapse">
            <span class="dashicons dashicons-arrow-up-alt2"></span>
        </button>
        @if(!$locked)
            <button type="button" class="tssg-line-item__delete" title="Remove">
                <span class="dashicons dashicons-trash"></span>
            </button>
        @endif
    </div>

    <div class="tssg-line-item__body">

        <div class="form-row">
            <div class="form-col">
                <div class="field">
                    <label class="field-label" for="tssg-line-{{ $line->id }}-category"><strong>Category</strong></label>
                    <select id="tssg-line-{{ $line->id }}-category"
                            class="widefat autosave-field tssg-document-line-category"
                            data-li-field="account_id"
                            data-item-id="{{ $line->id }}"
                            data-searchable="true"
                            autocomplete="off"
                            @if($locked) disabled @endif>
                        <option value="">Pick a category</option>
                        @include('admin.modules.expenses.partials.category-options', ['options' => $categories, 'selected' => (int) ($line->account_id ?? 0)])
                    </select>
                </div>
            </div>
            <div class="form-col">
                <div class="field">
                    <label class="field-label" for="tssg-line-{{ $line->id }}-amount"><strong>Amount</strong></label>
                    <input type="text"
                           id="tssg-line-{{ $line->id }}-amount"
                           inputmode="decimal"
                           class="widefat autosave-field tssg-li-amount"
                           data-li-field="amount"
                           data-format="currency"
                           data-item-id="{{ $line->id }}"
                           value="{{ $amount }}"
                           placeholder="0.00"
                           autocomplete="off"
                           @if($useQtyRate || $locked) readonly @endif>
                </div>
            </div>
        </div>

        @if($isBill)
            <input type="hidden"
                   class="autosave-field tssg-qty-rate-value"
                   data-li-field="use_quantity_rate"
                   data-item-id="{{ $line->id }}"
                   value="{{ $useQtyRate ? '1' : '0' }}">

            @if(!$locked)
                <button type="button" class="tssg-qty-rate-link" data-item-id="{{ $line->id }}">
                    <span class="dashicons {{ $useQtyRate ? 'dashicons-minus' : 'dashicons-plus-alt2' }}"></span>
                    Qty x rate
                </button>
            @endif

            <div class="form-row tssg-qty-rate-fields {{ $useQtyRate ? 'is-expanded' : '' }}">
                <div class="form-col">
                    <div class="field">
                        <label class="field-label" for="tssg-line-{{ $line->id }}-quantity"><strong>Quantity</strong></label>
                        <input type="number"
                               id="tssg-line-{{ $line->id }}-quantity"
                               class="widefat autosave-field tssg-li-quantity"
                               data-li-field="quantity"
                               data-item-id="{{ $line->id }}"
                               value="{{ $quantity }}"
                               step="any"
                               min="0"
                               autocomplete="off"
                               @if($locked) readonly @endif>
                    </div>
                </div>
                <div class="form-col">
                    <div class="field">
                        <label class="field-label" for="tssg-line-{{ $line->id }}-rate"><strong>Rate</strong></label>
                        <input type="text"
                               id="tssg-line-{{ $line->id }}-rate"
                               inputmode="decimal"
                               class="widefat autosave-field tssg-li-rate"
                               data-li-field="rate"
                               data-format="currency"
                               data-item-id="{{ $line->id }}"
                               value="{{ $rate }}"
                               autocomplete="off"
                               @if($locked) readonly @endif>
                    </div>
                </div>
            </div>
        @endif

        <div class="field">
            <label class="field-label" for="tssg-line-{{ $line->id }}-description"><strong>Description</strong></label>
            <input type="text"
                   id="tssg-line-{{ $line->id }}-description"
                   class="widefat autosave-field"
                   data-li-field="description"
                   data-item-id="{{ $line->id }}"
                   value="{{ $line->description ?? '' }}"
                   placeholder="{{ $placeholder }}"
                   maxlength="255"
                   autocomplete="off"
                   @if($locked) readonly @endif>
        </div>

        @if($isBill)
            @if(!$locked)
                <button type="button" class="tssg-document-line-job-link tssg-link" data-item-id="{{ $line->id }}" @if($hasJob) hidden @endif>Add job</button>
            @endif

            <div class="tssg-document-line-job" @if(!$hasJob) hidden @endif>
                <div class="form-row">
                    <div class="form-col">
                        <div class="field">
                            <label class="field-label" for="tssg-line-{{ $line->id }}-client"><strong>Client</strong></label>
                            <select id="tssg-line-{{ $line->id }}-client"
                                    class="widefat autosave-field tssg-document-line-client"
                                    data-li-field="client_ref"
                                    data-item-id="{{ $line->id }}"
                                    data-searchable="true"
                                    data-remote-action="tssg_af_party_search"
                                    data-remote-min="2"
                                    data-empty-text="Type two or more letters to find a client"
                                    autocomplete="off"
                                    @if($locked) disabled @endif>
                                <option value="">Find a client</option>
                                @foreach($clientOptions as $clientId => $clientName)
                                    <option value="{{ $clientId }}" selected>{{ $clientName }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-col">
                        <div class="field">
                            <label class="field-label" for="tssg-line-{{ $line->id }}-job"><strong>Job</strong></label>
                            <select id="tssg-line-{{ $line->id }}-job"
                                    class="widefat autosave-field tssg-document-line-job-select"
                                    data-li-field="job_ref"
                                    data-item-id="{{ $line->id }}"
                                    autocomplete="off"
                                    @if($locked) disabled @endif>
                                <option value="">No job (optional)</option>
                                @foreach($jobOptions as $jobId => $jobLabel)
                                    <option value="{{ $jobId }}" {{ (int) ($line->job_ref ?? 0) === (int) $jobId ? 'selected' : '' }}>{{ $jobLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <div class="field checkbox-field">
                            <label class="tssg-switch" for="tssg-line-{{ $line->id }}-billable">
                                <input type="checkbox"
                                       role="switch"
                                       id="tssg-line-{{ $line->id }}-billable"
                                       class="autosave-field"
                                       data-li-field="billable"
                                       data-item-id="{{ $line->id }}"
                                       value="1"
                                       {{ !empty($line->billable) ? 'checked' : '' }}
                                       @if($locked) disabled @endif>
                                <span class="tssg-switch__label">Billable</span>
                            </label>
                        </div>
                    </div>
                    <div class="form-col">
                        <div class="field">
                            <label class="field-label" for="tssg-line-{{ $line->id }}-markup"><strong>Markup %</strong></label>
                            <input type="number"
                                   id="tssg-line-{{ $line->id }}-markup"
                                   class="widefat autosave-field"
                                   data-li-field="markup_percent"
                                   data-item-id="{{ $line->id }}"
                                   value="{{ $line->markup_percent ?? '' }}"
                                   min="0"
                                   max="100"
                                   step="0.01"
                                   placeholder="0"
                                   autocomplete="off"
                                   @if($locked) readonly @endif>
                        </div>
                    </div>
                </div>
            </div>
        @endif

    </div>
</div>

<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/preset/save-as-preset-modal.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Save as Preset modal.

    Two modes via toggle buttons:
      - New Preset: name input, creates a fresh preset
      - Add to Existing: searchable-select, merges into chosen preset

    Controlled by save-as-preset.js.
--}}

<div id="tssg-save-as-preset-modal"
     class="tssg-modal-overlay tssg-save-as-preset-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tssg-save-as-preset-title"
     hidden>

    <div class="tssg-modal-backdrop"
         id="tssg-save-preset-backdrop"
         aria-hidden="true"></div>

    <div class="tssg-modal-card tssg-save-preset-card" role="document">

        {{-- Header --}}
        <div class="tssg-modal-header">
            <h2 class="tssg-modal-title" id="tssg-save-as-preset-title">
                Save as Preset
            </h2>
            <button type="button"
                    class="tssg-modal-close"
                    id="tssg-save-preset-close"
                    aria-label="Close dialog">
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Body --}}
        <div class="tssg-modal-body tssg-save-preset-body">

            {{-- Mode toggle --}}
            <div class="tssg-save-mode-toggle" role="radiogroup" aria-label="Save mode">
                <button type="button"
                        class="tssg-save-mode-btn is-active"
                        data-mode="new"
                        role="radio"
                        aria-checked="true">
                    New Preset
                </button>
                <button type="button"
                        class="tssg-save-mode-btn"
                        data-mode="existing"
                        role="radio"
                        aria-checked="false">
                    Add to Existing
                </button>
            </div>

            {{-- Panel: New Preset --}}
            <div class="tssg-save-panel" id="tssg-save-panel-new">
                <div class="tssg-payment-field">
                    <label for="tssg-save-preset-name">Preset Name</label>
                    <input type="text"
                           id="tssg-save-preset-name"
                           class="widefat"
                           placeholder="e.g. Monthly Lawn Service"
                           maxlength="150">
                </div>
                <span class="field-hint">
                    You will be redirected to the preset editor to review and refine.
                </span>
            </div>

            {{-- Panel: Add to Existing --}}
            <div class="tssg-save-panel" id="tssg-save-panel-existing" style="display: none;">
                @if(!empty($presets))
                    <div class="tssg-payment-field">
                        <label for="tssg-save-preset-select">Select Preset</label>
                        <select id="tssg-save-preset-select"
                                class="widefat"
                                data-searchable="true">
                            <option value="">Choose a preset...</option>
                            @foreach($presets as $p)
                                <option value="{{ $p->id }}">
                                    {{ $p->displayTitle() }}@if($p->isPriority()) (Priority)@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <span class="field-hint">
                        Empty fields on the preset will be filled. Line items and tasks will be appended.
                    </span>
                @else
                    <p class="tssg-save-no-presets">
                        No presets exist yet. Create one first.
                    </p>
                @endif
            </div>

            {{-- Feedback --}}
            <div class="tssg-payment-feedback" id="tssg-save-preset-feedback" style="display: none;">
                <span class="tssg-payment-feedback-msg"></span>
            </div>

        </div>

        {{-- Footer --}}
        <div class="tssg-modal-footer">
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-ghost"
                    id="tssg-save-preset-cancel">
                Cancel
            </button>
            <button type="button"
                    class="tssg-modal-btn tssg-modal-btn-primary"
                    id="tssg-save-preset-submit">
                Save
            </button>
        </div>

    </div>
</div>

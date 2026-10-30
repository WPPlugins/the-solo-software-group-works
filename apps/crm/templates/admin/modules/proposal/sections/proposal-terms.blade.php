<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-terms.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Terms, expiry, and proposal-stage scheduling.

    Variables (AbstractProposalEditController):
      $model                (AbstractProposal)
      $defaultTerms         (string)  settings default, prefilled into
                                      new proposals; '' when none set
      $expiryPreset         (string)
      $expiryDateFormatted  (string)  '' when no expiry set
      $expiryPresetOptions  (array)   day => label, from AbstractProposal
      $reminderOptions      (array)   day => label, from AbstractProposal
      $followupOptions      (array)   day => label, from AbstractProposal

    terms_override is the single source of truth for what terms appear
    on the document. New proposals are prefilled with the default; the
    box is freely editable. Clearing it leaves no terms at all -- the
    document shows none rather than falling back to the default.

    The expiry / reminder / follow-up option lists are shared with the
    Settings > Documents defaults so the two never drift. The reminder
    and follow-up dropdowns autosave directly; proposal.js disables
    combinations that would fire on or after expiry.
--}}

<x-tssg.section title="Terms & Expiry">

    <div class="form-row">
        <div class="form-col">
            <x-tssg.textarea
                :model="$model"
                name="terms_override"
                label="Terms & Conditions"
                placeholder="Enter the terms for this proposal, or leave blank to show no terms"
                :rows="6"
            >
                @if($defaultTerms !== '')
                    <x-slot:after>
                        <p class="field-hint">
                            New proposals start from your default terms in
                            <a href="{!! esc_url(admin_url('admin.php?page=tssg-settings&tab=documents') . '#terms_general') !!}">Settings</a>.
                            Edit them for this proposal, or clear the box to show no terms.
                        </p>
                    </x-slot:after>
                @endif
            </x-tssg.textarea>
        </div>
    </div>

    <div class="form-row">
        <div class="form-col">
            <div class="field">
                <label for="tssg-expiry-preset"><strong>Expiry</strong></label>
                <select id="tssg-expiry-preset" class="widefat">
                    <option value="" {{ ($expiryPreset ?? '') === '' ? 'selected' : '' }}>No Expiry</option>
                    @foreach($expiryPresetOptions as $days => $label)
                        <option value="{{ $days }}" {{ ($expiryPreset ?? '') === (string) $days ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                    <option value="custom" {{ ($expiryPreset ?? '') === 'custom' ? 'selected' : '' }}>Custom Date</option>
                </select>

                @if($expiryDateFormatted !== '')
                    <p class="field-hint" id="tssg-expiry-hint">{{ $expiryDateFormatted }}</p>
                @else
                    <p class="field-hint" id="tssg-expiry-hint" style="display: none;"></p>
                @endif
            </div>
        </div>
        <div class="form-col">
            <div id="tssg-custom-expiry-wrap"
                 style="{{ ($expiryPreset ?? '') === 'custom' ? '' : 'display: none;' }}">
                <x-tssg.field
                    :model="$model"
                    name="expiry_date"
                    label="Expiration Date"
                    type="date"
                />
            </div>
        </div>
    </div>

    <div class="form-row">
        <div class="form-col">
            <div class="field">
                <label for="tssg-reminder-days"><strong>Expiry Reminder</strong></label>
                <select id="tssg-reminder-days"
                        data-field="expiry_reminder_days"
                        class="widefat autosave-field">
                    <option value="0" {{ (int) ($model->expiry_reminder_days ?? 2) === 0 ? 'selected' : '' }}>No reminder</option>
                    @foreach($reminderOptions as $days => $label)
                        <option value="{{ $days }}" {{ (int) ($model->expiry_reminder_days ?? 2) === (int) $days ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="field-hint">Sent before the proposal expires.</p>
            </div>
        </div>
        <div class="form-col">
            <div class="field">
                <label for="tssg-followup-days"><strong>Follow-up</strong></label>
                <select id="tssg-followup-days"
                        data-field="followup_days"
                        class="widefat autosave-field">
                    <option value="0" {{ (int) ($model->followup_days ?? 7) === 0 ? 'selected' : '' }}>No follow-up</option>
                    @foreach($followupOptions as $days => $label)
                        <option value="{{ $days }}" {{ (int) ($model->followup_days ?? 7) === (int) $days ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="field-hint">A nudge if the client hasn't responded.</p>
            </div>
        </div>
    </div>

</x-tssg.section>

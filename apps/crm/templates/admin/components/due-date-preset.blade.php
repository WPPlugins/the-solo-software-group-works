<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/due-date-preset.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Due date preset selector. Always a full-width dropdown, matching
    the other date fields; the computed date shows in the hint below.
    The Custom preset reveals the raw date picker.

    The select is the autosave field for due_date_preset itself.
    date-preset.js computes the date; model-save.js persists both
    on their change events.

    State flags (hasDate/isCustom/dueBeforeIssue) come from the
    DueDatePreset component class. The warning under the control
    is a notice, never a refusal: the dates are saved as they are,
    and invoice.js shows or hides the line as either is saved.
--}}

<div class="field select-field">
    <label for="tssg-due-date-preset" class="field-label">
        <strong>Due Date</strong>
    </label>

    <select class="widefat autosave-field"
            id="tssg-due-date-preset"
            data-field="due_date_preset">
        @foreach($presets() as $key => $label)
            <option value="{{ $key }}"
                    {{ $preset == $key ? 'selected' : '' }}>
                {{ $label }}
            </option>
        @endforeach
    </select>

    <p class="field-hint" id="tssg-due-date-hint"
       style="{{ ($hasDate() && !$isCustom()) ? '' : 'display:none' }}">
        {{ $formattedDueDate() }}
    </p>
</div>

{{-- Custom date picker --}}
<div id="tssg-custom-due-date-wrap"
     style="{{ $isCustom() ? '' : 'display:none' }}">
    <x-tssg.field
        :model="$model"
        name="due_date"
        label="Due Date"
        type="date"
    />
</div>

<div id="tssg-due-date-warning" role="status"
     @if(!$dueBeforeIssue()) hidden @endif>
    <span class="field-message field-message--warning">The due date is before the issue date. Both are saved as they are. Change either one if that is not what you mean.</span>
</div>

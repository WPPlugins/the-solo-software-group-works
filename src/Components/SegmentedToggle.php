<?php
// src/Components/SegmentedToggle.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

/**
 * Segmented toggle (pill-shaped N-state switch).
 *
 * Drop-in replacement for a select or radio group when
 * the option count is small (2-4). Renders as a pill
 * with each segment a button; the active segment fills.
 *
 * Saves the chosen value via the standard autosave path
 * (the hidden input has data-field; on click, JS sets
 * its value and fires change so save-core handles the
 * rest like any other field).
 *
 * Default usage (saves to the page-level model):
 *   <x-tssg.segmented-toggle
 *       :model="$model"
 *       name="job_type"
 *       :options="['project' => 'Project', 'service' => 'Service']"
 *       label="Job type" />
 *
 *   <x-tssg.segmented-toggle
 *       :model="$model"
 *       name="discount_is_percent"
 *       :options="[0 => '$', 1 => '%']"
 *       :allow-clear="false" />
 *
 * Per-row usage (per-row model, e.g. one row inside a list of
 * SurveyQuestion rows on a Survey edit page). Pass `inputAttr`
 * to switch from the default `data-field` to a custom data
 * attribute the row's autosave listener owns. Pass `dataExtras`
 * to forward any extra row-identity attributes (commonly the
 * row's primary key) onto the hidden input so the per-row
 * payload builder can read them:
 *
 *   <x-tssg.segmented-toggle
 *       :model="$question"
 *       name="score_direction"
 *       :options="$scoreDirections"
 *       label="Score direction"
 *       input-attr="question-field"
 *       :data-extras="['question-id' => $qid]" />
 *
 * The component renders `data-question-field="score_direction"`
 * (instead of `data-field=`), plus `data-question-id="<qid>"`,
 * on the hidden input. The group div carries
 * `data-toggle-attr="question-field"` so segmented-toggle.js
 * looks up the sibling input via the right attribute name.
 *
 * Initial value comes from the model attribute. If the
 * attribute is null/'' AND allow-clear is true, no segment is
 * active until the user picks one. If allow-clear is false,
 * the first option auto-selects on render (use for boolean-
 * style toggles where neutral doesn't make sense).
 *
 * Pass `inputId` when the same field name renders more than once
 * on a page (per-row lists), so the hidden input and its label
 * keep unique ids. Defaults to the field name, which is already
 * unique on single-model pages.
 *
 * Pass `optionHints` (value => text) to swap the helper line per
 * selection instead of cramming every option's meaning into one
 * hint. Only the active option's hint shows; the others carry an
 * inline display:none (the hint class forces display, so the
 * hidden attribute would lose). Works alongside or instead of
 * the static `hint`.
 *
 * Pass `toggleClass` for extra classes on the toggle div itself,
 * e.g. the shared `tssg-segmented-toggle--full` width variant.
 */
class SegmentedToggle extends Component
{
    use HasValidationError;
    use HasHint;

    public mixed   $model;
    public string  $name;
    public ?string $label;
    public array   $options;
    public bool    $allowClear;
    public string  $inputAttr;
    public array   $dataExtras;
    public string  $inputId;
    public array   $optionHints;
    public string  $toggleClass;

    public function __construct(
        mixed   $model,
        string  $name,
        array   $options,
        ?string $label       = null,
        bool    $allowClear  = true,
        ?string $hint        = null,
        string  $inputAttr   = 'field',
        array   $dataExtras  = [],
        ?string $inputId     = null,
        array   $optionHints = [],
        string  $toggleClass = ''
    ) {
        $this->model            = $model;
        $this->name             = $name;
        $this->label            = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->options          = $options;
        $this->allowClear       = $allowClear;
        $this->hint             = $hint;
        $this->inputAttr        = $inputAttr;
        $this->dataExtras       = $dataExtras;
        $this->inputId          = $inputId ?: $name;
        $this->optionHints      = $optionHints;
        $this->toggleClass      = $toggleClass;
        $this->baseWrapperClass = 'field segmented-toggle-field';
        $this->baseInputClass   = 'autosave-field';
    }

    /**
     * Current value for initial render. Returns string for
     * stable comparison with option keys (which may arrive as
     * int keys from PHP arrays).
     */
    public function currentValue(): string
    {
        $value = $this->model->{$this->name} ?? null;

        if ($value === null || $value === '') {
            if (!$this->allowClear) {
                $first = array_key_first($this->options);
                return (string) ($first ?? '');
            }
            return '';
        }

        return (string) $value;
    }

    /**
     * Whether a given option key is the active one.
     */
    public function isActive(mixed $optionKey): bool
    {
        return (string) $optionKey === $this->currentValue();
    }

    /**
     * Data-attribute name on the hidden save input. Default
     * 'field' matches every other module; per-row contexts
     * pass a distinct name (e.g. 'question-field') so the
     * row's TSSGSave listener picks the input up instead of
     * the page-level model-save listener.
     */
    public function inputAttrName(): string
    {
        return $this->inputAttr;
    }

    public function render(): string
    {
        return 'admin.components.segmented-toggle';
    }
}

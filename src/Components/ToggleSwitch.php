<?php
// src/Components/ToggleSwitch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

/**
 * On/off switch for a setting that turns something on, such as a
 * notification or a calendar layer.
 *
 * Underneath it is the same native checkbox Checkbox renders, with
 * role="switch" and the hidden 0 TriggerActive uses, so every save
 * path that reads a checkbox keeps working unchanged: save-core
 * posts 1 or 0, and a plain form post sends the 0 when it is off.
 * components.css draws the input itself as the track and its
 * ::before as the thumb. (Not "Switch": that is a PHP reserved word.)
 *
 * Usage (page-level model autosave):
 *   <x-tssg.toggle-switch :model="$model" name="notify_client" />
 *
 * Usage (a wrapper with its own save listener):
 *   <x-tssg.toggle-switch
 *       name="remind"
 *       variant="bell"
 *       label="Remind me about my visits"
 *       input-attr="calendar-pref"
 *       input-id="tssg-calendar-remind"
 *       :checked="$remind" />
 *
 * `inputAttr` names the data attribute carrying the field name, as
 * on SegmentedToggle; only the default 'field' adds autosave-field,
 * so a switch routed elsewhere never reaches model-save as well.
 *
 * `variant` is 'plain' or 'bell'. The bell variant adds a bell after
 * the track: muted with a slash while off, gold while on.
 */
class ToggleSwitch extends Component
{
    use HasValidationError;
    use HasHint;

    private const VARIANTS = ['plain', 'bell'];

    public string  $name;
    public mixed   $model;
    public ?string $label;
    public bool    $checked;
    public string  $variant;
    public string  $inputAttr;
    public string  $inputId;
    public bool    $disabled;
    public ?string $disabledReason;

    public function __construct(
        string  $name,
        mixed   $model          = null,
        ?string $label          = null,
        bool    $checked        = false,
        ?string $hint           = null,
        string  $variant        = 'plain',
        string  $inputAttr      = 'field',
        ?string $inputId        = null,
        bool    $disabled       = false,
        ?string $disabledReason = null
    ) {
        $this->name           = $name;
        $this->model          = $model;
        $this->label          = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->checked        = $checked;
        $this->hint           = $hint;
        $this->variant        = in_array($variant, self::VARIANTS, true) ? $variant : 'plain';
        $this->inputAttr      = $inputAttr;
        $this->inputId        = $inputId ?: $name;
        $this->disabled       = $disabled;
        $this->disabledReason = $disabledReason;

        $this->baseWrapperClass = 'field tssg-switch-field tssg-switch-field--' . $this->variant
            . ($disabled ? ' is-disabled' : '');
        $this->baseInputClass   = 'tssg-switch__input'
            . ($inputAttr === 'field' ? ' autosave-field' : '');
    }

    /**
     * Whether the switch renders on.
     * Priority: model value > explicit checked prop.
     */
    public function isChecked(): bool
    {
        if (isset($this->model->{$this->name})) {
            return (bool) $this->model->{$this->name};
        }

        return $this->checked;
    }

    /**
     * Data attribute carrying the field name on the input.
     */
    public function inputAttrName(): string
    {
        return $this->inputAttr;
    }

    /**
     * Whether the reason for a disabled switch should show.
     */
    public function showsDisabledReason(): bool
    {
        return $this->disabled
            && $this->disabledReason !== null
            && trim($this->disabledReason) !== '';
    }

    public function render(): string
    {
        return 'admin.components.toggle-switch';
    }
}

<?php
// src/Components/SettingInputNumber.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

class SettingInputNumber extends Component
{
    public string $name;
    public string $label;
    public $value;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;
    // HTML allows a fractional step (step="0.25") and the keyword
    // "any", and min/max follow the same rule. Typing these as int
    // narrowed "0.25" to 0 and raised a PHP 8.1 deprecation on every
    // render that passed one.
    public int|float|string|null $min;
    public int|float|string|null $max;
    public int|float|string|null $step;
    public ?string $placeholder;

    public function __construct(
        string $name,
        string $label,
        $value = null,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null,
        int|float|string|null $min = null,
        int|float|string|null $max = null,
        int|float|string|null $step = 1,
        ?string $placeholder = null
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->value = $value;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
        $this->min = $min;
        $this->max = $max;
        $this->step = $step;
        $this->placeholder = $placeholder;
    }

    public function render()
    {
        return 'admin.components.setting-input-number';
    }
}
<?php
// src/Components/InputNumber.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

class InputNumber extends Component
{
    use HasValidationError;
    use HasHint;

    // HTML allows a fractional step (step="0.25") and the keyword
    // "any", and min/max follow the same rule. Typing these as int
    // narrowed "0.25" to 0 and raised a PHP 8.1 deprecation on every
    // render that passed one.
    public mixed                 $model;
    public string                $name;
    public ?string               $label;
    public int|float|string|null $min;
    public int|float|string|null $max;
    public int|float|string|null $step;
    public ?string               $placeholder;

    public function __construct(
        mixed                 $model,
        string                $name,
        ?string               $label       = null,
        int|float|string|null $min         = null,
        int|float|string|null $max         = null,
        int|float|string|null $step        = 1,
        ?string               $placeholder = null,
        ?string               $hint        = null
    ) {
        $this->model            = $model;
        $this->name             = $name;
        $this->label            = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->min              = $min;
        $this->max              = $max;
        $this->step             = $step;
        $this->placeholder      = $placeholder;
        $this->hint             = $hint;
        $this->baseWrapperClass = 'field number-field';
        $this->baseInputClass   = 'widefat autosave-field';
    }

    public function value(): mixed
    {
        return $this->model->{$this->name} ?? null;
    }

    public function render(): string
    {
        return 'admin.components.input-number';
    }
}

<?php
// src/Components/Field.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

class Field extends Component
{
    use HasValidationError;
    use HasHint;

    public mixed   $model;
    public string  $name;
    public string  $label;
    public string  $type;
    public string  $placeholder;
    public bool    $required;
    public bool    $autosave;

    public function __construct(
        mixed   $model,
        string  $name,
        ?string $label       = null,
        string  $type        = 'text',
        string  $placeholder = '',
        bool    $required    = false,
        ?string $hint        = null,
        bool    $autosave    = true,
    ) {
        $this->model       = $model;
        $this->name        = $name;
        $this->label       = $label
            ?? ucfirst(
                str_replace('_', ' ', $name)
            );
        $this->type        = $type;
        $this->placeholder = $placeholder;
        $this->required    = $required;
        $this->hint        = $hint;
        $this->autosave    = $autosave;
        $this->baseWrapperClass =
            'field text-field';
        $this->baseInputClass =
            'widefat autosave-field';
    }

    public function value(): mixed
    {
        return $this->model->{$this->name} ?? '';
    }

    /**
     * Returns the data-format value for input-format.js,
     * or null if no formatting applies to this field.
     */
    public function dataFormat(): ?string
    {
        if ($this->type === 'tel') {
            return 'phone';
        }

        if ($this->name === 'zip'
            || $this->name === 'postal_code'
            || str_ends_with($this->name, '_zip')
        ) {
            return 'postal';
        }

        if ($this->name === 'ein_tin') {
            return 'ein';
        }

        // Currency fields: names ending in _amount or explicitly typed
        if (str_ends_with($this->name, '_amount')) {
            return 'currency';
        }

        return null;
    }

    /**
     * Effective input type. Currency fields render as text
     * with inputmode="decimal" so the mask can add commas
     * while still showing a numeric keyboard on mobile.
     */
    public function effectiveType(): string
    {
        if ($this->dataFormat() === 'currency') {
            return 'text';
        }

        return $this->type;
    }

    /**
     * HTML inputmode attribute for mobile keyboards.
     */
    public function inputMode(): ?string
    {
        if ($this->dataFormat() === 'currency') {
            return 'decimal';
        }

        return null;
    }

    public function render(): string
    {
        return 'admin.components.field';
    }
}

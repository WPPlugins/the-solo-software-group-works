<?php
// src/Components/Checkbox.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

class Checkbox extends Component
{
    use HasValidationError;
    use HasHint;

    public mixed   $model;
    public string  $name;
    public string  $label;
    public bool    $checked;

    public function __construct(
        mixed   $model,
        string  $name,
        ?string $label   = null,
        bool    $checked = false,
        ?string $hint    = null
    ) {
        $this->model            = $model;
        $this->name             = $name;
        $this->label            = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->checked          = $checked;
        $this->hint             = $hint;
        $this->baseWrapperClass = 'field checkbox-field';
        $this->baseInputClass   = 'autosave-field';
    }

    /**
     * Determines if checkbox should be checked.
     * Priority: model value > explicit checked prop > false
     */
    public function isChecked(): bool
    {
        if (isset($this->model->{$this->name})) {
            return (bool) $this->model->{$this->name};
        }

        return $this->checked;
    }

    public function render(): string
    {
        return 'admin.components.checkbox';
    }
}

<?php
// src/Components/Textarea.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

class Textarea extends Component
{
    use HasValidationError;
    use HasHint;

    public mixed   $model;
    public string  $name;
    public ?string $label;
    public int     $rows;
    public string  $placeholder;

    public function __construct(
        mixed   $model,
        string  $name,
        ?string $label       = null,
        int     $rows        = 8,
        string  $placeholder = '',
        ?string $hint        = null
    ) {
        $this->model            = $model;
        $this->name             = $name;
        $this->label            = $label ?? ucfirst(str_replace('_', ' ', $name));
        $this->rows             = $rows;
        $this->placeholder      = $placeholder;
        $this->hint             = $hint;
        $this->baseWrapperClass = 'field textarea-field';
        $this->baseInputClass   = 'widefat autosave-field';
    }

    public function value(): string
    {
        return $this->model->{$this->name} ?? '';
    }

    public function render(): string
    {
        return 'admin.components.textarea';
    }
}

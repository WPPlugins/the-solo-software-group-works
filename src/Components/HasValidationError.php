<?php
// src/Components/HasValidationError.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\ValidationError;

/**
 * HasValidationError — shared validation display logic for Blade components.
 *
 * Add to any component class that needs error/warning/info display.
 * Eliminates duplication of error(), wrapperClass(), inputClass() across
 * Field, Checkbox, Select, Textarea, InputNumber, etc.
 *
 * Usage:
 *   use HasValidationError;
 *
 * Set base classes in the component constructor:
 *   $this->baseWrapperClass = 'field textarea-field';
 *   $this->baseInputClass   = 'widefat autosave-field';
 */
trait HasValidationError
{
    /**
     * Base CSS class for the outer wrapper div.
     * Set in the component constructor per component type.
     * e.g. 'field text-field', 'field checkbox-field', 'field select-field'
     */
    protected string $baseWrapperClass = 'field';

    /**
     * Base CSS class for the input/textarea/select element.
     * Set in the component constructor per component type.
     */
    protected string $baseInputClass = 'widefat autosave-field';

    /**
     * Returns a ValidationError set by a controller before render, else null.
     *
     * Override in the component class when a controller needs to pass
     * a server-side error for SSR display (e.g. after an AJAX button action).
     * During normal autosave, errors are handled entirely by JS.
     */
    public function error(): ?ValidationError
    {
        return null;
    }

    /**
     * Outer wrapper div CSS classes.
     * Appends has-{level} when a ValidationError is present.
     */
    public function wrapperClass(): string
    {
        $error = $this->error();

        return $error
            ? $this->baseWrapperClass . ' has-' . $error->level
            : $this->baseWrapperClass;
    }

    /**
     * Input / textarea / select element CSS classes.
     * Appends input-{level} when a ValidationError is present.
     */
    public function inputClass(): string
    {
        $error = $this->error();

        return $error
            ? $this->baseInputClass . ' input-' . $error->level
            : $this->baseInputClass;
    }
}

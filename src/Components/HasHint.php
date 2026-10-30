<?php
// src/Components/HasHint.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

/**
 * HasHint -- shared hint text support for Blade components.
 *
 * Add to any field component that shows a subdued helper line
 * below the input. Eliminates the duplicated $hint property
 * and the @if($hint) render block across Field, Select,
 * Checkbox, Textarea, InputNumber, SegmentedToggle, etc.
 *
 * Usage:
 *   use HasHint;
 *
 * Assign in the constructor:
 *   $this->hint = $hint;
 *
 * Render in the component blade with the shared partial:
 *   @include('admin.components.partials.hint')
 */
trait HasHint
{
    /**
     * Subdued helper text shown below the field. Null hides it.
     */
    public ?string $hint = null;

    /**
     * Whether a hint should render.
     */
    public function hasHint(): bool
    {
        return $this->hint !== null && trim($this->hint) !== '';
    }
}

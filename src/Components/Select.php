<?php
// src/Components/Select.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;

/**
 * Native select, optionally enhanced into a searchable combobox.
 *
 * A header value renders the empty option, which is what makes the
 * field clearable once a value is set. emptyText replaces the
 * generic no-results line the combobox shows when there is nothing
 * to choose from, so a picker can explain why it is empty rather
 * than leaving the user to guess.
 *
 * addNewOptions puts one or more create links at the head of the
 * combobox list, for a picker whose target does not exist yet. Each
 * is ['label' => string, 'url' => string], and the controller bakes
 * the return trip into the url. Distinct from creatable, which
 * captures a free-text value rather than opening another record.
 */
class Select extends Component
{
    use HasValidationError;
    use HasHint;

    public mixed   $model;
    public string  $name;
    public string  $label;
    public array   $options;
    public ?string $header;
    public bool    $searchable;
    public bool    $creatable;
    public bool    $disabled;
    public bool    $autosave;
    public ?string $emptyText;
    public array   $addNewOptions;

    public function __construct(
        mixed   $model,
        string  $name,
        ?string $label      = null,
        array   $options    = [],
        ?string $header     = null,
        bool    $searchable = false,
        ?string $hint       = null,
        bool    $creatable  = false,
        bool    $disabled   = false,
        bool    $autosave   = true,
        ?string $emptyText  = null,
        array   $addNewOptions = []
    ) {
        $this->model      = $model;
        $this->name       = $name;
        $this->label      = $label
            ?? ucfirst(
                str_replace('_', ' ', $name)
            );
        $this->options    = $options;
        $this->header     = $header;
        $this->searchable = $searchable;
        $this->hint       = $hint;
        $this->creatable  = $creatable;
        $this->disabled   = $disabled;
        $this->autosave   = $autosave;
        $this->emptyText  = $emptyText;
        $this->addNewOptions = $addNewOptions;
        $this->baseWrapperClass =
            'field select-field';
        $this->baseInputClass =
            'widefat autosave-field';
    }

    public function value(): string
    {
        return $this->model->{$this->name} ?? '';
    }

    /**
     * Create links as a JSON payload for the combobox. Empty string
     * when there are none or the field is locked, so the attribute
     * is omitted and a read-only picker offers no way to add.
     */
    public function addNewJson(): string
    {
        if ($this->disabled || $this->addNewOptions === []) {
            return '';
        }

        return (string) wp_json_encode(array_values($this->addNewOptions));
    }

    public function render(): string
    {
        return 'admin.components.select';
    }
}

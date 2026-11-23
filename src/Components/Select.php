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
 * addNewOptions adds one or more create rows to the combobox list,
 * at its head until a term is typed and after the matches from then
 * on, for a picker whose target does not exist yet. Each
 * is ['label' => string, 'url' => string], a link the controller bakes
 * the return trip into, or ['label' => string, 'event' => string], a
 * row that triggers tssg:searchable-add-new with that key on the
 * select, for a picker that creates in a modal on the same page and
 * answers with TSSGSearchable.addOption(). Distinct from creatable,
 * which captures a free-text value rather than opening another record.
 *
 * An option whose text is an array is a group: its key is the
 * heading and the array its options (value => text), drawn as an
 * optgroup, which a native select shows as a heading and the
 * combobox as a heading row above the group's matches.
 *
 * remoteAction names an admin AJAX action the combobox posts {term}
 * to as the user types, answered with options: [{value, label}]; the
 * rendered options then hold only the chosen value, which survives
 * every search (searchable-select.js, Remote source).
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
    public ?string $remoteAction;
    public int     $remoteMin;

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
        array   $addNewOptions = [],
        ?string $remoteAction  = null,
        int     $remoteMin     = 2
    ) {
        $this->model      = $model;
        $this->name       = $name;
        $this->label      = $label
            ?? ucfirst(
                str_replace('_', ' ', $name)
            );
        $this->options    = $options;
        $this->header     = $header;
        $this->searchable = $searchable || $remoteAction !== null;
        $this->hint       = $hint;
        $this->creatable  = $creatable;
        $this->disabled   = $disabled;
        $this->autosave   = $autosave;
        $this->emptyText  = $emptyText;
        $this->addNewOptions = $addNewOptions;
        $this->remoteAction  = $remoteAction;
        $this->remoteMin     = max(1, $remoteMin);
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

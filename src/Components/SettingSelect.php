<?php
// src/Components/SettingSelect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Settings\Settings;

/**
 * Select row for settings pages: a form-table row whose select
 * carries data-autosave-key, searchable where the list is long.
 *
 * held is for a setting an app holds fixed (the home currency
 * once Books is set up, AbstractApp::heldSettings()): the row
 * shows the chosen option as text with no autosave wiring, so
 * nothing posts it, and the holder's sentence takes the
 * description's place, as SettingAmountField draws a managed
 * value. The component asks Settings::heldBy() for the key it
 * autosaves, so a page names nothing; passing held overrides it.
 */
class SettingSelect extends Component
{
    public string $name;
    public string $label;
    public array $options;
    public $value;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;
    public bool $searchable;
    public ?string $held;

    public function __construct(
        string $name,
        string $label,
        array $options,
        $value = '',
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null,
        bool $searchable = false,
        ?string $held = null
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->options = $options;
        $this->value = $value;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
        $this->searchable = $searchable;
        $this->held = $held ?? ($autosaveKey ? Settings::heldBy($autosaveKey) : null);
    }

    /** The chosen option as its label, for a held row. */
    public function chosenLabel(): string
    {
        return (string) ($this->options[$this->value] ?? $this->value);
    }

    public function render()
    {
        return 'admin.components.setting-select';
    }
}

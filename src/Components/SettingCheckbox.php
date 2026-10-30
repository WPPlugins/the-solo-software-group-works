<?php
// src/Components/SettingCheckbox.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

class SettingCheckbox extends Component
{
    public string $name;
    public string $label;
    public bool $checked;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;

    public function __construct(
        string $name,
        string $label,
        bool $checked = false,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->checked = $checked;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
    }

    public function render()
    {
        return 'admin.components.setting-checkbox';
    }
}
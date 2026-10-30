<?php
// src/Components/SettingSelect.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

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

    public function __construct(
        string $name,
        string $label,
        array $options,
        $value = '',
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null,
        bool $searchable = false
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->options = $options;
        $this->value = $value;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
        $this->searchable = $searchable;
    }

    public function render()
    {
        return 'admin.components.setting-select';
    }
}
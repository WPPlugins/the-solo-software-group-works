<?php
// src/Components/SettingToggleSwitch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Settings-page switch: the SettingCheckbox form-table row with a
 * ToggleSwitch track in place of the box.
 *
 * The input is the same checkbox SettingCheckbox renders, carrying
 * data-autosave-key and autosave-setting, so settings-save.js saves
 * it unchanged (1 or 0) and injects its .field-message into the
 * cell on an error. role="switch" is what components.css draws as
 * the track.
 *
 * Usage:
 *   <x-tssg.setting-toggle-switch
 *       name="settings[notify_new_lead]"
 *       label="New lead"
 *       variant="bell"
 *       autosave-key="notify_new_lead"
 *       :checked="$notifyNewLead"
 *       description="Email me when a lead comes in" />
 */
class SettingToggleSwitch extends Component
{
    private const VARIANTS = ['plain', 'bell'];

    public string $name;
    public string $label;
    public bool $checked;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;
    public string $variant;

    public function __construct(
        string $name,
        string $label,
        bool $checked = false,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null,
        string $variant = 'plain'
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->checked = $checked;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
        $this->variant = in_array($variant, self::VARIANTS, true) ? $variant : 'plain';
    }

    public function render()
    {
        return 'admin.components.setting-toggle-switch';
    }
}

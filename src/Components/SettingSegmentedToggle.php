<?php
// src/Components/SettingSegmentedToggle.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Segmented toggle for settings pages: the settings-flavored
 * sibling of SegmentedToggle. That component is model-bound and
 * saves through data-field; settings pages have no page model,
 * so this one renders the same pill group markup with the
 * hidden input carrying data-autosave-key instead. Zero JS
 * changes: segmented-toggle.js reads the group's
 * data-toggle-attr to find the input, and settings-save.js
 * already binds every [data-autosave-key] change.
 *
 * Table-row layout matching the other Setting* components.
 *
 * Usage:
 *   <x-tssg.setting-segmented-toggle
 *       setting-key="ai_provider_mode"
 *       label="AI Provider"
 *       :options="$aiModeOptions"
 *       :value="$aiProviderMode"
 *       description="..." />
 */
class SettingSegmentedToggle extends Component
{
    public string  $settingKey;
    public string  $label;
    public array   $options;
    public string  $value;
    public ?string $description;

    public function __construct(
        string  $settingKey,
        string  $label,
        array   $options,
        mixed   $value       = '',
        ?string $description = null
    ) {
        $this->settingKey  = $settingKey;
        $this->label       = $label;
        $this->options     = $options;
        $this->value       = (string) $value;
        $this->description = $description;
    }

    /**
     * Current value for initial render, first option when the
     * stored value is blank or no longer offered (a Premium
     * install never renders a stored managed value it cannot
     * use).
     */
    public function currentValue(): string
    {
        if ($this->value !== '' && array_key_exists($this->value, $this->options)) {
            return $this->value;
        }

        $first = array_key_first($this->options);

        return (string) ($first ?? '');
    }

    public function isActive(mixed $optionKey): bool
    {
        return (string) $optionKey === $this->currentValue();
    }

    public function render(): string
    {
        return 'admin.components.setting-segmented-toggle';
    }
}

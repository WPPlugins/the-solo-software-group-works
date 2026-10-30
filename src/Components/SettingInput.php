<?php
// src/Components/SettingInput.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Setting input field.
 *
 * Renders a single labeled input row with autosave support.
 * Used in both global settings tabs (settings-save.js) and the
 * user settings tab (user-settings-save.js) by switching the
 * data attribute via the $saveAttr prop.
 *
 * Password types render with a Show/Hide toggle (setting-reveal.js)
 * so credentials like API keys can be visually verified after save.
 *
 * Props:
 *   name        - form name (e.g. "settings[stripe_secret_key]")
 *   label       - visible label
 *   value       - current value
 *   type        - input type (text, email, tel, password, number, etc.)
 *   placeholder - placeholder text
 *   description - hint text under the field
 *   autosaveKey - the value used in the data-{saveAttr} attribute
 *   id          - DOM id (defaults to derived from name)
 *   class       - extra CSS classes
 *   saveAttr    - data attribute name used for autosave routing.
 *                 Default 'autosave-key' routes through settings-save.js.
 *                 Pass 'user-setting-key' to route through
 *                 user-settings-save.js.
 *   required    - renders a subdued "* Required" note under
 *                 the label
 */
class SettingInput extends Component
{
    public string  $name;
    public string  $label;
    public mixed   $value;
    public string  $type;
    public ?string $placeholder;
    public ?string $description;
    public ?string $autosaveKey;
    public string  $id;
    public string  $class;
    public string  $saveAttr;
    public bool    $required;

    public function __construct(
        string  $name,
        string  $label,
        mixed   $value       = '',
        string  $type        = 'text',
        ?string $placeholder = null,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id          = null,
        string  $class       = 'regular-text',
        string  $saveAttr    = 'autosave-key',
        bool    $required    = false
    ) {
        $this->name        = $name;
        $this->label       = $label;
        $this->value       = $value;
        $this->type        = $type;
        $this->placeholder = $placeholder;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id          = $id ?? str_replace(
            ['settings[', 'user_settings[', ']'], '', $name
        );
        $this->class       = $class;
        $this->saveAttr    = $saveAttr;
        $this->required    = $required;
    }

    /**
     * Whether to render the Show/Hide toggle.
     * Currently password type only - the field still autosaves
     * normally; only the visual masking changes.
     */
    public function isRevealable(): bool
    {
        return $this->type === 'password';
    }

    public function render(): string
    {
        return 'admin.components.setting-input';
    }
}

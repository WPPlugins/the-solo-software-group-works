<?php
// src/Components/SettingInput.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Repository\SettingsRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * Setting input field.
 *
 * Renders a single labeled input row with autosave support.
 * Used in both global settings tabs (settings-save.js) and the
 * user settings tab (user-settings-save.js) by switching the
 * data attribute via the $saveAttr prop.
 *
 * A password field is a secret's: it draws x-tssg.secret-input, which
 * shows a saved key as its last four with Replace and never as a filled
 * field (security pass 5, D7). The saved key is read here, from the
 * setting the field saves, as x-tssg.setting-address reads its own
 * keys, and never from a value handed in, so no caller can put a secret
 * or a mask on the page. Whether the key may be removed from here, and
 * by what name, is SettingKeys::REMOVABLE_SECRETS's.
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
    public bool    $secretSaved      = false;
    public string  $secretEnds       = '';
    public ?string $secretRemoveName = null;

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

        if ($this->isSecret()) {
            $stored = $autosaveKey !== null && $saveAttr === 'autosave-key'
                ? Settings::string($autosaveKey, '')
                : '';

            $this->value            = '';
            $this->secretSaved      = $stored !== '';
            $this->secretEnds       = SettingsRepository::lastFour($stored);
            $this->secretRemoveName = $autosaveKey !== null && $saveAttr === 'autosave-key'
                ? (SettingKeys::REMOVABLE_SECRETS[$autosaveKey] ?? null)
                : null;
        }
    }

    /** Whether the field is a secret's, drawn by x-tssg.secret-input. */
    public function isSecret(): bool
    {
        return $this->type === 'password';
    }

    public function render(): string
    {
        return 'admin.components.setting-input';
    }
}

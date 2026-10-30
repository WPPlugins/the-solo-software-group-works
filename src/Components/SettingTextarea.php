<?php
// src/Components/SettingTextarea.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Setting textarea field, the multi-line sibling of SettingInput.
 *
 * $saveAttr picks the autosave route the same way: the default
 * 'autosave-key' saves through settings-save.js, and
 * 'user-setting-key' (My Profile) through user-settings-save.js.
 * The autosave-setting class stays on either way, since
 * textarea.js binds the clear and revert buttons and the
 * original-value refresh to it.
 */
class SettingTextarea extends Component
{
    public string $name;
    public string $label;
    public $value;
    public int $rows;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;
    public string $class;
    public string $saveAttr;

    public function __construct(
        string $name,
        string $label,
        $value = '',
        int $rows = 3,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id = null,
        string $class = 'large-text',
        string $saveAttr = 'autosave-key'
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->value = $value;
        $this->rows = $rows;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id = $id ?? str_replace(['settings[', ']'], '', $name);
        $this->class = $class;
        $this->saveAttr = $saveAttr;
    }

    public function render()
    {
        return 'admin.components.setting-textarea';
    }
}
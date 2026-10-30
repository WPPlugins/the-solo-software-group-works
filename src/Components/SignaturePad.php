<?php
// src/Components/SignaturePad.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Reusable canvas signature pad.
 *
 * Two modes, both backed by signature-pad.js:
 *
 *   Autosave (settings): pass inputName + autosaveKey. A hidden input
 *   is rendered with the autosave data attribute and the pad self
 *   initializes, writing the drawn PNG into that input on change so
 *   save-core persists it. saveAttr selects the autosave channel
 *   ('user-setting-key' for the User tab, 'autosave-key' for global
 *   settings). Autosave pads start locked and show an Edit control so a
 *   scroll drag does not leave a stray mark.
 *
 *   Manual (in-person modal): omit inputName. No hidden input is
 *   rendered and the pad does not self-initialize; the consuming
 *   script calls TSSGSignaturePad.init() and reads toDataURL() on
 *   submit. Manual pads stay drawable.
 *
 * Usage:
 *   <x-tssg.signature-pad
 *       inputName="user_settings[user_signature]"
 *       inputId="user_signature"
 *       autosaveKey="user_signature"
 *       saveAttr="user-setting-key"
 *       :value="$userSettings['user_signature']" />
 */
class SignaturePad extends Component
{
    public ?string $inputName;
    public string  $inputId;
    public ?string $autosaveKey;
    public string  $saveAttr;
    public string  $value;
    public ?int    $height;
    public string  $label;
    public string  $clearLabel;
    public string  $editLabel;
    public bool    $autoInit;

    public function __construct(
        ?string $inputName   = null,
        ?string $inputId     = null,
        ?string $autosaveKey = null,
        string  $saveAttr    = 'user-setting-key',
        string  $value       = '',
        ?int    $height      = null,
        string  $label       = '',
        string  $clearLabel  = 'Clear',
        string  $editLabel   = 'Edit'
    ) {
        $this->inputName   = $inputName;
        $this->inputId     = $inputId ?? ($inputName !== null
            ? str_replace(['settings[', 'user_settings[', ']'], '', $inputName)
            : '');
        $this->autosaveKey = $autosaveKey;
        $this->saveAttr    = $saveAttr;
        $this->value       = $value;
        $this->height      = $height;
        $this->label       = $label;
        $this->clearLabel  = $clearLabel;
        $this->editLabel   = $editLabel;

        // Self-initialize (and wire autosave) only when there is a
        // hidden input with an autosave key to write into.
        $this->autoInit = $inputName !== null && $autosaveKey !== null;
    }

    public function render(): string
    {
        return 'admin.components.signature-pad';
    }
}

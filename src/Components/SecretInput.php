<?php
// src/Components/SecretInput.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * A secret's field: an API key, a token or a signing secret. A saved
 * one is drawn as the words "Saved, ends in 1234" with Replace beside
 * them, never as a filled password field (security pass 5, D7: two
 * outside reviewers read the old mask, revealed by Show, as the key).
 * Replace opens an empty field where a new key is typed and saved the
 * way the field saves, an autosaved setting or the page's own button,
 * and Cancel closes it with the saved key as it was. Remove, where a
 * key may be removed (SettingKeys::REMOVABLE_SECRETS), asks first and
 * then clears the key on an explicit flag (SettingsSaveHandler). A
 * field with no saved key is the plain field with Show it always was.
 *
 * The page carries the last four characters and nothing more: the
 * caller hands in SettingsRepository::lastFour() of what was saved,
 * never the secret, and the field itself is always empty. An empty or
 * untouched field saves nothing over a saved key (SettingsSaveHandler,
 * and each page that posts its own key): a key is replaced or removed,
 * never cleared by an empty field. A setting's field is saved
 * when it is left, never half typed (data-save-when-left, save-core.js),
 * so Cancel is always in time.
 *
 * Every secret field is this component: x-tssg.setting-input draws it
 * for type="password", and the license panel and a bank connection's
 * key draw it directly. secret-input.js moves between the two states,
 * repaints the line after an autosave, and gives a page that posts its
 * own key TSSGSecret to repaint after its answer.
 *
 * Props:
 *   id          - the input's DOM id
 *   label       - the field's name, for Replace's accessible name
 *   saved       - whether a key is saved
 *   ends        - its last four ('' for none, or one too short to show)
 *   name        - the input's form name
 *   autosaveKey - the setting it autosaves, if it does
 *   saveAttr    - the autosave data attribute, as x-tssg.setting-input
 *   placeholder - shown in the empty field
 *   inputClass  - the input's classes
 *   reveal      - whether the field has Show (settings pages load it)
 *   replaceable - whether a saved key may be replaced from here (an
 *                 active license may not: it is deactivated first)
 *   removeName  - the key's name in Remove's question ("OpenAI key");
 *                 null draws no Remove. An autosaved setting's alone,
 *                 since Remove posts the setting's own save
 */
class SecretInput extends Component
{
    public string  $id;
    public string  $label;
    public bool    $saved;
    public string  $ends;
    public ?string $name;
    public ?string $autosaveKey;
    public string  $saveAttr;
    public ?string $placeholder;
    public string  $inputClass;
    public bool    $reveal;
    public bool    $replaceable;
    public ?string $removeName;

    public function __construct(
        string  $id,
        string  $label       = '',
        bool    $saved       = false,
        string  $ends        = '',
        ?string $name        = null,
        ?string $autosaveKey = null,
        string  $saveAttr    = 'autosave-key',
        ?string $placeholder = null,
        string  $inputClass  = 'regular-text',
        bool    $reveal      = true,
        bool    $replaceable = true,
        ?string $removeName  = null
    ) {
        $this->id          = $id;
        $this->label       = $label;
        $this->saved       = $saved;
        $this->ends        = $saved ? $ends : '';
        $this->name        = $name;
        $this->autosaveKey = $autosaveKey;
        $this->saveAttr    = $saveAttr;
        $this->placeholder = $placeholder;
        $this->inputClass  = $inputClass;
        $this->reveal      = $reveal;
        $this->replaceable = $replaceable;
        $this->removeName  = $autosaveKey !== null ? $removeName : null;
    }

    /** Replace's accessible name, which says whose key it replaces where a page has several. */
    public function replaceLabel(): string
    {
        return $this->label !== '' ? 'Replace ' . $this->label : 'Replace';
    }

    /** Remove's accessible name, as Replace's. */
    public function removeLabel(): string
    {
        return $this->label !== '' ? 'Remove ' . $this->label : 'Remove';
    }

    /** The question Remove asks before the key goes, in plain words. */
    public function removeQuestion(): string
    {
        return 'Remove the saved ' . $this->removeName
            . '? Anything that uses it stops working until a new key is saved.';
    }

    public function render(): string
    {
        return 'admin.components.secret-input';
    }
}

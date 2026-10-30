<?php
// src/Components/SettingFileUpload.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Handlers\FileUploadHandler;

/**
 * Single-file upload field for settings tabs.
 *
 * Supports both global and per-user save contexts via the $saveAttr
 * prop. Default 'autosave-key' routes through settings-save.js. Pass
 * 'user-setting-key' to route through user-settings-save.js (used by
 * the User tab for the photo field).
 *
 * Branding image fields accept JPEG and PNG only. Pass a $crop mode to
 * route the upload through the crop modal first: 'square' for a fixed
 * uniform avatar (circular preview), 'free' for a logo (aspect kept).
 * The size hint is driven from the real upload cap.
 */
class SettingFileUpload extends Component
{
    public string $name;
    public string $label;
    public ?string $currentUrl;
    public ?string $description;
    public ?string $autosaveKey;
    public string $id;
    public string $accept;
    public string $uploadDir;
    public bool $showPreview;
    public ?string $crop;
    public string $saveAttr;
    public string $hint;

    public function __construct(
        string  $name,
        string  $label,
        ?string $currentUrl  = null,
        ?string $description = null,
        ?string $autosaveKey = null,
        ?string $id          = null,
        string  $accept      = 'image/jpeg,image/png',
        string  $uploadDir   = 'settings',
        bool    $showPreview = true,
        ?string $crop        = null,
        string  $saveAttr    = 'autosave-key'
    ) {
        $this->name        = $name;
        $this->label       = $label;
        $this->currentUrl  = $currentUrl;
        $this->description = $description;
        $this->autosaveKey = $autosaveKey;
        $this->id          = $id ?? str_replace(
            ['settings[', 'user_settings[', ']'], '', $name
        );
        $this->accept      = $accept;
        $this->uploadDir   = $uploadDir;
        $this->showPreview = $showPreview;
        $this->crop        = $crop;
        $this->saveAttr    = $saveAttr;

        $cap = size_format(FileUploadHandler::maxBytes());
        $this->hint = str_contains($accept, 'image')
            ? "PNG or JPG up to {$cap}"
            : "Any file up to {$cap}";
    }

    public function render()
    {
        return 'admin.components.setting-file-upload';
    }
}

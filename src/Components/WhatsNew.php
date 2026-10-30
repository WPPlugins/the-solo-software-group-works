<?php
// src/Components/WhatsNew.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\DismissibleRegistry;
use TSSG\Works\Service\ReleaseNotes;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * "What's new" card for the dashboard: the running version's
 * changelog entry, shown to each person once after an update
 * until they dismiss it.
 *
 * It shows only on a site that was updated to this version
 * (UpgradeRunner records the version it came from), never on a
 * fresh install, where nothing is new to anyone. A dismissal is
 * stored with the plugin version it was made under
 * (DismissibleRegistry), so the next release shows the card
 * again without anything being reset.
 */
class WhatsNew extends Component
{
    public bool   $visible;
    public string $version;
    /** @var string[] */
    public array  $notes;

    public function __construct()
    {
        $this->version = TSSG_WORKS_VERSION;
        $this->notes   = [];
        $this->visible = false;

        if (Settings::string(SettingKeys::UPDATED_FROM, '') === ''
            || DismissibleRegistry::dismissedUnder('whats_new') === TSSG_WORKS_VERSION
        ) {
            return;
        }

        $this->notes   = ReleaseNotes::current();
        $this->visible = $this->notes !== [];
    }

    public function render(): string
    {
        return 'admin.components.whats-new';
    }
}

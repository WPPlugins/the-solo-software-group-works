<?php
// src/Components/InfoPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Sidebar info panel combining sidebar-panel + info-grid.
 *
 * Every module's info sidebar is a panel titled "Info" containing
 * a tssg-info-grid of info-item components. This shortcut avoids
 * repeating that nesting in every module.
 *
 * Usage:
 *   <x-tssg.info-panel>
 *       <x-tssg.info-item label="Type" type="badge" ... />
 *       <x-tssg.info-item label="Status" type="badge" ... />
 *       <x-tssg.info-item label="Created" type="date" ... />
 *   </x-tssg.info-panel>
 *
 *   <x-tssg.info-panel title="Details">
 *       ...
 *   </x-tssg.info-panel>
 */
class InfoPanel extends Component
{
    public string $title;
    public ?string $id;

    public function __construct(
        string  $title = 'Info',
        ?string $id    = null
    ) {
        $this->title = $title;
        $this->id    = $id;
    }

    public function render(): string
    {
        return 'admin.components.info-panel';
    }
}

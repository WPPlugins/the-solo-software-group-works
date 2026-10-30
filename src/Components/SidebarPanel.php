<?php
// src/Components/SidebarPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Sidebar panel wrapper for edit page sidebars.
 *
 * Replaces the repeated div.tssg-sidebar-panel > div.tssg-sidebar-panel-body
 * > h3.tssg-sidebar-panel-title pattern used in every sidebar blade.
 *
 * Pass layout="actions" to render the slot inside .tssg-sidebar-actions, which
 * owns the vertical rhythm for stacked action buttons. Leave it unset for info
 * panels and other content. An actions panel also marks itself as the scroll
 * target for the mobile actions pill.
 *
 * Usage:
 *   <x-tssg.sidebar-panel title="Actions" layout="actions">
 *       ... buttons ...
 *   </x-tssg.sidebar-panel>
 *
 *   <x-tssg.sidebar-panel title="Send Test"
 *       description="Sends a test email using dummy data."
 *       tip="Check your spam folder.">
 *       <button>Send Test</button>
 *   </x-tssg.sidebar-panel>
 */
class SidebarPanel extends Component
{
    public string $title;
    public ?string $description;
    public ?string $tip;
    public ?string $id;
    public ?string $emptyState;
    public ?string $layout;
    public array $dataAttrs;

    public function __construct(
        string  $title,
        ?string $description = null,
        ?string $tip         = null,
        ?string $id          = null,
        ?string $emptyState  = null,
        ?string $layout      = null,
        array   $dataAttrs   = []
    ) {
        $this->title       = $title;
        $this->description = $description;
        $this->tip         = $tip;
        $this->id          = $id;
        $this->emptyState  = $emptyState;
        $this->layout      = $layout;
        $this->dataAttrs   = $dataAttrs;
    }

    /**
     * Whether this panel is the page's actions panel, and so the
     * scroll target for the mobile actions pill.
     */
    public function isActionsPanel(): bool
    {
        return $this->layout === 'actions';
    }

    public function render(): string
    {
        return 'admin.components.sidebar-panel';
    }
}

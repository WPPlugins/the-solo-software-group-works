<?php
// src/Components/Tabs.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Tab group.
 *
 * A tab's panel is the named slot of its key, or, where the page
 * passes none, the view $panels names for the key, included with
 * that key's $panelData. The settings page draws core's tabs as
 * slots and the active app's as panels (APPS.md, Settings).
 *
 * $syncUrl opts a group into writing its open tab back into
 * ?tab=, so a refresh returns to where the person was. Off by
 * default: with two groups on one page they would both claim the
 * same query parameter.
 */
class Tabs extends Component
{
    public array $tabs;
    public string $active;
    public string $id;
    public bool $syncUrl;
    public array $panels;
    public array $panelData;

    /**
     * @param array $tabs Array of tab definitions: ['key' => 'Label', ...]
     * @param string $active Currently active tab key
     * @param string|null $id Unique ID for this tab group
     * @param bool $syncUrl Mirror the open tab into the query string
     * @param array $panels Tab key => view name, for tabs with no slot
     * @param array $panelData Tab key => the data its panel view renders with
     */
    public function __construct(
        array $tabs,
        string $active = '',
        ?string $id = null,
        bool $syncUrl = false,
        array $panels = [],
        array $panelData = []
    ) {
        $this->tabs = $tabs;
        $this->active = $active ?: array_key_first($tabs);
        $this->id = $id ?? 'tabs-' . uniqid();
        $this->syncUrl = $syncUrl;
        $this->panels = $panels;
        $this->panelData = $panelData;
    }

    public function render()
    {
        return 'admin.components.tabs';
    }
}
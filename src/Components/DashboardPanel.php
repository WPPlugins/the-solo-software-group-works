<?php
// src/Components/DashboardPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * One panel on the dashboard, drawn from its entry in the app's
 * registry (DashboardLayout, APPS.md Dashboard).
 *
 * The panel's own view is rendered here, so that a panel with
 * nothing for the person (each stands down by itself, below its
 * tier or with nothing to say) leaves no frame and no handle behind,
 * and a view the build strips is passed over as @includeIf passed
 * it over. The view is handed none of the dashboard's variables;
 * every panel is a component that reads its own data.
 *
 * Around a movable panel the view adds the bar that Arrange shows in
 * the panel's place: the line item's handle and the panel's name
 * (dashboard-arrange.js). A pinned panel has no bar.
 */
class DashboardPanel extends Component
{
    public string $key;
    public string $label;
    public bool $pinned;
    public int $default;
    public HtmlString $body;

    /** @param array{key: string, label: string, view: string, pinned: bool, default: int} $panel */
    public function __construct(array $panel)
    {
        $this->key     = $panel['key'];
        $this->label   = $panel['label'];
        $this->pinned  = $panel['pinned'];
        $this->default = $panel['default'];

        $html = tssg_blade()->exists($panel['view'])
            ? trim(tssg_works_render_view($panel['view']))
            : '';

        $this->body = new HtmlString($html);
    }

    public function shouldRender(): bool
    {
        return $this->body->toHtml() !== '';
    }

    public function render(): string
    {
        return 'admin.components.dashboard-panel';
    }
}

<?php
// src/Components/ActivityPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\FormatUtils;

/**
 * Sidebar activity timeline panel.
 *
 * Renders a sidebar panel with a timeline of ActivityLog
 * entries and an empty state when none exist. Embeds data
 * attributes for JS-driven AJAX refresh after actions.
 */
class ActivityPanel extends Component
{
    public array $activity;
    public string $emptyText;
    public string $modelClass;
    public int $modelId;

    public function __construct(
        array  $activity   = [],
        string $emptyText  = 'No activity yet',
        string $modelClass = '',
        int    $modelId    = 0
    ) {
        $this->activity   = $activity;
        $this->emptyText  = $emptyText;
        $this->modelClass = $modelClass;
        $this->modelId    = $modelId;
    }

    /**
     * Format an activity event timestamp for display.
     */
    public function formatEventDate(string $date): string
    {
        return FormatUtils::date($date, 'M j, g:i A');
    }

    public function render(): string
    {
        return 'admin.components.activity-panel';
    }
}

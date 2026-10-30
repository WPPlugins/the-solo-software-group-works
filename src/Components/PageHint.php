<?php
// src/Components/PageHint.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Centered page-level hint displayed at the top of edit pages.
 *
 * Used for module-level guidance such as "Estimates are non-binding"
 * on the estimate edit page.
 *
 * Usage:
 *   <x-tssg.page-hint text="Estimates are non-binding." />
 *   <x-tssg.page-hint text="Custom tip" icon="lightbulb" />
 */
class PageHint extends Component
{
    public string $text;
    public string $icon;

    public function __construct(
        string $text,
        string $icon = 'info-outline'
    ) {
        $this->text = $text;
        $this->icon = $icon;
    }

    public function render(): string
    {
        return 'admin.components.page-hint';
    }
}

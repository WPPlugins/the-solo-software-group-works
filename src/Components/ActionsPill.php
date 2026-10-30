<?php
// src/Components/ActionsPill.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Floating jump to the Actions panel on edit pages.
 *
 * On a phone the sidebar stacks under the main column, so the
 * actions an operator came to the page for sit a long scroll
 * below the form. This pins a shortcut to them.
 *
 * Mobile only, and only where there is something to jump to:
 * actions-pill.js removes the button when the page carries no
 * actions panel, so a page without one shows nothing rather
 * than a control that scrolls to the bottom for no reason.
 *
 * Bottom-right, mirroring the AI pill on the left. It sits
 * below both the toast capsule and the floating action bar in
 * the stacking order, so either one covers it while up rather
 * than being blocked by it.
 */
class ActionsPill extends Component
{
    public function render(): string
    {
        return 'admin.components.actions-pill';
    }
}

<?php
// src/Components/CalendarDetailSheet.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * The calendar's detail sheet: one item, opened by tapping it.
 *
 * Rendered once per calendar root, empty and hidden. calendar.js
 * fills the body with the html of CalendarHandler's detail route
 * (the admin.modules.calendar.partials.detail wrapper and the
 * item's own detail-{kind} partial) and binds the sheet with
 * TSSGModalSwipe under the id 'calendar-sheet', which shows and
 * hides it with jQuery and pushes a history entry, so the phone's
 * Back closes the sheet before it leaves the page. Swiping the
 * panel down, the close button and the scrim close it too.
 *
 * A bottom sheet on phones and a popover on desktop; the shape
 * is calendar.css, the markup is the same.
 *
 * The dialog is labelled by the detail's title, which arrives
 * with the body.
 *
 * Usage:
 *   <x-tssg.calendar-detail-sheet />
 */
class CalendarDetailSheet extends Component
{
    public function render(): string
    {
        return 'admin.components.calendar-detail-sheet';
    }
}

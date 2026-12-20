<?php
// src/Components/CalendarDetailSheet.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * The calendar's detail sheet: one item, opened by tapping it.
 *
 * Rendered once per calendar root, empty and hidden, as the sheet
 * every page draws (x-tssg.sheet): a bottom sheet on a phone and a
 * popover card at a desk. calendar.js fills the body with the html
 * of CalendarHandler's detail route (the
 * admin.modules.calendar.partials.detail wrapper and the item's own
 * detail-{kind} partial) and binds the sheet with TSSGSheet under
 * the overlay id 'calendar-sheet', so the phone's Back closes it
 * before it leaves the page. Swiping the panel down, the close
 * button and the scrim close it too.
 *
 * What is the calendar's own rides the tssg-calendar-sheet class
 * (calendar.css): the kind colors its body draws with, and the two
 * lines the body shows while an item loads.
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

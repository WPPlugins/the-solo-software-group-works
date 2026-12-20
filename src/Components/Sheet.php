<?php
// src/Components/Sheet.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * A sheet that opens over a page: a scrim, a panel, a bar with the
 * grip, a title and Close, and a body.
 *
 * It is the shape the calendar's detail sheet had on its own, drawn
 * once so the next thing that opens over a page does not draw it
 * again. On a phone the panel slides up from the foot of the screen
 * and swipes shut. At a desk it is a card at the right, under the
 * page header. sheet.js (TSSGSheet) shows and hides it through
 * TSSGModalSwipe, so it is one of the overlay stack's overlays: the
 * phone's Back closes it before it leaves the page, and Escape
 * closes the top one only.
 *
 * dock changes the desk alone. A docked sheet sits at the bottom
 * right with no scrim and locks nothing, so the page behind it stays
 * in reach while something is written in it, as the assistant's
 * sheet leaves the page in reach at the left. On a phone a docked
 * sheet is the same sheet as any other.
 *
 * The body is the slot. A sheet whose body arrives later is drawn
 * empty and filled with TSSGSheet.fill(), which says so on the
 * sheet (tssg:sheet:filled) for the scripts of what was put in.
 *
 * The dialog is named by its title. A sheet with no title names the
 * element that labels it with labelledby, as the calendar's names
 * the heading that arrives with its body.
 *
 * Usage:
 *   <x-tssg.sheet id="tssg-example-sheet" title="Example">...</x-tssg.sheet>
 *   <x-tssg.sheet id="tssg-writing-sheet" title="New note" :dock="true" />
 *   <x-tssg.sheet id="tssg-calendar-detail-sheet" labelledby="tssg-calendar-sheet-title" />
 */
class Sheet extends Component
{
    public string $id;
    public string $title;
    public bool   $dock;
    public string $labelledby;

    public function __construct(
        string $id,
        string $title      = '',
        bool   $dock       = false,
        string $labelledby = ''
    ) {
        $this->id         = $id;
        $this->title      = $title;
        $this->dock       = $dock;
        $this->labelledby = $labelledby;
    }

    public function hasTitle(): bool
    {
        return $this->title !== '';
    }

    public function titleId(): string
    {
        return $this->id . '-title';
    }

    /** The element that names the dialog: the caller's own, else the bar's title. */
    public function labelId(): string
    {
        return $this->labelledby !== '' ? $this->labelledby : $this->titleId();
    }

    public function render(): string
    {
        return 'admin.components.sheet';
    }
}

<?php
// src/Components/ChoiceList.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * One answer of several, where each answer needs a line of its own
 * and often a second line under it: the group around the Choice
 * rows it is given (COMPONENTS.md, Choice list).
 *
 * The segmented toggle is the control for two or three answers of
 * a word or two. This is the control for answers too long for a
 * segment, or that each say something about themselves: how a
 * business files its taxes, when its books start. Each row is a
 * native radio in the product's skin, so the group reads to a
 * screen reader and moves with the arrow keys as radios do.
 *
 * Usage:
 *   <x-tssg.choice-list labelled-by="tssg-filing-title">
 *       <x-tssg.choice name="filing" value="schedule_c"
 *           label="Sole proprietor" note="Files a Schedule C."
 *           :checked="true" />
 *       <x-tssg.choice name="filing" value="general"
 *           label="Anything else" />
 *   </x-tssg.choice-list>
 *
 * `labelledBy` is the id of the heading that asks the question;
 * `label` names the group where no heading is on screen.
 */
class ChoiceList extends Component
{
    public ?string $labelledBy;
    public ?string $label;

    public function __construct(?string $labelledBy = null, ?string $label = null)
    {
        $this->labelledBy = $labelledBy;
        $this->label      = $label;
    }

    public function render()
    {
        return 'admin.components.choice-list';
    }
}

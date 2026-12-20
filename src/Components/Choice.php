<?php
// src/Components/Choice.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * One answer inside a ChoiceList: a radio, its label and, under
 * the label, a note that says what choosing it means. The whole
 * row is the label, so it is one tap on a phone.
 *
 * Nothing here saves. A choice is read by whatever the page posts
 * with: `inputAttr` names the data attribute the radio carries its
 * group's name in, 'choice' unless the page's script reads another,
 * as SegmentedToggle's does.
 *
 * The slot is drawn under the note, for an answer that takes a
 * field of its own (Another month, with the month and the year).
 * Attributes given to the tag land on the row, so a page can hide
 * a row or mark it for its script; the label and the note carry
 * data-choice-label and data-choice-note, for a script that
 * repaints them.
 *
 * `badge` is a word or two drawn beside the label in a pale gold
 * badge, for the answer a page recommends (Mail setup's Let Works
 * make it). A row without one is drawn as it always was.
 *
 * Usage:
 *   <x-tssg.choice name="start" value="2026-01-01"
 *       label="The start of this year" note="Jan 1, 2026"
 *       :checked="$start === '2026-01-01'"
 *       input-attr="setup-start" />
 */
class Choice extends Component
{
    public string  $name;
    public string  $value;
    public string  $label;
    public ?string $note;
    public bool    $checked;
    public string  $inputAttr;
    public string  $inputId;
    public bool    $disabled;
    public ?string $badge;

    public function __construct(
        string  $name,
        string  $value,
        string  $label,
        ?string $note      = null,
        bool    $checked   = false,
        string  $inputAttr = 'choice',
        ?string $inputId   = null,
        bool    $disabled  = false,
        ?string $badge     = null
    ) {
        $this->name      = $name;
        $this->value     = $value;
        $this->label     = $label;
        $this->note      = $note;
        $this->checked   = $checked;
        $this->inputAttr = $inputAttr;
        $this->inputId   = $inputId ?? 'tssg-choice-' . $name . '-' . preg_replace('/[^a-z0-9]+/i', '-', $value);
        $this->disabled  = $disabled;
        $this->badge     = $badge;
    }

    public function render()
    {
        return 'admin.components.choice';
    }
}

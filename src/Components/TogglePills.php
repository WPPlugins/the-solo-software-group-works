<?php
// src/Components/TogglePills.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * A set of on and off answers drawn as pills (COMPONENTS.md, Toggle
 * pills; MAIL.md, decisions 192 and 196): the address block's role
 * pills in navy, a capsule a pill, navy while it is on. Each is a
 * checkbox, kept out of sight inside its label, so a tap anywhere on
 * the pill turns it, a keyboard reaches it, and a page's script reads
 * it as it read the checkbox before.
 *
 * Nothing here saves. A pill's checkbox carries the data attribute
 * `inputAttr` names, so the page's script finds the set and reads
 * which are on. `even` spreads the pills over one row in equal
 * widths, for a short set that must stay on one line on a phone (the
 * days of the week); without it they wrap at their own widths.
 *
 * Usage:
 *   <x-tssg.toggle-pills :options="[1 => 'Mon', 2 => 'Tue']"
 *       :checked="[1]" input-attr="mail-hours-day"
 *       labelled-by="tssg-mail-hours-days" :even="true" />
 */
class TogglePills extends Component
{
    /** @var array<int|string, string> value => the word on the pill */
    public array $options;

    /** @var list<string> the values that are on, as strings */
    public array $on;

    public string  $inputAttr;
    public ?string $labelledBy;
    public bool    $even;

    /**
     * @param array<int|string, string> $options
     * @param array<int|string>         $checked
     */
    public function __construct(
        array   $options,
        array   $checked    = [],
        string  $inputAttr  = 'toggle-pill',
        ?string $labelledBy = null,
        bool    $even       = false
    ) {
        $this->options    = $options;
        $this->on         = array_map('strval', array_values($checked));
        $this->inputAttr  = $inputAttr;
        $this->labelledBy = $labelledBy;
        $this->even       = $even;
    }

    /** Whether the pill for $value is on. */
    public function isOn(int|string $value): bool
    {
        return in_array((string) $value, $this->on, true);
    }

    public function render()
    {
        return 'admin.components.toggle-pills';
    }
}

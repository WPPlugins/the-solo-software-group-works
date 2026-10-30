<?php
// src/Components/CharCounter.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Character counter for textareas.
 *
 * Displays current character count with visual warnings
 * when approaching or exceeding limits. Wired by
 * char-counter.js which updates on every keystroke.
 *
 * Usage:
 *   <x-tssg.char-counter
 *       target="body_text"
 *       :current="$charCount"
 *       :warn="160"
 *       :max="1600"
 *   />
 *
 * The warn threshold shows a yellow indicator.
 * The max threshold shows a red indicator.
 * Neither actually prevents typing -- just visual cues.
 */
class CharCounter extends Component
{
    public string $target;
    public int    $current;
    public int    $warn;
    public int    $max;

    public function __construct(
        string $target,
        int    $current = 0,
        int    $warn    = 160,
        int    $max     = 1600
    ) {
        $this->target  = $target;
        $this->current = $current;
        $this->warn    = $warn;
        $this->max     = $max;
    }

    /**
     * CSS class based on current count.
     */
    public function statusClass(): string
    {
        if ($this->current >= $this->max) {
            return 'is-over';
        }
        if ($this->current >= $this->warn) {
            return 'is-warn';
        }
        return '';
    }

    public function render(): string
    {
        return 'admin.components.char-counter';
    }
}

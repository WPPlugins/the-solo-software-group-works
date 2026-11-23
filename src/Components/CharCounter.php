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
 *
 * The default is the SMS shape: the limit shown is one segment
 * (warn) and the count of segments follows past it. With segments
 * off the limit shown is max and nothing is appended, for a field
 * with one hard limit, such as a 255-character memo. selector binds
 * the counter to any element, for a field that is not a model field;
 * near, with quiet, keeps the counter out of sight until the text is
 * that long (char-counter.js adds is-near).
 */
class CharCounter extends Component
{
    public string  $target;
    public int     $current;
    public int     $warn;
    public int     $max;
    public bool    $segments;
    public ?string $selector;
    public ?int    $near;
    public bool    $quiet;

    public function __construct(
        string  $target   = '',
        int     $current  = 0,
        int     $warn     = 160,
        int     $max      = 1600,
        bool    $segments = true,
        ?string $selector = null,
        ?int    $near     = null,
        bool    $quiet    = false
    ) {
        $this->target   = $target;
        $this->current  = $current;
        $this->warn     = $warn;
        $this->max      = $max;
        $this->segments = $segments;
        $this->selector = $selector;
        $this->near     = $near;
        $this->quiet    = $quiet;
    }

    /** The limit the counter shows: one segment, or the hard limit. */
    public function limit(): int
    {
        return $this->segments ? $this->warn : $this->max;
    }

    /**
     * CSS class based on current count.
     */
    public function statusClass(): string
    {
        $classes = [];

        if ($this->current >= $this->max) {
            $classes[] = 'is-over';
        } elseif ($this->current >= $this->warn) {
            $classes[] = 'is-warn';
        }
        if ($this->quiet) {
            $classes[] = 'is-quiet';
        }
        if ($this->current >= ($this->near ?? $this->warn)) {
            $classes[] = 'is-near';
        }

        return implode(' ', $classes);
    }

    public function render(): string
    {
        return 'admin.components.char-counter';
    }
}

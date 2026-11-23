<?php
// src/Components/StatStrip.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Stat strip.
 *
 * Compact horizontal row of small stat cards above
 * a list page table. Each card has a label, a value,
 * an optional sub-label, and an optional click-through
 * link.
 *
 * Used by the testimonial list (avg rating, total
 * approved, pending count, last received) and will
 * be reused by the survey list (response rate,
 * avg score, completed count).
 *
 * Stats array shape, each entry:
 *   [
 *     'label'    => 'Average Rating',  required
 *     'value'    => '4.6 / 5',         required
 *     'sub'      => '128 testimonials',optional
 *     'tone'     => 'gold',            optional: gold|teal|red|grey (default grey)
 *     'href'     => '?page=...',       optional, makes the card a link
 *     'icon'     => 'dashicons-star-filled', optional dashicon class
 *   ]
 *
 * Usage:
 *   <x-tssg.stat-strip :stats="$stats" />
 */
class StatStrip extends Component
{
    public array $stats;

    public function __construct(array $stats = [])
    {
        $this->stats = $this->normalize($stats);
    }

    /**
     * Whether anything is renderable.
     */
    public function hasStats(): bool
    {
        return !empty($this->stats);
    }

    /**
     * Normalize each stat to a known shape with safe
     * defaults so the blade has no conditionals beyond
     * "is this field set".
     */
    private function normalize(array $stats): array
    {
        $allowedTones = ['gold', 'teal', 'red', 'grey'];

        $out = [];
        foreach ($stats as $stat) {
            if (!is_array($stat)) {
                continue;
            }

            $label = trim((string) ($stat['label'] ?? ''));
            $value = $stat['value'] ?? '';

            if ($label === '') {
                continue;
            }

            $tone = (string) ($stat['tone'] ?? 'grey');
            if (!in_array($tone, $allowedTones, true)) {
                $tone = 'grey';
            }

            $out[] = [
                'label' => $label,
                'value' => (string) $value,
                'sub'   => isset($stat['sub']) ? (string) $stat['sub'] : '',
                'tone'  => $tone,
                'href'  => isset($stat['href']) ? (string) $stat['href'] : '',
                'icon'  => isset($stat['icon']) ? (string) $stat['icon'] : '',
            ];
        }

        return $out;
    }

    public function render(): string
    {
        return 'admin.components.stat-strip';
    }
}

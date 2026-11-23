<?php
// src/Components/ItemSuggestionsPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Service\ItemSuggestions;

/**
 * Suggested from your invoices, above the Items rows of the Library
 * (CRM_V2.md, section 12): the titles the business types most often
 * with no item named for them, each a tap from becoming one. Drawn
 * by partials.item-suggestions, it stands down when nothing waits
 * and once a Works Admin has hidden it.
 *
 * The first rows show and the rest wait behind Show more, so on a
 * phone the panel never pushes the list it sits above off the
 * screen. A Works Admin also gets Hide suggestions.
 */
class ItemSuggestionsPanel extends Component
{
    /** How many rows show before Show more. */
    private const SHOWN = 5;

    /** @var list<array{title: string, line: string, waits: bool}> */
    public array $rows = [];
    public int $waiting = 0;
    public bool $canHide;

    public function __construct()
    {
        $this->canHide = Access::can(Access::CAP_ADMIN);

        if (ItemSuggestions::hidden()) {
            return;
        }

        foreach (ItemSuggestions::top() as $at => $suggestion) {
            $this->rows[] = [
                'title' => $suggestion['title'],
                'line'  => self::line($suggestion['count'], $suggestion['rate']),
                'waits' => $at >= self::SHOWN,
            ];
        }

        $this->waiting = max(0, count($this->rows) - self::SHOWN);
    }

    /** "Typed 212 times, usually 45.00": the count and the rate, nothing else. */
    private static function line(int $count, ?string $rate): string
    {
        $line = 'Typed ' . number_format($count) . ' times';

        return $rate === null ? $line : $line . ', usually ' . number_format((float) $rate, 2);
    }

    public function render(): string
    {
        return 'admin.components.item-suggestions-panel';
    }
}

<?php
// src/Components/MonthEndPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Ledger\MonthEnd\Checklist;
use TSSG\Works\Af\Ledger\MonthEnd\MonthEnd;
use TSSG\Works\Bootstrap\Access;

/**
 * The Books dashboard's Month end panel (modules/month-end.md 4,
 * NAVIGATION.md 8): from the 1st of a month, the month just ended
 * with only the checklist's open items, each a link to the page that
 * settles it, and the way to the full list on the Periods tab, where
 * a Works Admin locks the month. With nothing open it says so and who
 * locks it. It goes quiet once the month is locked: the panel draws
 * nothing then, before the books' first month has ended, and below
 * the features tier, where the Accounting page does not open. The
 * Taxes due panel's mould, on the same shelf.
 */
class MonthEndPanel extends Component
{
    public bool $canShow = false;
    public string $label = '';
    public string $summary = '';
    /** @var list<array{key: string, label: string, done: bool, count: int, detail: string, url: string}> */
    public array $items = [];
    public string $whoLocks = '';
    public string $footLabel = 'Open the checklist';
    public string $checklistUrl;

    public function __construct()
    {
        $this->checklistUrl = admin_url('admin.php?page=tssg-accounting&tab=periods#tssg-ledger-month-end');

        if (!Access::can(Access::CAP_FEATURES) || !Access::hasApp('af')) {
            return;
        }

        $month = MonthEnd::justEnded();
        if (!$month instanceof MonthEnd || $month->locked) {
            return;
        }

        $this->canShow = true;
        $this->label   = $month->label;
        $this->items   = Checklist::open($month);

        $open          = count($this->items);
        $this->summary = match ($open) {
            0       => 'Everything for ' . $month->label . ' is done.',
            1       => 'One item is still open before ' . $month->label . ' is locked.',
            default => $open . ' items are still open before ' . $month->label . ' is locked.',
        };

        if (!Access::can(Access::CAP_ADMIN)) {
            $this->whoLocks = 'A Works Admin locks ' . $month->label . ' on Accounting, Periods.';
        } elseif ($open === 0) {
            $this->footLabel = 'Lock ' . $month->label;
        }
    }

    public function render(): string
    {
        return 'admin.components.month-end-panel';
    }
}

<?php
// src/Reports/SalesByItemReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Reports\ReportRequest;

/**
 * Sales by Item (modules/reports.md 5 and 10): income by the Library
 * item each line was picked from. A line that names no item counts
 * under the item whose name its title equals, trimmed and compared
 * without case, so the years before the catalog existed read by item
 * with no invoice changed and nothing posted again; what matches no
 * item reads Typed lines. Renaming an item drops the match for lines
 * typed under its old name, and the notes say the match is by name.
 *
 * Discounts and returns are income's contra accounts and name no
 * item, so they are one row of their own, and on a cash basis so are
 * the deposits and credits not yet applied. With them the report
 * totals the profit and loss's Net Sales for the window. Neither row
 * takes a share: an item's share is of what the items sold, and a
 * note says so.
 */
final class SalesByItemReport extends BreakdownReport
{
    private const TYPED     = 'typed';
    private const CONTRA    = 'contra';
    private const UNAPPLIED = 'unapplied';

    private const LABELS = [
        self::TYPED     => 'Typed lines',
        self::CONTRA    => 'Discounts and returns',
        self::UNAPPLIED => self::UNAPPLIED_LABEL,
    ];

    /** @var ?array<int, true> the contra accounts among the income accounts */
    private ?array $contras = null;

    /** Whether any line was counted under an item by its title. */
    private bool $matchedByName = false;

    public static function key(): string
    {
        return 'af_sales_by_item';
    }

    public static function title(): string
    {
        return 'Sales by Item';
    }

    public static function icon(): string
    {
        return 'report-tag';
    }

    public static function description(): string
    {
        return 'What sold over a period, by the items in the Library.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    protected static function nameLabel(): string
    {
        return 'Item';
    }

    protected static function amountLabel(): string
    {
        return 'Sales';
    }

    protected static function types(): array
    {
        return [Account::TYPE_INCOME];
    }

    protected static function creditSide(): bool
    {
        return true;
    }

    protected function figures(Sums $sums, string $from, string $to, ReportRequest $request): array
    {
        $byName = ReportNames::itemsByName();

        return self::fold(
            $sums->movement($from, $to, ['item', 'title', 'month'], ['types' => self::types()]),
            function (array $row) use ($byName): int|string {
                if ((int) $row['item'] > 0) {
                    return (int) $row['item'];
                }
                if ((int) $row['account_id'] === Sums::UNAPPLIED) {
                    return self::UNAPPLIED;
                }
                if ($this->isContra((int) $row['account_id'])) {
                    return self::CONTRA;
                }
                if (isset($byName[(string) $row['title']])) {
                    $this->matchedByName = true;

                    return $byName[(string) $row['title']];
                }

                return self::TYPED;
            }
        );
    }

    protected function names(array $keys): array
    {
        return ReportNames::items(array_values(array_filter($keys, 'is_int'))) + self::LABELS;
    }

    protected function rowUrl(int|string $key, ReportRequest $request): string
    {
        return is_int($key) && $key > 0 ? GoController::recordUrl('item', $key) : '';
    }

    /** Discounts and returns, and what a cash view holds unapplied, are set against the items' sales and are no share of them. */
    protected function takesShare(int|string $key): bool
    {
        return $key !== self::CONTRA && $key !== self::UNAPPLIED;
    }

    protected function notes(ReportRequest $request, array $keys): array
    {
        $notes = [];
        $apart = array_values(array_intersect([self::CONTRA, self::UNAPPLIED], $keys));
        if ($apart !== []) {
            $names   = array_map(static fn(string $key): string => self::LABELS[$key], $apart);
            $notes[] = (count($names) > 1 ? $names[0] . ', and ' . $names[1] . ',' : $names[0])
                . ' take no share: the shares are of the other rows together, so they add up to 100%.';
        }
        if ($this->matchedByName) {
            $notes[] = 'A line with no item counts under the item whose name its title equals. Renaming an item ends that match for lines typed under the old name.';
        }
        if (in_array(self::TYPED, $keys, true)) {
            $notes[] = 'Typed lines are lines no item was picked for and whose title is no item\'s name.';
        }

        return $notes;
    }

    private function isContra(int $accountId): bool
    {
        if ($this->contras === null) {
            $this->contras = [];
            foreach ($this->accountsOf(self::types()) as $row) {
                if ($row['account']->isContra()) {
                    $this->contras[(int) $row['account']->id] = true;
                }
            }
        }

        return isset($this->contras[$accountId]);
    }
}

<?php
// src/Data/ChartPresets/GeneralSmallBusiness.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data\ChartPresets;

defined('ABSPATH') || exit;

/**
 * The chart for a business that does not file Schedule C (LEDGER.md
 * 2.2): the same accounts with no tax line, and Cost of Sales as a
 * parent for the two cost accounts. Non-US businesses start here.
 */
final class GeneralSmallBusiness
{
    public static function systemTaxLines(): array
    {
        return [];
    }

    /**
     * @return list<array{name: string, type: string, subtype: string, tax_line: ?string, parent: ?string}>
     */
    public static function accounts(): array
    {
        $accounts = [
            ['name' => 'Cost of Sales', 'type' => 'cost_of_sales', 'subtype' => 'cost_of_sales', 'tax_line' => null, 'parent' => null],
        ];

        foreach (ScheduleC::accounts() as $account) {
            $account['tax_line'] = null;
            if ($account['type'] === 'cost_of_sales') {
                $account['parent'] = 'Cost of Sales';
            }
            $accounts[] = $account;
        }

        return $accounts;
    }
}

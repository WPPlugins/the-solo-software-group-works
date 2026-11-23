<?php
// src/Data/ChartPresets/ScheduleC.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data\ChartPresets;

defined('ABSPATH') || exit;

/**
 * The chart for a US sole proprietor (LEDGER.md 2.1): every income and
 * expense account carries the Form 1040 Schedule C line it reports to,
 * so the Schedule C report is a view over tax_line. Balance sheet
 * accounts carry none, and sales tax is a liability, never income.
 * PHP data in the StockPromoCodes manner: a class, because every
 * PascalCase file under src/ declares one for resolve-gate.
 */
final class ScheduleC
{
    /** The Schedule C line of each system account that reports there. */
    public static function systemTaxLines(): array
    {
        return [
            'sales'       => '1',
            'late_fees'   => '1',
            'discounts'   => '2',
            'returns'     => '2',
            'stripe_fees' => '10',
        ];
    }

    /**
     * The named accounts beside the system ones. Entry shape: name,
     * type, subtype, tax_line (null for none), parent (a name earlier
     * in the list, null for a top-level account).
     *
     * @return list<array{name: string, type: string, subtype: string, tax_line: ?string, parent: ?string}>
     */
    public static function accounts(): array
    {
        return [
            ['name' => 'Other Income',                  'type' => 'income',        'subtype' => 'other_income',  'tax_line' => '6',   'parent' => null],
            ['name' => 'Cost of Materials',             'type' => 'cost_of_sales', 'subtype' => 'cost_of_sales', 'tax_line' => '4',   'parent' => null],
            ['name' => 'Subcontractors',                'type' => 'cost_of_sales', 'subtype' => 'cost_of_sales', 'tax_line' => '11',  'parent' => null],
            ['name' => 'Advertising',                   'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '8',   'parent' => null],
            ['name' => 'Vehicle Expenses',              'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '9',   'parent' => null],
            ['name' => 'Insurance',                     'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '15',  'parent' => null],
            ['name' => 'Interest',                      'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '16b', 'parent' => null],
            ['name' => 'Legal and Professional',        'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '17',  'parent' => null],
            ['name' => 'Office Expense',                'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '18',  'parent' => null],
            ['name' => 'Equipment Rental',              'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '20a', 'parent' => null],
            ['name' => 'Rent',                          'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '20b', 'parent' => null],
            ['name' => 'Repairs and Maintenance',       'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '21',  'parent' => null],
            ['name' => 'Supplies',                      'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '22',  'parent' => null],
            ['name' => 'Taxes and Licenses',            'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '23',  'parent' => null],
            ['name' => 'Travel',                        'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '24a', 'parent' => null],
            ['name' => 'Meals',                         'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '24b', 'parent' => null],
            ['name' => 'Utilities, Phone and Internet', 'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '25',  'parent' => null],
            ['name' => 'Wages',                         'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '26',  'parent' => null],
            ['name' => 'Software and Subscriptions',    'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '27a', 'parent' => null],
            ['name' => 'Bank Charges',                  'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '27a', 'parent' => null],
            ['name' => 'Dues and Education',            'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '27a', 'parent' => null],
            ['name' => 'Home Office',                   'type' => 'expense',       'subtype' => 'expense',       'tax_line' => '30',  'parent' => null],
        ];
    }
}

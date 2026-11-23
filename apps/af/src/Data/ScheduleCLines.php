<?php
// src/Data/ScheduleCLines.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

/**
 * The lines of Form 1040 Schedule C an account's tax_line names, in
 * the form's order with the form's words (modules/taxes.md 5), PHP
 * data read in place: what the Year-end tab labels its figures with.
 * adds says how a line's figure moves net profit: the two income
 * lines add to it, and returns, cost of goods sold and every expense
 * line come off it. A tax_line the list does not hold is shown under
 * its own code after the form's lines.
 */
final class ScheduleCLines
{
    /**
     * @return array<string, array{label: string, adds: bool}> line => its words on the form
     */
    public static function all(): array
    {
        return [
            '1'   => ['label' => 'Gross receipts or sales',                   'adds' => true],
            '2'   => ['label' => 'Returns and allowances',                    'adds' => false],
            '4'   => ['label' => 'Cost of goods sold',                        'adds' => false],
            '6'   => ['label' => 'Other income',                              'adds' => true],
            '8'   => ['label' => 'Advertising',                               'adds' => false],
            '9'   => ['label' => 'Car and truck expenses',                    'adds' => false],
            '10'  => ['label' => 'Commissions and fees',                      'adds' => false],
            '11'  => ['label' => 'Contract labor',                            'adds' => false],
            '12'  => ['label' => 'Depletion',                                 'adds' => false],
            '13'  => ['label' => 'Depreciation and section 179 expense',      'adds' => false],
            '14'  => ['label' => 'Employee benefit programs',                 'adds' => false],
            '15'  => ['label' => 'Insurance (other than health)',             'adds' => false],
            '16a' => ['label' => 'Interest: mortgage',                        'adds' => false],
            '16b' => ['label' => 'Interest: other',                           'adds' => false],
            '17'  => ['label' => 'Legal and professional services',           'adds' => false],
            '18'  => ['label' => 'Office expense',                            'adds' => false],
            '19'  => ['label' => 'Pension and profit-sharing plans',          'adds' => false],
            '20a' => ['label' => 'Rent or lease: vehicles, machinery, equipment', 'adds' => false],
            '20b' => ['label' => 'Rent or lease: other business property',    'adds' => false],
            '21'  => ['label' => 'Repairs and maintenance',                   'adds' => false],
            '22'  => ['label' => 'Supplies',                                  'adds' => false],
            '23'  => ['label' => 'Taxes and licenses',                        'adds' => false],
            '24a' => ['label' => 'Travel',                                    'adds' => false],
            '24b' => ['label' => 'Deductible meals',                          'adds' => false],
            '25'  => ['label' => 'Utilities',                                 'adds' => false],
            '26'  => ['label' => 'Wages',                                     'adds' => false],
            '27a' => ['label' => 'Other expenses',                            'adds' => false],
            '30'  => ['label' => 'Expenses for business use of your home',    'adds' => false],
        ];
    }

    public static function labelFor(string $line): string
    {
        return self::all()[$line]['label'] ?? 'Line ' . $line;
    }

    /** True for a line whose figure adds to net profit; an unknown line is read as an expense. */
    public static function adds(string $line): bool
    {
        return self::all()[$line]['adds'] ?? false;
    }
}

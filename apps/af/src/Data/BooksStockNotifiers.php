<?php
// src/Data/BooksStockNotifiers.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

/**
 * Books' stock notifiers (modules/expenses.md 8, modules/taxes.md 8), in the shape core's
 * StockMessages keeps its own and the CRM's CrmStockNotifiers hands
 * over: the metadata of each notice Books' records give rise to, with
 * its bodies beside this class in StockNotifiers/, {slug}-{type}.php.
 * Every entry is internal, to staff: nothing from a Books table reaches
 * a client, and review-gate rule 12 fails a build on an entry that
 * says otherwise. AfApp::stockNotifiers() hands all() to core, which
 * seeds them, resets to them and falls back to them.
 */
final class BooksStockNotifiers
{
    private const REGISTRY = [
        // -- Bills -------------------------

        'af-bill-due' => [
            'title'          => 'Bill Due Soon',
            'category'       => 'bill',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'bill_number', 'bill_vendor', 'bill_balance',
                'bill_due_date', 'bill_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => false,
            ],
            'description'    =>
                'Bill due in a few days',
        ],

        // -- Taxes -------------------------

        'af-tax-due' => [
            'title'          => 'Sales Tax Due Soon',
            'category'       => 'tax_period',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'tax_agency', 'tax_period', 'tax_net_due',
                'tax_due_date', 'tax_admin_link',
            ],
            'defaults' => [
                'email' => true,
                'mms'   => false,
            ],
            'description'    =>
                'Sales tax return due in a few days',
        ],
    ];

    /**
     * Every entry with its audience and content file named, so core
     * loads the bodies from this directory.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $all = [];

        foreach (self::REGISTRY as $slug => $entry) {
            $entry['audience'] = 'internal';
            $entry['file']     = __DIR__ . '/StockNotifiers/' . $slug;

            $all[$slug] = $entry;
        }

        return $all;
    }
}

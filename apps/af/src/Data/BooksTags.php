<?php
// src/Data/BooksTags.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Utils\FormatUtils;

/**
 * Books' merge tags (modules/expenses.md 8, modules/taxes.md 8): the
 * Bill and Tax period groups the picker offers, the two categories
 * its notifiers belong to and the groups each may use, the values a
 * notice about a bill or a filing period renders with, and the sample
 * values a test send uses. Core's MergeTags keeps the engine and the
 * sender and branding tags; AfApp hands these to it through the
 * messaging seams, as the CRM's CrmMergeTags does. Every tag is
 * internal: a Books notice reaches staff alone, so no tag here
 * carries a public link, and the Tax period group, which names an
 * agency, is offered to its own category and no other, so no client
 * message can carry it.
 */
final class BooksTags
{
    /** The notifier categories Books' notices belong to. */
    public const CATEGORY_BILL       = 'bill';
    public const CATEGORY_TAX_PERIOD = 'tax_period';

    /**
     * The tag groups for Books records.
     *
     * @return array<string, array<array>>
     */
    public static function groups(): array
    {
        return [
            'Bill' => [
                ['tag' => 'bill_number',     'label' => 'Bill reference (BILL-000012)'],
                ['tag' => 'bill_vendor',     'label' => 'Vendor name'],
                ['tag' => 'bill_total',      'label' => 'Bill total'],
                ['tag' => 'bill_balance',    'label' => 'Balance owed'],
                ['tag' => 'bill_due_date',   'label' => 'Due date'],
                ['tag' => 'bill_admin_link', 'label' => 'Open bill in Books link (staff)'],
            ],
            'Tax period' => [
                ['tag' => 'tax_agency',     'label' => 'Tax agency name'],
                ['tag' => 'tax_period',     'label' => 'Filing period (October 2026)'],
                ['tag' => 'tax_net_due',    'label' => 'Net due'],
                ['tag' => 'tax_due_date',   'label' => 'Due date'],
                ['tag' => 'tax_admin_link', 'label' => 'Open period in Books link (staff)'],
            ],
        ];
    }

    /**
     * The groups a Books notifier may use: the sender and branding
     * groups every notice carries, and the group of its own record.
     * No Client group, since neither a bill nor a filing period
     * concerns a client.
     *
     * @return array<string, list<string>>
     */
    public static function contexts(): array
    {
        return [
            self::CATEGORY_BILL       => ['Sender', 'Branding', 'Bill'],
            self::CATEGORY_TAX_PERIOD => ['Sender', 'Branding', 'Tax period'],
        ];
    }

    /**
     * The tags for a notice's records, each defaulting to '' so a tag
     * never renders as a literal: the Bill tags for a bill, the Tax
     * period tags for a filing period, which core hands over under
     * the snake-cased name of its class.
     *
     * @return array<string, mixed> tag => value
     */
    public static function context(array $objects, string $channel): array
    {
        $tags = [];

        $bill = $objects['bill'] ?? null;
        if ($bill instanceof Bill) {
            $tags += [
                'bill_number'     => $bill->displayTitle(),
                'bill_vendor'     => $bill->vendorName(),
                'bill_total'      => FormatUtils::currency($bill->total()->toDecimal(), $bill->currency()),
                'bill_balance'    => FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency()),
                'bill_due_date'   => $bill->due_date ? FormatUtils::date((string) $bill->due_date) : '',
                'bill_admin_link' => GoController::urlFor($bill),
            ];
        }

        $period = $objects['tax_period'] ?? null;
        if ($period instanceof TaxPeriod) {
            // The net due as the screens read it: the journal's for an
            // open period, the filing's once it is filed.
            $tags += [
                'tax_agency'     => $period->agencyName(),
                'tax_period'     => $period->label(),
                'tax_net_due'    => FormatUtils::currency((new PeriodFigures())->for($period)->due()->toDecimal(), $period->currency()),
                'tax_due_date'   => $period->due_on ? FormatUtils::date((string) $period->due_on) : '',
                'tax_admin_link' => GoController::urlFor($period),
            ];
        }

        return $tags;
    }

    /** @return array<string, mixed> tag => a sample value */
    public static function sample(string $channel): array
    {
        return [
            'bill_number'     => 'BILL-000012',
            'bill_vendor'     => 'Acme Supplies',
            'bill_total'      => '$240.00',
            'bill_balance'    => '$240.00',
            'bill_due_date'   => FormatUtils::date(gmdate('Y-m-d', strtotime('+3 days'))),
            'bill_admin_link' => '#bill-admin-test',
            'tax_agency'      => 'State Department of Revenue',
            'tax_period'      => gmdate('F Y', strtotime('first day of last month')),
            'tax_net_due'     => '$184.50',
            'tax_due_date'    => FormatUtils::date(gmdate('Y-m-d', strtotime('+7 days'))),
            'tax_admin_link'  => '#tax-period-admin-test',
        ];
    }
}

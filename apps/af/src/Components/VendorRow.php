<?php
// src/Components/VendorRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * One row of the Vendors list (modules/vendors.md 4): the name with
 * its Staff, 1099 and Archived badges, the balance as the vendor page
 * reads it (what is owed, or the unapplied surplus, or nothing), the
 * last bill's date and the terms. The columns come from the table's
 * config as keys, so the row and the head agree; the figures come
 * from the seeds VendorListController wrote for the page, so a row
 * costs no query of its own.
 */
class VendorRow extends Component
{
    public Vendor $vendor;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public string $url;
    public string $balance;
    public string $balanceTone;
    public string $balanceTitle;
    public string $lastBill;
    public string $terms;
    public bool $canDelete;

    /**
     * @param list<array<string, mixed>|string> $columns the table's column configs, or their keys
     */
    public function __construct(Vendor $vendor, array $columns = [])
    {
        $balance  = $vendor->balance();
        $currency = $balance->owed->currency();
        $lastBill = $vendor->lastBillDate();

        $this->vendor    = $vendor;
        $this->keys      = self::keysOf($columns);
        $this->url       = admin_url('admin.php?page=tssg-vendor-edit&id=' . (int) $vendor->id);
        $this->lastBill  = $lastBill === null ? '' : FormatUtils::date($lastBill);
        $this->terms     = $vendor->termsLabel();
        $this->canDelete = Access::can(Access::deleteCapabilityForModel(Vendor::class));

        if (!$balance->owed->isZero()) {
            $this->balance      = FormatUtils::currency($balance->owed->toDecimal(), $currency);
            $this->balanceTone  = 'owed';
            $this->balanceTitle = 'Open bills less unapplied payments and credits';
        } elseif (!$balance->surplus->isZero()) {
            $this->balance      = 'Unapplied ' . FormatUtils::currency($balance->surplus->toDecimal(), $currency);
            $this->balanceTone  = 'unapplied';
            $this->balanceTitle = 'Payments and credits no bill has taken';
        } else {
            $this->balance      = FormatUtils::currency('0', $currency);
            $this->balanceTone  = 'settled';
            $this->balanceTitle = 'Nothing owed';
        }
    }

    /** @return list<string> */
    private static function keysOf(array $columns): array
    {
        $keys = [];
        foreach ($columns as $column) {
            $key = is_array($column) ? (string) ($column['key'] ?? '') : (string) $column;
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys === [] ? ['name', 'balance', 'last_bill', 'terms_days'] : $keys;
    }

    public function render(): string
    {
        return 'admin.components.vendor-row';
    }
}

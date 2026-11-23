<?php
// src/Components/BillRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * One row of the Bills tab (modules/expenses.md 4): the vendor, the
 * reference, the bill date, the due date in the overdue tone once it
 * has passed on an open bill, the status, the total and the balance.
 * A bill dated before the Books start date carries the badge From
 * before Books started (modules/setup.md 4).
 * The row carries its vendor, status and balance as data attributes
 * for the bulk bar's Pay, which pays the selected bills of one vendor.
 */
class BillRow extends Component
{
    public Bill $bill;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public string $url;
    public string $vendor;
    public string $reference;
    public string $billDate;
    public string $dueDate;
    public bool $overdue;
    public string $status;
    public string $statusLabel;
    public string $total;
    public string $balance;
    public string $balanceRaw;
    public bool $canDelete;
    public bool $fromBefore;

    /**
     * @param list<array<string, mixed>|string> $columns the tab's column configs, or their keys
     */
    public function __construct(Bill $bill, array $columns = [])
    {
        $due   = (string) ($bill->due_date ?? '');
        $today = current_time('Y-m-d');

        $this->bill        = $bill;
        $this->keys        = self::keysOf($columns);
        $this->url         = admin_url('admin.php?page=tssg-bill-edit&id=' . (int) $bill->id);
        $this->vendor      = RowData::vendorName((int) ($bill->vendor_id ?? 0));
        $this->reference   = $bill->referenceLabel();
        $this->billDate    = FormatUtils::date((string) $bill->bill_date);
        $this->dueDate     = $due === '' ? '' : FormatUtils::date($due);
        $this->overdue     = $due !== '' && $due < $today && $bill->isOutstanding();
        $this->status      = (string) ($bill->status ?? '');
        $this->statusLabel = Bill::STATUS_LABELS[$this->status] ?? '';
        $this->total       = FormatUtils::currency($bill->total()->toDecimal(), $bill->currency());
        $this->balance     = FormatUtils::currency($bill->balanceDue()->toDecimal(), $bill->currency());
        $this->balanceRaw  = $bill->balanceDue()->toDecimal();
        $this->canDelete   = Access::can(Access::deleteCapabilityForModel(Bill::class));
        $this->fromBefore  = RowData::fromBeforeStart($bill);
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

        return $keys === [] ? ['vendor', 'reference', 'bill_date', 'due_date', 'status', 'total', 'balance_due'] : $keys;
    }

    public function render(): string
    {
        return 'admin.components.bill-row';
    }
}

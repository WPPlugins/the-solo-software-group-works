<?php
// src/Components/ExpenseRow.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;

/**
 * One row of the Expenses tab (modules/expenses.md 4): the date, Paid
 * to (the vendor, else the payee as typed), the Category (the one
 * line's account, or Split with the count), the job through the Party
 * contract, Paid from (the account, or whose money it was), the
 * amount and a dot for a receipt on file. The columns come from the
 * tab's config as keys, so the row and the head agree; the reads
 * beyond the row's own columns come through RowData, primed for the
 * page.
 */
class ExpenseRow extends Component
{
    public Expense $expense;

    /** @var list<string> the column keys, in the table's order */
    public array $keys;

    public string $url;
    public string $date;
    public string $paidTo;
    public string $category;
    public string $job;
    public string $paidFrom;
    public string $total;
    public int $receipts;
    public bool $canDelete;

    /**
     * @param list<array<string, mixed>|string> $columns the tab's column configs, or their keys
     */
    public function __construct(Expense $expense, array $columns = [])
    {
        $id    = (int) $expense->id;
        $lines = RowData::expenseLines($id);

        $this->expense   = $expense;
        $this->keys      = self::keysOf($columns);
        $this->url       = admin_url('admin.php?page=tssg-expense-edit&id=' . $id);
        $this->date      = FormatUtils::date((string) $expense->expense_date);
        $this->paidTo    = $expense->vendor_id ? RowData::vendorName((int) $expense->vendor_id) : trim((string) ($expense->payee ?? ''));
        $this->category  = self::categoryOf($lines);
        $this->job       = RowData::jobLabel((int) ($expense->client_ref ?? 0), (int) ($expense->job_ref ?? 0));
        $this->paidFrom  = self::paidFromOf($expense);
        $this->total     = FormatUtils::currency($expense->total()->toDecimal(), $expense->currency());
        $this->receipts  = RowData::fileCount(Expense::class, $id);
        $this->canDelete = Access::can(Access::deleteCapabilityForModel(Expense::class));
    }

    /** The one line's account, "Split (3)" for more, '' for none yet. */
    private static function categoryOf(array $lines): string
    {
        $count = count($lines);
        if ($count === 0) {
            return '';
        }
        if ($count > 1) {
            return 'Split (' . $count . ')';
        }

        return RowData::accountName((int) ($lines[0]->account_id ?? 0));
    }

    /** The paying account, or whose money it was (modules/expenses.md 4, Paid by). */
    private static function paidFromOf(Expense $expense): string
    {
        return match ((string) ($expense->paid_by ?? '')) {
            Expense::PAID_BY_OWNER => Expense::PAID_BY_LABELS[Expense::PAID_BY_OWNER],
            Expense::PAID_BY_STAFF => RowData::userName((int) ($expense->paid_by_user_id ?? 0)) ?: Expense::PAID_BY_LABELS[Expense::PAID_BY_STAFF],
            default                => RowData::accountName((int) ($expense->paid_from_account_id ?? 0)),
        };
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

        return $keys === [] ? ['expense_date', 'paid_to', 'category', 'job', 'paid_from', 'total'] : $keys;
    }

    public function render(): string
    {
        return 'admin.components.expense-row';
    }
}

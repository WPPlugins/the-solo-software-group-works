<?php
// src/Controllers/Admin/Expenses/ExpensesController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Controllers\Admin\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\RowData;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Reports\MileageLogReport;
use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Reports\ReportLinks;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * The Expenses page (modules/expenses.md 4): three tabs on one list
 * controller, the Campaigns mould, switching by reload with ?tab=.
 * Expenses, paid at the time, and Bills, owed and paid later, have
 * the All, Drafts and Trash views; Mileage has All and Trash, since a
 * trip without miles is hidden rather than listed. Each tab's rows
 * are the module's own template, drawn by its row component over the
 * reads RowData primes for the page. The same three Add New options
 * stand on every tab; the Activity pill opens the Expenses log and the
 * Receipts pill, drawn only while the build carries the worklist and
 * the license covers it, opens the Receipts worklist with the count
 * waiting (round C). The Bills tab's bulk bar gains Pay, which opens
 * the payment modal for the selected bills of one vendor (expenses.js).
 */
class ExpensesController extends AbstractListController
{
    /** The row templates ListHandler renders for paging and search (AfApp::rowTemplates()). */
    public const EXPENSE_ROWS = 'admin.modules.expenses.expense-rows';
    public const BILL_ROWS    = 'admin.modules.expenses.bill-rows';
    public const TRIP_ROWS    = 'admin.modules.expenses.trip-rows';

    protected function viewPath(): string
    {
        return 'admin.modules.expenses.expenses-page';
    }

    protected function pageTitle(): string
    {
        return 'Expenses';
    }

    protected function menuTitle(): string
    {
        return 'Expenses';
    }

    protected function menuSlug(): string
    {
        return 'tssg-expenses-list';
    }

    /**
     * The page is a Works User's on every tab, pinned as the
     * Accounting, Taxes and Banking pages pin theirs. Without it a
     * tabbed list takes the tier of the active tab's model, and a
     * trip's is the field tier (a Servicer logs their own from the
     * trip editor), so ?tab=mileage opened to a Servicer the page
     * its other tabs refuse them.
     */
    protected function capability(): string
    {
        return Access::CAP_CORE;
    }

    // -- The tabs

    protected function tabs(): array
    {
        return [
            'expenses' => [
                'label'             => 'Expenses',
                'modelClass'        => Expense::class,
                'editSlugPrefix'    => 'tssg-expense-edit',
                'rowTemplate'       => self::EXPENSE_ROWS,
                'showDrafts'        => true,
                'showTrash'         => true,
                'emptyMessage'      => 'No expenses yet. Add one from Add New.',
                'searchPlaceholder' => 'Search by reference, payee or memo...',
                'defaultSort'       => ['field' => 'expense_date', 'dir' => 'DESC'],
                'filters' => [
                    'search'               => 'search',
                    'expense_date_range'   => 'date_range',
                    'vendor_id'            => 'vendor',
                    'category'             => 'category',
                    'job_ref'              => 'job',
                    'paid_from_account_id' => 'paid_from',
                    'paid_by'              => 'paid_by',
                    'source'               => 'source',
                    'billing'              => 'billing',
                    'is_recurring'         => 'recurring',
                ],
                'columns' => [
                    ['key' => 'expense_date', 'label' => 'Date'],
                    ['key' => 'paid_to',      'label' => 'Paid to',   'sortable' => false],
                    ['key' => 'category',     'label' => 'Category',  'sortable' => false],
                    ['key' => 'job',          'label' => 'Job',       'sortable' => false],
                    ['key' => 'paid_from',    'label' => 'Paid from', 'sortable' => false],
                    ['key' => 'total',        'label' => 'Amount',    'align' => 'right'],
                ],
            ],

            'bills' => [
                'label'             => 'Bills',
                'modelClass'        => Bill::class,
                'editSlugPrefix'    => 'tssg-bill-edit',
                'rowTemplate'       => self::BILL_ROWS,
                'showDrafts'        => true,
                'showTrash'         => true,
                'emptyMessage'      => 'No bills yet. Add one from Add New.',
                'searchPlaceholder' => "Search by reference, the vendor's invoice number or memo...",
                'defaultSort'       => ['field' => 'due_date', 'dir' => 'ASC'],
                'filters' => [
                    'search'    => 'search',
                    'status'       => 'status',
                    'vendor_id'    => 'vendor',
                    'due'          => 'due',
                    'job_ref'      => 'job',
                    'is_recurring' => 'recurring',
                ],
                'columns' => [
                    ['key' => 'vendor',      'label' => 'Vendor',    'sortable' => false],
                    ['key' => 'reference',   'label' => 'Reference'],
                    ['key' => 'bill_date',   'label' => 'Bill date'],
                    ['key' => 'due_date',    'label' => 'Due'],
                    ['key' => 'status',      'label' => 'Status'],
                    ['key' => 'total',       'label' => 'Total',     'align' => 'right'],
                    ['key' => 'balance_due', 'label' => 'Balance',   'align' => 'right'],
                ],
            ],

            'mileage' => [
                'label'             => 'Mileage',
                'modelClass'        => MileageTrip::class,
                'editSlugPrefix'    => 'tssg-trip-edit',
                'rowTemplate'       => self::TRIP_ROWS,
                'showDrafts'        => false,
                'showTrash'         => true,
                'emptyMessage'      => 'No trips yet. Log one from Add New.',
                'searchPlaceholder' => 'Search by purpose or place...',
                'defaultSort'       => ['field' => 'trip_date', 'dir' => 'DESC'],
                'filters' => [
                    'search'         => 'search',
                    'year'           => 'year',
                    'driver_user_id' => 'driver',
                    'job_ref'        => 'job',
                    'billing'        => 'billing',
                ],
                'columns' => [
                    ['key' => 'trip_date', 'label' => 'Date'],
                    ['key' => 'purpose',   'label' => 'Purpose'],
                    ['key' => 'route',     'label' => 'From and to', 'sortable' => false],
                    ['key' => 'miles',     'label' => 'Miles',       'align' => 'right'],
                    ['key' => 'amount',    'label' => 'Amount',      'align' => 'right'],
                    ['key' => 'job',       'label' => 'Job',         'sortable' => false],
                    ['key' => 'driver',    'label' => 'Driver',      'sortable' => false],
                ],
            ],
        ];
    }

    /** The same three on every tab (NAVIGATION.md 3): the hint after the comma is part of the label. */
    protected function getAddNewOptions(): array
    {
        return [
            ['label' => 'Expense, paid',   'slug' => 'tssg-expense-edit'],
            ['label' => 'Bill, pay later', 'slug' => 'tssg-bill-edit'],
            ['label' => 'Trip',            'slug' => 'tssg-trip-edit'],
        ];
    }

    protected function activityPill(): ?array
    {
        return ['label' => 'Activity', 'slug' => 'tssg-expense-activity'];
    }

    protected function activityLogClass(): ?string
    {
        return ExpenseActivityLog::class;
    }

    /** The Activity pill, then Receipts with the count waiting where the worklist is carried and covered. */
    protected function getLogPills(array $viewCounts): array
    {
        $pills = parent::getLogPills($viewCounts);

        if (class_exists(ReceiptsReviewController::class)
            && Access::allows(ReceiptsReviewController::FEATURE)
            && Access::can(Access::CAP_CORE)
        ) {
            $pills[] = [
                'label' => 'Receipts',
                'slug'  => ReceiptsReviewController::SLUG,
                'count' => (new InboxItemRepository())->countWaiting(),
            ];
        }

        return $pills;
    }

    // -- Tab data

    protected function afterDataLoaded(PaginatedResult $result, array $viewData): array
    {
        return match ($this->activeTabKey()) {
            'expenses' => $this->expensesData($result),
            'bills'    => $this->billsData($result),
            'mileage'  => $this->mileageData($result),
            default    => [],
        };
    }

    /** @return array<string, mixed> */
    private function expensesData(PaginatedResult $result): array
    {
        RowData::primeExpenses($result->items);

        return ['hasRecurring' => Access::carries('af_recurring')];
    }

    /** @return array<string, mixed> */
    private function billsData(PaginatedResult $result): array
    {
        RowData::primeBills($result->items);

        return [
            'hasRecurring' => Access::carries('af_recurring'),
            'payButtons'   => [
                [
                    'class' => 'bulk-btn-pay',
                    'icon'  => 'dashicons-money-alt',
                    'label' => 'Pay',
                    'modes' => 'default',
                ],
            ],
        ];
    }

    /**
     * The strip's figures: miles and amount this fiscal year to date
     * and this month, over every live trip (modules/expenses.md 4).
     *
     * @return array<string, mixed>
     */
    private function mileageData(PaginatedResult $result): array
    {
        RowData::primeTrips($result->items);

        $repo     = new MileageTripRepository();
        $currency = AfSettings::currency();
        $today    = current_time('Y-m-d');
        $year     = $repo->totals(gmdate('Y-01-01', strtotime($today)), $today);
        $month    = $repo->totals(gmdate('Y-m-01', strtotime($today)), $today);

        return [
            'reportLinks'  => ReportLinks::for([['Mileage Log', MileageLogReport::class, ['range' => 'this_fiscal_year']]]),
            'mileageStats' => [
                [
                    'label' => 'Miles this year',
                    'value' => self::miles($year['miles']),
                    'sub'   => FormatUtils::currency(Money::fromDecimal($year['amount'] !== '' ? $year['amount'] : '0', $currency)->toDecimal(), $currency),
                    'tone'  => 'gold',
                ],
                [
                    'label' => 'Miles this month',
                    'value' => self::miles($month['miles']),
                    'sub'   => FormatUtils::currency(Money::fromDecimal($month['amount'] !== '' ? $month['amount'] : '0', $currency)->toDecimal(), $currency),
                    'tone'  => 'teal',
                ],
            ],
        ];
    }

    /** '1234.5' reads 1,234.5 and '0.0' reads 0: the miles with a decimal only when they carry one. */
    private static function miles(string $miles): string
    {
        $miles = trim($miles) === '' ? '0' : trim($miles);
        $parts = explode('.', $miles, 2);
        $whole = number_format((float) $parts[0], 0);
        $frac  = isset($parts[1]) ? rtrim($parts[1], '0') : '';

        return $frac === '' ? $whole : $whole . '.' . $frac;
    }
}

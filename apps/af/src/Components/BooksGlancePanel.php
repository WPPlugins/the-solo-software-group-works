<?php
// src/Components/BooksGlancePanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Controllers\Admin\Banking\BankingController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ReceiptsReviewController;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Reports\ProfitAndLossReport;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportRunner;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Books dashboard's At a glance row (modules/expenses.md 10): the
 * three figures an owner looks for first, each a link to the list that
 * explains it. Owed to vendors is every open and partial bill's balance
 * with the overdue count under it; Spent this month is the expense
 * records dated this month, which the tile's words say, since a bank
 * line categorized to an expense account is counted by the ledger and
 * the This month panel of the Reports round, not here; To categorize is
 * what still waits for a person, the expenses paid from Not sure yet
 * and, where the build carries the inbox and the license covers it, the
 * receipts on the worklist, with the bank lines waiting under To review
 * named beside them where Banking is carried and covered, so the two
 * queues are not read as one. Drawn by partials.dashboard-books-glance through
 * AfApp::dashboardPanels(), next to This month in the order; it stands down
 * below the core tier, and for a person who may open the profit and
 * loss, who reads This month in its place (modules/reports.md 10,
 * question 9): it was that panel's stand-in until Reports, and a
 * Works User, who may not open the statement, keeps it.
 */
class BooksGlancePanel extends Component
{
    public bool $canShow;

    /** @var list<array{label: string, value: string, sub: string, url: string, tone: string}> */
    public array $tiles = [];

    public function __construct()
    {
        $this->canShow = Access::can(Access::CAP_CORE) && !ReportRunner::allows(ProfitAndLossReport::class);
        if (!$this->canShow) {
            return;
        }

        $currency   = AfSettings::currency();
        $today      = current_time('Y-m-d');
        $monthStart = gmdate('Y-m-01', strtotime($today));
        $bills      = new BillRepository();
        $expenses   = new ExpenseRepository();

        $owed    = Money::fromDecimal(self::decimal($bills->sumOpenBalance()), $currency);
        $overdue = $bills->countOverdue($today);
        $spent   = Money::fromDecimal(self::decimal($expenses->sumTotals($monthStart, $today)), $currency);
        $unset   = $expenses->countPaidFromUnset();
        $waiting = $this->receiptsWaiting();
        $bank    = $this->bankLinesWaiting();

        $this->tiles[] = [
            'label' => 'Owed to vendors',
            'value' => FormatUtils::currency($owed->toDecimal(), $currency),
            'sub'   => $overdue === 0 ? 'Open bills, none overdue' : ($overdue === 1 ? 'One bill overdue' : $overdue . ' bills overdue'),
            'url'   => admin_url('admin.php?page=tssg-expenses-list&tab=bills' . ($overdue > 0 ? '&due=overdue' : '')),
            'tone'  => $overdue > 0 ? 'warning' : 'navy',
        ];
        $this->tiles[] = [
            'label' => 'Spent this month',
            'value' => FormatUtils::currency($spent->toDecimal(), $currency),
            'sub'   => 'Expense records since ' . FormatUtils::date($monthStart),
            'url'   => admin_url('admin.php?page=tssg-expenses-list&tab=expenses' . self::thisMonthFilter()),
            'tone'  => 'teal',
        ];
        $this->tiles[] = [
            'label' => 'To categorize',
            'value' => (string) ($unset + $waiting),
            'sub'   => self::categorizeNote($unset, $waiting, $bank),
            'url'   => $unset > 0 || $waiting === 0
                ? admin_url('admin.php?page=tssg-expenses-list&tab=expenses&paid_from=' . ExpenseRepository::PAID_FROM_NONE)
                : admin_url('admin.php?page=tssg-receipts-review'),
            'tone'  => $unset + $waiting > 0 ? 'gold' : 'quiet',
        ];
    }

    /**
     * The receipts on the worklist, where the build carries the inbox
     * (class_exists(), since the free build strips the controller) and
     * the license covers it; 0 otherwise. The slug and the feature key
     * are written out for the same reason.
     */
    private function receiptsWaiting(): int
    {
        if (!class_exists(ReceiptsReviewController::class) || !Access::allows('af_receipt_inbox')) {
            return 0;
        }

        return (new InboxItemRepository())->countWaiting(get_current_user_id());
    }

    /** "2 paid from Not sure yet, 3 receipts waiting", whichever are there, or the all-clear. */
    private static function categorizeNote(int $unset, int $waiting, int $bank): string
    {
        $parts = [];
        if ($unset > 0) {
            $parts[] = $unset . ' paid from Not sure yet';
        }
        if ($waiting > 0) {
            $parts[] = $waiting . ($waiting === 1 ? ' receipt waiting' : ' receipts waiting');
        }

        $note = $parts === [] ? 'Every expense has its account' : implode(', ', $parts);

        return $bank > 0 ? $note . '; ' . $bank . ($bank === 1 ? ' bank line waits' : ' bank lines wait') . ' under Banking' : $note;
    }

    /**
     * The bank lines waiting under To review, where the build carries
     * Banking (class_exists(), since the free build strips the
     * controller) and the license covers it; 0 otherwise. Named in the
     * tile's words only: the count is the Cash panel's and the Banking
     * page's to open.
     */
    private function bankLinesWaiting(): int
    {
        if (!class_exists(BankingController::class) || !Access::allows(BankingController::FEATURE)) {
            return 0;
        }

        return (new BankLineRepository())->countNew();
    }

    /** The Expenses tab's own This month preset, when core's date filter offers one under that key; the whole tab otherwise. */
    private static function thisMonthFilter(): string
    {
        return array_key_exists('this_month', Expense::getFilterOptions('expense_date_range')) ? '&date_range=this_month' : '';
    }

    /** A SUM read as the decimal string Money takes; '0' for an empty table. */
    private static function decimal(string $value): string
    {
        return trim($value) === '' ? '0' : trim($value);
    }

    public function render(): string
    {
        return 'admin.components.books-glance-panel';
    }
}

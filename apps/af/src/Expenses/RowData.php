<?php
// src/Expenses/RowData.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\InboxItem;
use TSSG\Works\Af\Model\ExpenseLine;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\ExpenseLineRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Repository\FileRepository;
use TSSG\Works\Settings\UserSettings;

/**
 * What a list row reads beyond its own columns (modules/expenses.md
 * 4): the vendor's name, a category's name, a team member's name, an
 * expense's lines, its receipt count and a job's label, each kept
 * for the request. ExpensesController primes a page in a few grouped
 * reads before the rows draw; a row ListHandler renders on paging
 * finds its own on a miss, so the same component serves both, as the
 * chart's rows do.
 */
final class RowData
{
    /** @var array<int, string> */
    private static array $vendorNames = [];

    /** @var array<int, string> */
    private static array $accountNames = [];

    /** @var array<int, string> */
    private static array $userNames = [];

    /** @var array<int, ExpenseLine[]> */
    private static array $expenseLines = [];

    /** @var array<string, array<int, int>> */
    private static array $fileCounts = [];

    /** @var array{0: ?string}|null the Books start date, read once for the page's rows */
    private static ?array $booksStart = null;

    // -- The Books start date

    /**
     * True for a bill dated before the Books start date, which the
     * Bills tab marks (modules/setup.md 4). Bill::isOpening() asks
     * the same question with a read of the setting each time; a page
     * of rows asks it once.
     */
    public static function fromBeforeStart(Bill $bill): bool
    {
        self::$booksStart ??= [(new PeriodService())->booksStartDate()];

        $start = self::$booksStart[0];
        $date  = (string) ($bill->bill_date ?? '');

        return $start !== null && $date !== '' && $date < $start;
    }

    // -- Priming a page

    /** @param Expense[] $expenses */
    public static function primeExpenses(array $expenses): void
    {
        $ids = $vendors = $accounts = $users = [];
        foreach ($expenses as $expense) {
            if (!$expense instanceof Expense || !$expense->id) {
                continue;
            }
            $ids[]      = (int) $expense->id;
            $vendors[]  = (int) ($expense->vendor_id ?? 0);
            $accounts[] = (int) ($expense->paid_from_account_id ?? 0);
            $users[]    = (int) ($expense->paid_by_user_id ?? 0);
        }

        if ($ids === []) {
            return;
        }

        foreach ($ids as $id) {
            self::$expenseLines[$id] = [];
        }
        foreach ((new ExpenseLineRepository())->findByParents($ids) as $line) {
            self::$expenseLines[(int) $line->expense_id][] = $line;
            $accounts[]                                      = (int) ($line->account_id ?? 0);
        }

        self::primeVendors($vendors);
        self::primeAccounts($accounts);
        self::primeUsers($users);
        self::primeFiles(Expense::class, $ids);
    }

    /** @param Bill[] $bills */
    public static function primeBills(array $bills): void
    {
        $vendors = [];
        foreach ($bills as $bill) {
            if ($bill instanceof Bill) {
                $vendors[] = (int) ($bill->vendor_id ?? 0);
            }
        }

        self::primeVendors($vendors);
    }

    /** @param MileageTrip[] $trips */
    public static function primeTrips(array $trips): void
    {
        $users = [];
        foreach ($trips as $trip) {
            if ($trip instanceof MileageTrip) {
                $users[] = (int) ($trip->driver_user_id ?? 0);
            }
        }

        self::primeUsers($users);
    }

    // -- One row's reads

    public static function vendorName(int $vendorId): string
    {
        if ($vendorId <= 0) {
            return '';
        }
        if (!array_key_exists($vendorId, self::$vendorNames)) {
            $vendor                         = Vendor::find($vendorId);
            self::$vendorNames[$vendorId] = $vendor instanceof Vendor ? $vendor->displayTitle() : '';
        }

        return self::$vendorNames[$vendorId];
    }

    public static function accountName(int $accountId): string
    {
        if ($accountId <= 0) {
            return '';
        }
        if (!array_key_exists($accountId, self::$accountNames)) {
            $account                          = Account::find($accountId);
            self::$accountNames[$accountId] = $account instanceof Account ? (string) $account->name : '';
        }

        return self::$accountNames[$accountId];
    }

    public static function userName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        if (!array_key_exists($userId, self::$userNames)) {
            self::$userNames[$userId] = UserSettings::displayName($userId);
        }

        return self::$userNames[$userId];
    }

    /** @return ExpenseLine[] */
    public static function expenseLines(int $expenseId): array
    {
        if ($expenseId <= 0) {
            return [];
        }
        if (!array_key_exists($expenseId, self::$expenseLines)) {
            self::$expenseLines[$expenseId] = ExpenseLine::findByExpense($expenseId);
        }

        return self::$expenseLines[$expenseId];
    }

    public static function fileCount(string $modelClass, int $id): int
    {
        if ($id <= 0) {
            return 0;
        }
        if (!isset(self::$fileCounts[$modelClass]) || !array_key_exists($id, self::$fileCounts[$modelClass])) {
            self::primeFiles($modelClass, [$id]);
        }

        return self::$fileCounts[$modelClass][$id] ?? 0;
    }

    /** The job as the CRM names it, through the Party contract, or '' when the expense names none. */
    public static function jobLabel(int $clientRef, int $jobRef): string
    {
        if ($clientRef <= 0 || $jobRef <= 0) {
            return '';
        }

        foreach ((new PartyJobs())->jobsFor($clientRef) as $job) {
            if ($job->id === $jobRef) {
                return PartyJobs::label($job);
            }
        }

        return '';
    }

    // -- The grouped reads

    /**
     * The Receipts worklist's page: who submitted each item and the
     * files on it (round C).
     *
     * @param list<object> $items
     */
    public static function primeInboxItems(array $items): void
    {
        $users = [];
        $ids   = [];
        foreach ($items as $item) {
            if (!$item instanceof InboxItem) {
                continue;
            }
            $ids[] = (int) $item->id;
            if ((int) ($item->submitted_by ?? 0) > 0) {
                $users[] = (int) $item->submitted_by;
            }
        }

        self::primeUsers($users);
        self::primeFiles(InboxItem::class, $ids);
    }

    /** @param list<int> $ids */
    private static function primeVendors(array $ids): void
    {
        $missing = self::missing($ids, self::$vendorNames);
        if ($missing === []) {
            return;
        }

        foreach ($missing as $id) {
            self::$vendorNames[$id] = '';
        }
        foreach ((new VendorRepository())->findByIds($missing) as $vendor) {
            self::$vendorNames[(int) $vendor->id] = $vendor->displayTitle();
        }
    }

    /** @param list<int> $ids */
    private static function primeAccounts(array $ids): void
    {
        $missing = self::missing($ids, self::$accountNames);
        if ($missing === []) {
            return;
        }

        foreach ($missing as $id) {
            self::$accountNames[$id] = '';
        }
        foreach ((new AccountRepository())->findByIds($missing) as $account) {
            self::$accountNames[(int) $account->id] = (string) $account->name;
        }
    }

    /** @param list<int> $ids */
    private static function primeUsers(array $ids): void
    {
        foreach (self::missing($ids, self::$userNames) as $id) {
            self::$userNames[$id] = UserSettings::displayName($id);
        }
    }

    /** @param list<int> $ids */
    private static function primeFiles(string $modelClass, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return;
        }

        $counts = (new FileRepository())->countByOwners($modelClass, $ids);
        foreach ($ids as $id) {
            self::$fileCounts[$modelClass][$id] = (int) ($counts[$id] ?? 0);
        }
    }

    /**
     * @param list<int> $ids
     * @param array<int, mixed> $known
     * @return list<int>
     */
    private static function missing(array $ids, array $known): array
    {
        $missing = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id > 0 && !array_key_exists($id, $known)) {
                $missing[] = $id;
            }
        }

        return $missing;
    }
}

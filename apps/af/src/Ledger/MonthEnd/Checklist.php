<?php
// src/Ledger/MonthEnd/Checklist.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger\MonthEnd;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Banking\BankingController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ReceiptsReviewController;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Repository\BankAccountRepository;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Repository\ReconciliationRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Controllers\Admin\MoveController;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * What is still open before a month is locked (modules/month-end.md
 * 5): each item a query computed in code and a link to the screen that
 * settles it, never a list a person ticks. The year-end checklist's
 * mould (Tax\YearEnd\Checklist), on its repositories, over the window
 * from the Books start date through the month's last day, since an
 * older line still waiting is as open as one of the month itself.
 *
 * An item whose module the build does not carry (Banking, the receipt
 * inbox) is left out, as is the QuickBooks item on a site that never
 * used the move. Exchange rates, possible duplicates and expenses
 * without a receipt are no items: the owner left them out on 19
 * November 2026, since Books keeps one currency, the import drops
 * repeats, and a business that keeps no receipts would never see the
 * last one tick.
 */
final class Checklist
{
    /**
     * @return list<array{key: string, label: string, done: bool, count: int, detail: string, url: string}>
     */
    public static function for(MonthEnd $month): array
    {
        $start = Settings::string(SettingKeys::AF_BOOKS_START_DATE, $month->from);
        $to    = $month->to;
        $day   = $month->toLabel();
        $items = [];

        $unposted = (new PostingRepository())->countUnposted(ReconcileBillingPostings::INTERVAL_SECONDS);
        $reading  = BooksSetup::isReading();
        $items[]  = self::item(
            'posting',
            'Everything has posted',
            $unposted + ($reading ? 1 : 0),
            $reading
                ? 'Books is still reading the CRM\'s history'
                : $unposted . ($unposted === 1 ? ' document' : ' documents') . ' started posting and did not finish',
            admin_url('admin.php?page=tssg-accounting&tab=journal&unposted=1')
        );

        if (class_exists(BankingController::class)) {
            $toReview = (new BankLineRepository())->countNewBetween($start, $to);
            $items[]  = self::item(
                'bank_lines',
                'Statement lines are reviewed',
                $toReview,
                $toReview . ($toReview === 1 ? ' line' : ' lines') . ' dated on or before ' . $day . ' to review',
                admin_url('admin.php?page=tssg-bank-review')
            );

            $open    = self::unreconciledAccounts($to);
            $items[] = self::item(
                'reconciled',
                'Bank and card accounts are reconciled through ' . $day,
                count($open),
                self::names($open) . (count($open) === 1 ? ' is' : ' are') . ' not reconciled through ' . $day,
                admin_url('admin.php?page=tssg-banking')
            );
        }

        if (class_exists(ReceiptsReviewController::class)) {
            $receipts = (new InboxItemRepository())->countWaiting();
            $items[]  = self::item(
                'receipts',
                'No receipts are waiting',
                $receipts,
                $receipts . ($receipts === 1 ? ' receipt' : ' receipts') . ' to review',
                admin_url('admin.php?page=tssg-receipts-review')
            );
        }

        $unset   = count((new ExpenseRepository())->findPaidFromUnsetBetween($start, $to));
        $items[] = self::item(
            'paid_from',
            'Every expense says where it was paid from',
            $unset,
            $unset . ($unset === 1 ? ' expense' : ' expenses') . ' through ' . $day . ' paid from Not sure yet',
            admin_url('admin.php?page=tssg-expenses-list&tab=expenses&paid_from=' . ExpenseRepository::PAID_FROM_NONE)
        );

        // With no agency there is no period at all, which is not the
        // same as nothing to file while tax stands collected; the
        // year-end checklist reads it the same way.
        $ledger   = new LedgerQuery();
        $standing = (new TaxService())->looseTax();
        $agencies = new TaxAgencyRepository();
        $notSetUp = $agencies->countLive() + $agencies->countArchived() === 0;
        $unfiled  = (new TaxPeriodRepository())->countOpenEndingBetween($start, $to);
        $items[]  = $notSetUp && !$standing->isZero()
            ? self::item(
                'tax_periods',
                'Sales tax returns of periods that have ended are filed',
                1,
                'Sales tax is not set up, so the ' . $ledger->format($standing) . ' collected has no return to be filed on',
                admin_url('admin.php?page=tssg-taxes&tab=sales-tax')
            )
            : self::item(
                'tax_periods',
                'Sales tax returns of periods that have ended are filed',
                $unfiled,
                $unfiled . ($unfiled === 1 ? ' period has ended and is not filed' : ' periods have ended and are not filed'),
                admin_url('admin.php?page=tssg-taxes&tab=sales-tax')
            );

        $chart    = new ChartService();
        $deposits = count($ledger->unappliedDeposits());
        $items[]  = self::item(
            'deposits',
            'Every deposit is applied to an invoice',
            $deposits,
            $deposits . ($deposits === 1 ? ' deposit' : ' deposits') . ' no invoice uses',
            self::accountUrl($chart, SystemAccounts::CUSTOMER_DEPOSITS)
        );

        $opening = self::openingEquity($chart, $ledger);
        $items[] = self::item(
            'opening_equity',
            'Opening Balance Equity is at zero',
            $opening === '' ? 0 : 1,
            'Opening Balance Equity holds ' . $opening . '. Move it to Owner\'s Investment or Retained Earnings with a journal entry',
            self::accountUrl($chart, SystemAccounts::OPENING_EQUITY)
        );

        $move = self::moveSteps();
        if ($move !== null) {
            $items[] = self::item(
                'move',
                'The QuickBooks import is finished',
                count($move),
                'Still open: ' . self::steps($move),
                Move::url()
            );
        }

        return $items;
    }

    /**
     * The items still open, for the dashboard panel and the question
     * Lock asks.
     *
     * @return list<array{key: string, label: string, done: bool, count: int, detail: string, url: string}>
     */
    public static function open(MonthEnd $month): array
    {
        return array_values(array_filter(self::for($month), static fn(array $item): bool => !$item['done']));
    }

    /**
     * One item: done while nothing is counted, and the detail only
     * while something is.
     *
     * @return array{key: string, label: string, done: bool, count: int, detail: string, url: string}
     */
    private static function item(string $key, string $label, int $count, string $detail, string $url): array
    {
        return [
            'key'    => $key,
            'label'  => $label,
            'done'   => $count === 0,
            'count'  => $count,
            'detail' => $count === 0 ? '' : $detail,
            'url'    => $url,
        ];
    }

    /**
     * The live bank and card accounts with a statement imported whose
     * latest standing reconciliation stops short of a day. An account
     * no statement has reached has nothing to be reconciled against,
     * and the Stripe row is settled by its payouts, not by a statement.
     *
     * @return list<string>
     */
    private static function unreconciledAccounts(string $through): array
    {
        $reconciliations = new ReconciliationRepository();
        $names           = [];

        foreach ((new BankAccountRepository())->findLive() as $account) {
            if ($account->isProcessor() || (string) ($account->imported_through ?? '') === '') {
                continue;
            }

            $latest = $reconciliations->findLatestStanding((int) $account->id);
            if ($latest === null || (string) $latest->period_end < $through) {
                $names[] = $account->displayTitle();
            }
        }

        return $names;
    }

    /**
     * The open rows of the move's checklist, by their labels, once the
     * move has run at all; null on a site that never used it.
     *
     * @return list<string>|null
     */
    private static function moveSteps(): ?array
    {
        if (ImportLinks::counts(Move::QUICKBOOKS) === []) {
            return null;
        }

        $open = [];
        foreach (MoveController::checklist(Move::QUICKBOOKS) as $row) {
            if (!$row['complete']) {
                $open[] = $row['label'];
            }
        }

        return $open;
    }

    /**
     * The move's open steps as one line: each step is a phrase of its
     * own that may hold a comma ("Opening balances posted, with unpaid
     * invoices and bills tied to the trial balance"), so the steps are
     * set apart by semicolons, and each takes a small first letter
     * unless its first word is a name ("QuickBooks").
     *
     * @param list<string> $steps
     */
    private static function steps(array $steps): string
    {
        return implode('; ', array_map(static function (string $step): string {
            $first = (string) strtok($step, ' ');

            return $first !== '' && $first === ucfirst(strtolower($first)) ? lcfirst($step) : $step;
        }, $steps));
    }

    /**
     * "Checking", "Checking and Savings", "Checking, Savings and Card".
     *
     * @param list<string> $names
     */
    private static function names(array $names): string
    {
        if (count($names) < 2) {
            return (string) ($names[0] ?? '');
        }

        $last = array_pop($names);

        return implode(', ', $names) . ' and ' . $last;
    }

    /** The balance Opening Balance Equity still holds, formatted, or '' at zero or before the chart exists. */
    private static function openingEquity(ChartService $chart, LedgerQuery $ledger): string
    {
        try {
            $balance = $ledger->balanceOf($chart->systemAccount(SystemAccounts::OPENING_EQUITY));
        } catch (LedgerException) {
            return '';
        }

        return $balance->isZero() ? '' : $ledger->format($balance);
    }

    private static function accountUrl(ChartService $chart, string $systemKey): string
    {
        try {
            return admin_url('admin.php?page=tssg-account-edit&id=' . (int) $chart->systemAccount($systemKey)->id);
        } catch (LedgerException) {
            return admin_url('admin.php?page=tssg-accounting');
        }
    }
}

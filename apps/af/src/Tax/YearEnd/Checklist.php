<?php
// src/Tax/YearEnd/Checklist.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax\YearEnd;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Banking\BankingController;
use TSSG\Works\Af\Controllers\Admin\Expenses\ReceiptsReviewController;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Repository\BankAccountRepository;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Repository\ReconciliationRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Af\Tax\Form1099;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Utils\FormatUtils;

/**
 * What is still open before a fiscal year closes (modules/taxes.md
 * 5): each item a query computed in code and a link to the screen
 * that settles it, never a list a person ticks. An item whose module
 * the build does not carry (Banking, the receipt inbox) is left out.
 * The month-end checklist of AI_IN_BOOKS.md 3.6 takes these item
 * queries when its round comes.
 *
 * The two sales tax items read the ledger, not the setup: tax that
 * stands on Sales Tax Payable itself has no agency whether or not a
 * rate was ever made, so a business that charged tax and never set
 * sales tax up reads To do on both, where counting rates and periods
 * alone answered Done over an empty setup (11 November 2026).
 */
final class Checklist
{
    /**
     * @return list<array{key: string, label: string, done: bool, count: int, detail: string, url: string}>
     */
    public static function for(int $fiscalYear): array
    {
        [$from, $to] = (new PeriodService())->fiscalYearBounds($fiscalYear);
        $items       = [];

        $unposted = (new PostingRepository())->countUnposted(ReconcileBillingPostings::INTERVAL_SECONDS);
        $items[]  = self::item(
            'posting',
            'Everything has posted',
            $unposted,
            $unposted . ($unposted === 1 ? ' document' : ' documents') . ' started posting and did not finish',
            admin_url('admin.php?page=tssg-accounting&tab=journal&unposted=1')
        );

        if (class_exists(BankingController::class)) {
            $toReview = (new BankLineRepository())->countNewBetween($from, $to);
            $items[]  = self::item(
                'bank_lines',
                'Statement lines are reviewed',
                $toReview,
                $toReview . ($toReview === 1 ? ' line' : ' lines') . ' dated in the year to review',
                admin_url('admin.php?page=tssg-bank-review')
            );

            $open    = self::unreconciledAccounts($to);
            $items[] = self::item(
                'reconciled',
                'Bank and card accounts are reconciled through ' . self::day($to),
                count($open),
                implode(', ', $open) . (count($open) === 1 ? ' is' : ' are') . ' not reconciled through the year end',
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

        $unset   = count((new ExpenseRepository())->findPaidFromUnsetBetween($from, $to));
        $items[] = self::item(
            'paid_from',
            'Every expense says where it was paid from',
            $unset,
            $unset . ($unset === 1 ? ' expense' : ' expenses') . ' in the year paid from Not sure yet',
            admin_url('admin.php?page=tssg-expenses-list&tab=expenses&paid_from=' . ExpenseRepository::PAID_FROM_NONE)
        );

        // Tax with no agency, read from the ledger alone: what stands
        // on Sales Tax Payable itself, one sum, and the invoices whose
        // entry put tax there. Either is To do; an invoice and its
        // refund can net the account to nothing with both still
        // waiting to be assigned.
        $ledger   = new LedgerQuery();
        $taxes    = new TaxService();
        $standing = $taxes->looseTax();
        $invoices = $taxes->looseInvoiceCount();
        $agencies = new TaxAgencyRepository();
        $notSetUp = $agencies->countLive() + $agencies->countArchived() === 0;
        $loose    = !$standing->isZero() || $invoices > 0;

        // A period still running cannot be filed yet, so only the
        // ones that have ended count. With no agency there is no
        // period at all, which is not the same as nothing to file
        // while tax stands collected.
        $yesterday = (new \DateTimeImmutable(current_time('Y-m-d')))->modify('-1 day')->format('Y-m-d');
        $unfiled   = (new TaxPeriodRepository())->countOpenEndingBetween($from, min($to, $yesterday));
        $items[]   = $notSetUp && !$standing->isZero()
            ? self::item(
                'tax_periods',
                'Sales tax periods ending in the year are filed',
                1,
                'Sales tax is not set up, so the ' . $ledger->format($standing) . ' collected has no period to be filed in',
                admin_url('admin.php?page=tssg-taxes&tab=sales-tax')
            )
            : self::item(
                'tax_periods',
                'Sales tax periods ending in the year are filed',
                $unfiled,
                $unfiled . ($unfiled === 1 ? ' period has ended and is not filed' : ' periods have ended and are not filed'),
                admin_url('admin.php?page=tssg-taxes&tab=sales-tax')
            );

        $count   = $invoices >= TaxService::LOOSE_COUNT_LIMIT ? $invoices . ' or more invoices' : $invoices . ($invoices === 1 ? ' invoice' : ' invoices');
        $items[] = self::item(
            'tax_assigned',
            'Every dollar of sales tax has an agency',
            $loose ? max(1, $invoices) : 0,
            match (true) {
                $invoices > 0 && $standing->isZero() => $count . ($invoices === 1 ? ' holds' : ' hold') . " sales tax that isn't assigned to an agency",
                $invoices > 0                        => $ledger->format($standing) . ' of sales tax, on ' . $count . ", isn't assigned to an agency",
                default                              => $ledger->format($standing) . ' stands on Sales Tax Payable itself, with no agency',
            },
            admin_url('admin.php?page=tssg-taxes&tab=sales-tax&unassigned=1')
        );

        // The 1099s of the calendar year that ended in the fiscal year.
        $taxYear = substr($to, 5) === '12-31' ? (int) substr($to, 0, 4) : (int) substr($to, 0, 4) - 1;
        $missing = 0;
        $over    = 0;
        foreach ((new Form1099())->forYear($taxYear) as $row) {
            if (!$row->over) {
                continue;
            }
            $over++;
            if ($row->missing !== []) {
                $missing++;
            }
        }
        $items[] = self::item(
            'form_1099',
            $over === 0 ? 'No 1099 is needed for ' . $taxYear : 'The ' . $taxYear . ' 1099s have what they need',
            $missing,
            $missing . ' of the ' . $over . ($over === 1 ? ' contractor' : ' contractors') . ' due a 1099 ' . ($missing === 1 ? 'is' : 'are') . ' missing a tax ID or an address',
            admin_url('admin.php?page=tssg-taxes&tab=1099s&year=' . $taxYear)
        );

        $deposits = count($ledger->unappliedDeposits());
        $chart    = new ChartService();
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

        $figures = ScheduleC::for($fiscalYear);
        if ($figures->hasLines) {
            $unmapped = count($figures->unmapped);
            $items[]  = self::item(
                'schedule_c',
                'Every account with a figure has a Schedule C line',
                $unmapped,
                $unmapped . ($unmapped === 1 ? ' account has' : ' accounts have') . ' a figure and no line',
                admin_url('admin.php?page=tssg-taxes&tab=year-end&fy=' . $fiscalYear . '#tssg-schedule-c')
            );
        }

        return $items;
    }

    /** How many items are still to do, for the close's modal. */
    public static function openCount(int $fiscalYear): int
    {
        return count(array_filter(self::for($fiscalYear), static fn(array $item): bool => !$item['done']));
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

    /** The live bank and card accounts whose latest standing reconciliation stops short of a day. @return list<string> */
    private static function unreconciledAccounts(string $through): array
    {
        $reconciliations = new ReconciliationRepository();
        $names           = [];

        foreach ((new BankAccountRepository())->findLive() as $account) {
            $latest = $reconciliations->findLatestStanding((int) $account->id);
            if ($latest === null || (string) $latest->period_end < $through) {
                $names[] = $account->displayTitle();
            }
        }

        return $names;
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

    private static function day(string $date): string
    {
        return FormatUtils::date($date);
    }
}

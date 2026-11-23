<?php
// src/Reports/BooksReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Reports\Reports;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * What every Books report shares (modules/reports.md 5): it belongs
 * to Books, counts its fiscal year from the month the Accounting tab
 * names, opens on the business's basis where it offers both, and is
 * cached against the journal and the chart, since no report reads
 * anything that changes without one of them changing. sums() hands a
 * statement the one set of sums it is written against, the journal
 * as posted or the cash view over it, so no report knows which it
 * holds. Until the chart is set up a report has nothing to read and
 * is not offered.
 *
 * The helpers below are the parts the statements repeat: the chart
 * in its own order, an account's row label, the link to the General
 * Ledger behind a figure, and the sentences a statement on a cash
 * basis owes its reader.
 */
abstract class BooksReport extends AbstractReport
{
    public const BASIS_ACCRUAL = 'accrual';
    public const BASIS_CASH    = 'cash';

    /** The tabs of the Books Reports page, in the order AfApp::reports() fills them (modules/reports.md 4). */
    public const GROUP_STATEMENTS = 'Statements';
    public const GROUP_SALES      = 'Sales';
    public const GROUP_EXPENSES   = 'Expenses';
    public const GROUP_BANKING    = 'Banking';
    public const GROUP_TAXES      = 'Taxes';
    public const GROUP_ACCOUNTING = 'Accounting';

    /** What a cash view calls Customer Deposits and Customer Credits together (NAVIGATION.md 5). */
    public const UNAPPLIED_LABEL = 'Deposits and credits not yet applied';

    /** How many lines a ledger report draws on screen; the download carries every line (modules/reports.md 10). */
    public const SCREEN_LINES = 500;

    /** @var ?list<array{account: Account, depth: int}> the chart, read once per report */
    private ?array $chartRows = null;

    public static function app(): string
    {
        return AfApp::SLUG;
    }

    public static function fiscalYearStartMonth(): int
    {
        return (new PeriodService())->fiscalYearStartMonth();
    }

    public static function defaultBasis(): string
    {
        $bases = static::bases();

        return count($bases) > 1 && in_array(AfSettings::reportBasis(), $bases, true) ? AfSettings::reportBasis() : parent::defaultBasis();
    }

    /** No Books report is listed until Books setup is finished: nothing has posted to read (modules/setup.md 5, The hold). */
    public static function available(): bool
    {
        return BooksSetup::isLive();
    }

    /**
     * From Finish until the first read of the CRM's history has ended
     * every Books report says its figures are still filling in
     * (modules/setup.md 5, Finish).
     */
    public static function standingNotes(): array
    {
        return BooksSetup::isReading()
            ? ['Books is still reading your CRM history, so these figures will move until it finishes.']
            : [];
    }

    /**
     * The newest journal entry, the chart's latest change and the
     * three settings a figure can turn on. An entry is never changed
     * or deleted, so the highest id says whether the journal moved.
     */
    public static function dataVersion(): string
    {
        return implode('.', [
            (new JournalEntryRepository())->latestId(),
            (new AccountRepository())->latestChange(),
            Settings::string(SettingKeys::AF_FISCAL_YEAR_START, ''),
            Settings::string(SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID, ''),
            Settings::string(SettingKeys::AF_BOOKS_START_DATE, ''),
        ]);
    }

    // -- The sums

    protected function sums(string $basis): Sums
    {
        return $basis === self::BASIS_CASH ? new CashBasis() : new LedgerQuery();
    }

    /** @return array<string, string> the two bases as the toggle lists them */
    protected static function bothBases(): array
    {
        return [self::BASIS_ACCRUAL, self::BASIS_CASH];
    }

    // -- The chart

    /**
     * Every finished account in the chart's order with its depth,
     * archived ones included: a statement lists what has a figure.
     *
     * @return list<array{account: Account, depth: int}>
     */
    protected function accounts(): array
    {
        return $this->chartRows ??= (new AccountRepository())->chartOrder();
    }

    /**
     * The chart's rows of the types given, in the order given.
     *
     * @param  list<string> $types
     * @return list<array{account: Account, depth: int}>
     */
    protected function accountsOf(array $types): array
    {
        $rows = [];
        foreach ($types as $type) {
            foreach ($this->accounts() as $row) {
                if ((string) $row['account']->type === $type) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * The accounts of the types given that have something to show,
     * in the chart's order. A parent is listed above a sub-account
     * that has a figure even when it has none of its own, so no row
     * hangs indented under nothing.
     *
     * @param  list<string>        $types
     * @param  callable(int): bool $shows whether an account, by id, has a figure
     * @return list<array{account: Account, depth: int}>
     */
    protected function listed(array $types, callable $shows): array
    {
        $rows   = [];
        $parent = null;

        foreach ($this->accountsOf($types) as $row) {
            $has = $shows((int) $row['account']->id);

            if ($row['depth'] === 0) {
                $parent = $has ? null : $row;
                if ($has) {
                    $rows[] = $row;
                }
                continue;
            }
            if (!$has) {
                continue;
            }
            if ($parent !== null) {
                $rows[] = $parent;
                $parent = null;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** 'Sales' or '4000 Sales': the account as a statement names it. */
    protected static function accountLabel(Account $account): string
    {
        $code = trim((string) ($account->code ?? ''));

        return ($code === '' ? '' : $code . ' ') . (string) $account->name;
    }

    // -- Links

    /**
     * The General Ledger for one account over a window; '' for the
     * line a cash view makes of Customer Deposits and Customer
     * Credits, which is no account of the chart. The link is the
     * same whoever reads the report: the table draws it as text for
     * a person who may not open the General Ledger.
     */
    protected function ledgerUrl(int $accountId, string $from, string $to): string
    {
        if ($accountId <= 0 || $from === '') {
            return '';
        }

        return Reports::url(GeneralLedgerReport::key(), ['account' => $accountId, 'from' => $from, 'to' => $to]);
    }

    /** The first day of the fiscal year a day falls in. */
    protected static function yearStartOf(string $date): string
    {
        $periods = new PeriodService();

        return $periods->fiscalYearBounds($periods->fiscalYearOf($date))[0];
    }

    /** @return list<string> every month a window touches, as Y-m, oldest first */
    protected static function monthsOf(string $from, string $to): array
    {
        $months = [];
        $month  = new \DateTimeImmutable(substr($from, 0, 7) . '-01');
        $last   = substr($to, 0, 7);

        while ($month->format('Y-m') <= $last && count($months) < 600) {
            $months[] = $month->format('Y-m');
            $month    = $month->modify('+1 month');
        }

        return $months;
    }

    // -- Rows

    /** A figure's cells beside its comparison: the three Change columns, or nothing when the report is not comparing. */
    protected static function compare(ReportRow $row, string $key, Money $now, ?Money $then, int $polarity = 0): ReportRow
    {
        if ($then !== null) {
            ReportChange::apply($row, $key, $now->toDecimal(), $then->toDecimal(), $now->currency(), $polarity);
        }

        return $row;
    }

    protected static function zero(ReportRequest $request): Money
    {
        return Money::ofMinor(0, $request->currency);
    }

    /**
     * Debits less credits turned to the side a section reads on: as
     * it is where debits add (assets, costs, expenses), turned over
     * where credits do (income, liabilities, equity). A contra
     * account then shows below zero in its section, which is the
     * sign a reader expects of it.
     */
    protected static function onSide(Money $net, int $sign): Money
    {
        return $sign < 0 ? $net->negate() : $net;
    }

    // -- Notes

    /** The one line that says which basis a statement was read on (NAVIGATION.md 5). */
    protected static function basisNote(string $basis): string
    {
        return $basis === self::BASIS_CASH
            ? 'Cash basis: income counts when it is paid.'
            : 'Accrual basis: income counts when it is invoiced.';
    }

    /**
     * What a statement on a cash basis says about the two open
     * accounts when either holds a figure (modules/reports.md 5,
     * rule 6): they read zero on this basis but for entries that
     * name no invoice or bill and money paid beyond what one asked,
     * and the aging is where those entries are listed a row each.
     *
     * @return list<string>
     */
    protected function openAccountNotes(Sums $sums, string $asOf, string $currency): array
    {
        if (!$sums instanceof CashBasis) {
            return [];
        }

        $notes = [];
        $open  = $sums->openBalances($asOf);

        if (!$open['receivable']->isZero()) {
            $notes[] = 'Accounts Receivable reads ' . FormatUtils::currency($open['receivable']->toDecimal(), $currency)
                . ' on a cash basis: entries that name no invoice, and money received beyond what an invoice asked. '
                . ReceivablesAgingReport::title() . ' lists the entries under ' . ReceivablesAgingReport::looseLabel() . ', each opening its journal entry.';
        }
        if (!$open['payable']->isZero()) {
            $notes[] = 'Accounts Payable reads ' . FormatUtils::currency($open['payable']->toDecimal(), $currency)
                . ' on a cash basis: entries that name no bill, and money paid beyond what a bill asked. '
                . PayablesAgingReport::title() . ' lists the entries under ' . PayablesAgingReport::looseLabel() . ', each opening its journal entry.';
        }

        return $notes;
    }
}

<?php
// src/Reports/BalanceSheetReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Reports\Reports;
use TSSG\Works\Utils\Money;

/**
 * What the business owns, owes and is worth on a day (REPORTS.md 3.2,
 * modules/reports.md 10): every asset, liability and equity account
 * with a balance, in the chart's order, each section with its total,
 * and the two sides equal. Net Profit, year to date, is a line of
 * Equity worked out from the profit and loss accounts since the
 * fiscal year began, and Retained Earnings carries what the earlier
 * years made, so the sheet reads the same whether a year was closed
 * or not.
 *
 * On a cash basis Accounts Receivable, Accounts Payable, Customer
 * Deposits and Customer Credits read zero and Net Profit takes the
 * difference, which the notes say so nobody thinks the four vanished.
 * Where the build carries Banking, a bank account's row shows beside
 * its balance the net of the statement lines still awaiting review.
 * It compares with another day. An account opens the General Ledger
 * through the day, Net Profit the Profit and Loss for the year so far.
 */
final class BalanceSheetReport extends BooksReport
{
    /**
     * The profit row's name. It is the year's profit so far and not
     * the Profit and Loss's Net Profit for whatever period that
     * report was last read over, which is what the bare words were
     * taken for beside it in the accountant package.
     */
    public const NET_PROFIT_LABEL = 'Net Profit, year to date';

    public static function key(): string
    {
        return 'af_balance_sheet';
    }

    public static function title(): string
    {
        return 'Balance Sheet';
    }

    public static function icon(): string
    {
        return 'report-balance';
    }

    public static function description(): string
    {
        return 'What the business owns, owes and is worth on a day.';
    }

    public static function group(): string
    {
        return self::GROUP_STATEMENTS;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function period(): string
    {
        return self::PERIOD_AS_OF;
    }

    public static function bases(): array
    {
        return self::bothBases();
    }

    public static function comparison(): bool
    {
        return true;
    }

    public static function aiRows(): int
    {
        return 200;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $asOf      = $request->to;
        $sums      = $this->sums($request->basis);
        $now       = $sums->balances($asOf);
        $comparing = $request->compareTo !== null;
        $then      = $comparing ? $sums->balances($request->compareTo) : [];
        $zero      = self::zero($request);
        $yearStart = self::yearStartOf($asOf);

        $pending = Access::carries('af_banking') ? (new BankLineRepository())->sumNewByLedgerAccount($asOf) : [];

        $columns = [new ReportColumn('account', 'Account'), new ReportColumn('amount', 'Balance', 'money', 'right')];
        if ($pending !== []) {
            $columns[] = new ReportColumn('pending', 'Awaiting review', 'money', 'right');
        }
        if ($comparing) {
            $columns = array_merge($columns, ReportChange::columns('amount', $request->compareLabel()));
        }

        // Net Profit: the profit and loss accounts since the year
        // began and, on a cash basis, the one line Customer Deposits
        // and Customer Credits read as.
        $types = [];
        foreach ($this->accounts() as $row) {
            $types[(int) $row['account']->id] = (string) $row['account']->type;
        }
        $profit = static function (array $balances) use ($types, $zero): Money {
            $sum = $zero;
            foreach ($balances as $accountId => $net) {
                if ($accountId === Sums::UNAPPLIED || in_array($types[$accountId] ?? '', Account::PROFIT_AND_LOSS_TYPES, true)) {
                    $sum = $sum->minus($net);
                }
            }

            return $sum;
        };
        $netNow  = $profit($now);
        $netThen = $profit($then);

        $rows     = [];
        $totals   = [];
        $sections = [
            'assets'      => ['Assets', Account::TYPE_ASSET, 1, 'Total Assets'],
            'liabilities' => ['Liabilities', Account::TYPE_LIABILITY, -1, 'Total Liabilities'],
            'equity'      => ['Equity', Account::TYPE_EQUITY, -1, 'Total Equity'],
        ];

        foreach ($sections as $name => [$heading, $type, $sign, $totalLabel]) {
            $rows[]     = new ReportRow('header', ['account' => $heading]);
            $sumNow     = $zero;
            $sumThen    = $zero;

            $shows = static fn(int $id): bool => isset($now[$id]) || isset($then[$id]) || isset($pending[$id]);
            foreach ($this->listed([$type], $shows) as $chartRow) {
                $account   = $chartRow['account'];
                $accountId = (int) $account->id;
                $figure    = self::onSide($now[$accountId] ?? $zero, $sign);
                $earlier   = self::onSide($then[$accountId] ?? $zero, $sign);

                $cells = ['account' => self::accountLabel($account), 'amount' => $figure->toDecimal()];
                if (isset($pending[$accountId])) {
                    $cells['pending'] = Money::fromDecimal($pending[$accountId], $request->currency)->toDecimal();
                }

                $rows[]  = self::compare(
                    new ReportRow('detail', $cells, $this->ledgerUrl($accountId, $yearStart, $asOf), 1 + $chartRow['depth']),
                    'amount',
                    $figure,
                    $comparing ? $earlier : null
                );
                $sumNow  = $sumNow->plus($figure);
                $sumThen = $sumThen->plus($earlier);
            }

            if ($name === 'equity') {
                $url     = Reports::url(ProfitAndLossReport::key(), ['from' => $yearStart, 'to' => $asOf, 'basis' => $request->basis]);
                $rows[]  = self::compare(new ReportRow('detail', ['account' => self::NET_PROFIT_LABEL, 'amount' => $netNow->toDecimal()], $url, 1), 'amount', $netNow, $comparing ? $netThen : null);
                $sumNow  = $sumNow->plus($netNow);
                $sumThen = $sumThen->plus($netThen);
            }

            $totals[$name] = [$sumNow, $sumThen];
            $rows[]        = self::compare(new ReportRow('subtotal', ['account' => $totalLabel, 'amount' => $sumNow->toDecimal()]), 'amount', $sumNow, $comparing ? $sumThen : null);
        }

        $bothNow  = $totals['liabilities'][0]->plus($totals['equity'][0]);
        $bothThen = $totals['liabilities'][1]->plus($totals['equity'][1]);
        $rows[]   = self::compare(new ReportRow('total', ['account' => 'Total Liabilities and Equity', 'amount' => $bothNow->toDecimal()]), 'amount', $bothNow, $comparing ? $bothThen : null);

        $notes = [self::basisNote($request->basis)];
        if ($request->basis === self::BASIS_CASH) {
            $notes[] = 'On a cash basis Accounts Receivable, Accounts Payable, Customer Deposits and Customer Credits read zero, and ' . self::NET_PROFIT_LABEL . ', takes the difference.';
        }
        $notes = array_merge($notes, $this->openAccountNotes($sums, $asOf, $request->currency));
        if ($pending !== []) {
            $notes[] = 'Awaiting review is the net of the statement lines imported for an account and not yet confirmed. They are not in its balance.';
        }
        if ($totals['assets'][0]->compare($bothNow) !== 0) {
            $notes[] = 'The two sides differ. An entry does not balance; check the Journal.';
        }

        $figure = static fn(string $label, array $pair, string $tone): array => array_filter([
            'label'   => $label,
            'value'   => $pair[0]->toDecimal(),
            'compare' => $comparing ? $pair[1]->toDecimal() : null,
            'tone'    => $tone,
        ], static fn($value): bool => $value !== null);

        return new ReportResult(
            columns: $columns,
            rows: $rows,
            totals: ['amount' => $totals['assets'][0]->toDecimal()],
            notes: $notes,
            figures: [
                $figure('Total Assets', $totals['assets'], 'gold'),
                $figure('Total Liabilities', $totals['liabilities'], 'grey'),
                $figure('Total Equity', $totals['equity'], 'teal'),
            ],
        );
    }
}

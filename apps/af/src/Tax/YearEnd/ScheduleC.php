<?php
// src/Tax/YearEnd/ScheduleC.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax\YearEnd;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\ScheduleCLines;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Reports\BooksReport;
use TSSG\Works\Af\Reports\CashBasis;
use TSSG\Works\Af\Reports\Sums;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Utils\Money;

/**
 * The year's figures by the lines of Schedule C (modules/taxes.md 5):
 * the income, cost and expense movement of a fiscal year, every
 * year-end close left out so a closed year reads what it earned,
 * grouped by each account's tax_line in the form's order with last
 * year's figures beside. On either basis (modules/reports.md 10): as
 * invoiced and billed, or as paid, which is how most sole
 * proprietors file. An account with a figure and no line is named,
 * never dropped, so the lines and that group together are the whole
 * profit and loss, and the net profit here equals the profit and
 * loss for the year on the same basis.
 *
 * On a cash basis the deposits and credits a client has paid and no
 * invoice has taken yet are income as they are received, and no
 * account of the chart: they count on the default income account's
 * line, named for what they are.
 */
final class ScheduleC
{
    public const BASIS_ACCRUAL = 'accrual';
    public const BASIS_CASH    = 'cash';

    public static function for(int $fiscalYear, string $basis = self::BASIS_ACCRUAL): ScheduleCFigures
    {
        $periods  = new PeriodService();
        $currency = AfSettings::currency();
        $zero     = Money::ofMinor(0, $currency);
        $cash     = $basis === self::BASIS_CASH ? new CashBasis() : null;

        $year  = self::netByAccount($periods->fiscalYearBounds($fiscalYear), $currency, $cash);
        $prior = self::netByAccount($periods->fiscalYearBounds($fiscalYear - 1), $currency, $cash);

        $accounts = [];
        foreach (Account::PROFIT_AND_LOSS_TYPES as $type) {
            foreach ((new AccountRepository())->findByType($type, true) as $account) {
                $accounts[(int) $account->id] = $account;
            }
        }

        $byLine   = [];
        $unmapped = [];
        $groups   = [];
        foreach (Account::PROFIT_AND_LOSS_TYPES as $type) {
            $groups[$type] = ['label' => Account::TYPE_LABELS[$type], 'amount' => $zero, 'last' => $zero];
        }

        $net     = $zero;
        $lastNet = $zero;
        $anyLine = false;

        // The cash view's own income line rides the default income
        // account's tax line, as a row of its own under it.
        if (isset($year[Sums::UNAPPLIED]) || isset($prior[Sums::UNAPPLIED])) {
            $accounts[Sums::UNAPPLIED] = null;
        }
        $unappliedLine = $cash === null ? '' : trim((string) ((new ChartService())->defaultIncomeAccount()->tax_line ?? ''));

        foreach ($accounts as $id => $account) {
            $now    = $year[$id] ?? $zero;
            $before = $prior[$id] ?? $zero;
            $line   = $account === null ? $unappliedLine : trim((string) ($account->tax_line ?? ''));
            $type   = $account === null ? Account::TYPE_INCOME : (string) $account->type;
            $name   = $account === null ? BooksReport::UNAPPLIED_LABEL : (string) $account->name;

            $anyLine = $anyLine || $line !== '';
            $net     = $net->plus($now);
            $lastNet = $lastNet->plus($before);

            // A group reads on its normal side: income as earned, the
            // other two as spent.
            $sign                    = $type === Account::TYPE_INCOME ? 1 : -1;
            $groups[$type]['amount'] = $groups[$type]['amount']->plus(self::signed($now, $sign));
            $groups[$type]['last']   = $groups[$type]['last']->plus(self::signed($before, $sign));

            if ($now->isZero() && $before->isZero()) {
                continue;
            }

            if ($line === '') {
                if (!$now->isZero()) {
                    $unmapped[] = ['id' => $id, 'name' => $name, 'type' => $type, 'amount' => self::signed($now, $sign)];
                }
                continue;
            }

            $adds            = ScheduleCLines::adds($line);
            $byLine[$line] ??= ['amount' => $zero, 'last' => $zero, 'accounts' => []];

            $byLine[$line]['amount'] = $byLine[$line]['amount']->plus(self::signed($now, $adds ? 1 : -1));
            $byLine[$line]['last']   = $byLine[$line]['last']->plus(self::signed($before, $adds ? 1 : -1));
            if (!$now->isZero()) {
                $byLine[$line]['accounts'][] = ['id' => $id, 'name' => $name, 'amount' => self::signed($now, $adds ? 1 : -1)];
            }
        }

        // The form's order first, then any line the form's list does
        // not hold, under its own code. PHP keys an array by int for
        // a line such as '1', so both lists are read back as strings.
        $order = array_map('strval', array_keys(ScheduleCLines::all()));
        foreach (array_map('strval', array_keys($byLine)) as $line) {
            if (!in_array($line, $order, true)) {
                $order[] = $line;
            }
        }

        $lines = [];
        foreach ($order as $line) {
            if (!isset($byLine[$line])) {
                continue;
            }

            $lines[] = [
                'line'     => $line,
                'label'    => ScheduleCLines::labelFor($line),
                'adds'     => ScheduleCLines::adds($line),
                'amount'   => $byLine[$line]['amount'],
                'last'     => $byLine[$line]['last'],
                'accounts' => $byLine[$line]['accounts'],
            ];
        }

        return new ScheduleCFigures($fiscalYear, $lines, $unmapped, $groups, $net, $lastNet, $anyLine, $cash === null ? self::BASIS_ACCRUAL : self::BASIS_CASH);
    }

    /**
     * A year on both bases, line by line: each line either basis has
     * a figure on, in the form's order, with its accrual and cash
     * figure, last year's as invoiced and the accounts behind it;
     * then the accounts with a figure and no line. The Year-end tab
     * and the Schedule C Summary both draw this, so neither lists a
     * line the other lacks.
     *
     * @return array{
     *     accrual: ScheduleCFigures,
     *     cash: ScheduleCFigures,
     *     lines: list<array{line: string, label: string, accrual: Money, cash: Money, last: Money, accounts: list<array{id: int, name: string, accrual: Money, cash: Money}>}>,
     *     unmapped: list<array{id: int, name: string, accrual: Money, cash: Money}>
     * }
     */
    public static function sideBySide(int $fiscalYear): array
    {
        $accrual = self::for($fiscalYear, self::BASIS_ACCRUAL);
        $cash    = self::for($fiscalYear, self::BASIS_CASH);
        $zero    = Money::ofMinor(0, AfSettings::currency());

        $lines    = [];
        $unmapped = [];
        foreach ([self::BASIS_ACCRUAL => $accrual, self::BASIS_CASH => $cash] as $basis => $figures) {
            foreach ($figures->lines as $line) {
                $code           = (string) $line['line'];
                $lines[$code] ??= ['line' => $code, 'label' => $line['label'], 'accrual' => $zero, 'cash' => $zero, 'last' => $zero, 'accounts' => []];

                $lines[$code][$basis] = $line['amount'];
                if ($basis === self::BASIS_ACCRUAL) {
                    $lines[$code]['last'] = $line['last'];
                }
                foreach ($line['accounts'] as $account) {
                    $id = (int) $account['id'];

                    $lines[$code]['accounts'][$id] ??= ['id' => $id, 'name' => $account['name'], 'accrual' => $zero, 'cash' => $zero];
                    $lines[$code]['accounts'][$id][$basis] = $account['amount'];
                }
            }

            foreach ($figures->unmapped as $account) {
                $id = (int) $account['id'];

                $unmapped[$id] ??= ['id' => $id, 'name' => $account['name'], 'accrual' => $zero, 'cash' => $zero];
                $unmapped[$id][$basis] = $account['amount'];
            }
        }

        // The form's order, then any line of the chart's own, by its code.
        $order = array_flip(array_map('strval', array_keys(ScheduleCLines::all())));
        uksort($lines, static fn(int|string $a, int|string $b): int => [$order[(string) $a] ?? PHP_INT_MAX, (string) $a] <=> [$order[(string) $b] ?? PHP_INT_MAX, (string) $b]);

        $out = [];
        foreach ($lines as $line) {
            $line['accounts'] = array_values($line['accounts']);
            $out[]            = $line;
        }

        return ['accrual' => $accrual, 'cash' => $cash, 'lines' => $out, 'unmapped' => array_values($unmapped)];
    }

    /**
     * Each profit and loss account's contribution to net profit over a
     * window: credits less debits, so income is above zero and a cost
     * below it. With the cash view given, as it reads the window, its
     * own income line under Sums::UNAPPLIED.
     *
     * @param  array{0: string, 1: string} $bounds
     * @return array<int, Money>
     */
    private static function netByAccount(array $bounds, string $currency, ?CashBasis $cash = null): array
    {
        $out = [];

        if ($cash !== null) {
            foreach ($cash->movement($bounds[0], $bounds[1], [], ['types' => Account::PROFIT_AND_LOSS_TYPES]) as $row) {
                $out[(int) $row['account_id']] = $row['net']->negate();
            }

            return $out;
        }

        foreach ((new JournalLineRepository())->movementByAccount($bounds[0], $bounds[1], Account::PROFIT_AND_LOSS_TYPES) as $accountId => $sums) {
            $out[$accountId] = Money::fromDecimal($sums['credit'], $currency)->minus(Money::fromDecimal($sums['debit'], $currency));
        }

        return $out;
    }

    private static function signed(Money $amount, int $sign): Money
    {
        return $sign < 0 ? $amount->negate() : $amount;
    }
}

<?php
// src/Reports/TrialBalanceReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;

/**
 * Every account with a balance on a day, in the chart's order, the
 * debits in one column and the credits in the other, with totals
 * that are equal by construction (REPORTS.md 3.4, modules/reports.md
 * 10). It reads Sums::balances(), so a profit and loss account shows
 * its fiscal year to the day and Retained Earnings what the earlier
 * years made, whether a year was closed or not, and on a cash basis
 * the same suppression and derivation as the statements, so an
 * accountant can tie either basis out.
 */
final class TrialBalanceReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_trial_balance';
    }

    public static function title(): string
    {
        return 'Trial Balance';
    }

    public static function icon(): string
    {
        return 'report-balance';
    }

    public static function description(): string
    {
        return 'Every account with a balance on a day, debits against credits.';
    }

    public static function group(): string
    {
        return self::GROUP_ACCOUNTING;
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

    public static function aiRows(): int
    {
        return 200;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $asOf     = $request->to;
        $sums     = $this->sums($request->basis);
        $balances = $sums->balances($asOf);
        $zero     = self::zero($request);
        $debits   = $zero;
        $credits  = $zero;
        $rows     = [];

        $add = function (string $label, int $accountId, int $depth) use (&$rows, &$debits, &$credits, $balances, $asOf, $zero): void {
            // A parent listed for its sub-accounts' sake has no figure of its own.
            $net    = $balances[$accountId] ?? $zero;
            $debit  = $net->isZero() || $net->isNegative() ? null : $net;
            $credit = $net->isNegative() ? $net->negate() : null;
            $rows[] = new ReportRow(
                'detail',
                ['account' => $label, 'debit' => $debit?->toDecimal(), 'credit' => $credit?->toDecimal()],
                $this->ledgerUrl($accountId, self::yearStartOf($asOf), $asOf),
                $depth
            );

            $debits  = $debit === null ? $debits : $debits->plus($debit);
            $credits = $credit === null ? $credits : $credits->plus($credit);
        };

        $unappliedShown = false;
        foreach ($this->listed(array_keys(Account::TYPE_LABELS), static fn(int $id): bool => isset($balances[$id])) as $row) {
            $account = $row['account'];

            // On a cash basis Customer Deposits and Customer Credits
            // read as one income line, listed after the income accounts.
            if (!$unappliedShown && isset($balances[Sums::UNAPPLIED]) && !in_array((string) $account->type, [Account::TYPE_ASSET, Account::TYPE_LIABILITY, Account::TYPE_EQUITY, Account::TYPE_INCOME], true)) {
                $add(self::UNAPPLIED_LABEL, Sums::UNAPPLIED, 0);
                $unappliedShown = true;
            }

            $add(self::accountLabel($account), (int) $account->id, $row['depth']);
        }
        if (!$unappliedShown && isset($balances[Sums::UNAPPLIED])) {
            $add(self::UNAPPLIED_LABEL, Sums::UNAPPLIED, 0);
        }

        $rows[] = new ReportRow('total', ['account' => 'Total', 'debit' => $debits->toDecimal(), 'credit' => $credits->toDecimal()]);

        return new ReportResult(
            columns: [
                new ReportColumn('account', 'Account'),
                new ReportColumn('debit', 'Debit', 'money', 'right'),
                new ReportColumn('credit', 'Credit', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['debit' => $debits->toDecimal(), 'credit' => $credits->toDecimal()],
            notes: array_merge([self::basisNote($request->basis)], $this->openAccountNotes($sums, $asOf, $request->currency)),
            figures: [
                ['label' => 'Total debits', 'value' => $debits->toDecimal()],
                ['label' => 'Total credits', 'value' => $credits->toDecimal()],
            ],
        );
    }
}

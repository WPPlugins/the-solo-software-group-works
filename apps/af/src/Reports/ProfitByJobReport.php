<?php
// src/Reports/ProfitByJobReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Account;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\Money;

/**
 * Profit by Job (modules/reports.md 10): for each job, the income
 * its invoices earned, the cost of sales and expenses posted with
 * the job, and what is left, on either basis. An invoice's lines
 * carry the job it bills (billing snapshot version 6) and a cost
 * carries the job a person chose for it, so both sides are sums over
 * job_ref and nothing is worked out. Only lines that name a job are
 * here; the profit and loss holds everything.
 *
 * Jobs are named through core's Party contract, a trashed one among
 * them, and a row opens the job by its short link.
 */
final class ProfitByJobReport extends BooksReport
{
    /** How many jobs the chart draws before the rest fold into Other. */
    private const CHART_JOBS = 10;

    public static function key(): string
    {
        return 'af_profit_by_job';
    }

    public static function title(): string
    {
        return 'Profit by Job';
    }

    public static function icon(): string
    {
        return 'job';
    }

    public static function description(): string
    {
        return 'What each job earned, what it cost, and what it left.';
    }

    public static function group(): string
    {
        return self::GROUP_SALES;
    }

    public static function bases(): array
    {
        return self::bothBases();
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    public static function aiRows(): int
    {
        return 50;
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $sums = $this->sums($request->basis);
        $zero = self::zero($request);

        $income = $this->byJob($sums, $request, [Account::TYPE_INCOME], true);
        $cost   = $this->byJob($sums, $request, [Account::TYPE_COST_OF_SALES, Account::TYPE_EXPENSE], false);

        $ids   = array_keys($income + $cost);
        $names = ReportNames::jobs([0 => $ids]);
        $jobs  = [];

        foreach ($ids as $id) {
            $earned    = $income[$id] ?? $zero;
            $spent     = $cost[$id] ?? $zero;
            $jobs[$id] = ['income' => $earned, 'cost' => $spent, 'profit' => $earned->minus($spent)];
        }

        // The most profitable first; names settle a tie.
        uksort($jobs, static function (int $a, int $b) use ($jobs, $names): int {
            $byProfit = $jobs[$b]['profit']->minor() <=> $jobs[$a]['profit']->minor();

            return $byProfit !== 0 ? $byProfit : strnatcasecmp($names[$a] ?? '', $names[$b] ?? '');
        });

        $rows   = [];
        $totals = ['income' => $zero, 'cost' => $zero, 'profit' => $zero];
        $series = [];
        $other  = $zero;

        foreach ($jobs as $id => $figures) {
            $row = new ReportRow('detail', self::cells($names[$id] ?? 'Job ' . $id, $figures), ReportNames::jobUrl($id));
            if ($figures['profit']->isNegative()) {
                $row->tones['profit'] = ReportRow::TONE_BAD;
            }
            $rows[] = $row;

            foreach ($totals as $key => $sum) {
                $totals[$key] = $sum->plus($figures[$key]);
            }
            if (count($series) < self::CHART_JOBS) {
                $series[$names[$id] ?? 'Job ' . $id] = $figures['profit']->toDecimal();
            } else {
                $other = $other->plus($figures['profit']);
            }
        }
        if (!$other->isZero()) {
            $series['Other'] = $other->toDecimal();
        }
        if ($rows !== []) {
            $rows[] = new ReportRow('total', self::cells('Total', $totals));
        }

        return new ReportResult(
            columns: [
                new ReportColumn('job', 'Job'),
                new ReportColumn('income', 'Income', 'money', 'right'),
                new ReportColumn('cost', 'Cost', 'money', 'right'),
                new ReportColumn('profit', 'Profit', 'money', 'right'),
                new ReportColumn('margin', 'Margin', 'percent', 'right'),
            ],
            rows: $rows,
            totals: ['profit' => $totals['profit']->toDecimal()],
            chart: $series === [] ? [] : ['Profit' => $series],
            notes: [
                self::basisNote($request->basis),
                'Only lines that name a job are counted: an invoice\'s lines carry the job it bills, and a cost the job chosen for it. Income and costs with no job are on the Profit and Loss.',
            ],
            figures: [
                ['label' => 'Income', 'value' => $totals['income']->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Cost', 'value' => $totals['cost']->toDecimal(), 'tone' => 'grey'],
                ['label' => 'Profit', 'value' => $totals['profit']->toDecimal(), 'tone' => $totals['profit']->isNegative() ? 'red' : 'teal'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'diverging', 'horizontal' => true],
        );
    }

    /**
     * A window's movement on accounts of the types given, by job, on
     * the side a reader expects; a line with no job is left out.
     *
     * @param  list<string> $types
     * @return array<int, Money>
     */
    private function byJob(Sums $sums, ReportRequest $request, array $types, bool $creditSide): array
    {
        $out = [];
        foreach ($sums->movement($request->from, $request->to, ['job'], ['types' => $types]) as $row) {
            $job = (int) $row['job'];
            if ($job <= 0) {
                continue;
            }
            $figure    = $creditSide ? $row['net']->negate() : $row['net'];
            $out[$job] = isset($out[$job]) ? $out[$job]->plus($figure) : $figure;
        }

        return $out;
    }

    /**
     * @param  array{income: Money, cost: Money, profit: Money} $figures
     * @return array<string, ?string>
     */
    private static function cells(string $label, array $figures): array
    {
        $earned = $figures['income'];

        return [
            'job'    => $label,
            'income' => $earned->toDecimal(),
            'cost'   => $figures['cost']->toDecimal(),
            'profit' => $figures['profit']->toDecimal(),
            'margin' => $earned->isZero() || $earned->isNegative() ? null : ReportChange::percent($figures['profit'], $earned),
        ];
    }
}

<?php
// src/Reports/JobProfitabilityReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\JobCosts;
use TSSG\Works\Crm\Model\AbstractJob;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Reports\ReportChange;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\Money;

/**
 * Job Profitability (the Books repo's modules/reports.md 10): what
 * each job was invoiced over a period against what it cost, the most
 * profitable first. Invoiced is InvoiceRepository::jobTotals(), the
 * invoices that bill the job by the rule a billing snapshot resolves
 * a job with, before tax.
 *
 * The cost has two sources and the note says which is shown. Where
 * Books keeps the books and the reader holds its grant, it is what
 * was posted against the job in the period, asked through core's
 * JobCosts contract, never a Books class: a job with a cost and no
 * invoice in the period is then listed too. Otherwise it is the
 * Actual cost typed on the job, which has no date, so it is shown
 * for the jobs invoiced in the period.
 *
 * The answer turns on who reads it, so this report is not cached.
 */
final class JobProfitabilityReport extends CrmReport
{
    public static function key(): string
    {
        return 'crm_job_profitability';
    }

    public static function title(): string
    {
        return 'Job Profitability';
    }

    public static function icon(): string
    {
        return 'job';
    }

    public static function description(): string
    {
        return 'What each job was invoiced against what it cost.';
    }

    public static function group(): string
    {
        return self::GROUP_PIPELINE;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function chart(): ?string
    {
        return 'bars';
    }

    public static function aiRows(): int
    {
        return 50;
    }

    protected static function reads(): array
    {
        return [];
    }

    /** The cost shown depends on whether the reader may read the books, and no cache entry may carry it across. */
    public static function dataVersion(): string
    {
        return '';
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $zero     = self::zero($request);
        $jobs     = new ProjectRepository();
        $invoiced = (new InvoiceRepository())->jobTotals($request->from, $request->to);

        $books  = Apps::provider(JobCosts::class);
        $posted = $books instanceof JobCosts ? $books->costsByJob($jobs->finishedIds(), $request->from, $request->to) : null;

        $ids    = array_keys($invoiced + ($posted ?? []));
        $models = [];
        foreach ($jobs->findByIds($ids) as $job) {
            if ($job instanceof AbstractJob) {
                $models[(int) $job->id] = $job;
            }
        }

        $lines = [];
        foreach ($ids as $id) {
            $job    = $models[$id] ?? null;
            $earned = self::money($invoiced[$id]['invoiced'] ?? '0', $request);
            $cost   = match (true) {
                $posted !== null                                               => $posted[$id] ?? $zero,
                $job instanceof AbstractJob && $job->actual_cost !== null       => self::money((string) $job->actual_cost, $request),
                default                                                        => null,
            };

            $lines[$id] = [
                'name'   => $job instanceof AbstractJob ? trim(($job->reference_number ?? '') . ' ' . $job->displayTitle()) . ($job->isDeleted() ? ' (in the trash)' : '') : 'Job ' . $id,
                'url'    => $job instanceof AbstractJob && !$job->isDeleted() ? $job->adminEditUrl() : '',
                'earned' => $earned,
                'cost'   => $cost,
                'profit' => $cost === null ? null : $earned->minus($cost),
            ];
        }

        // The most profitable first, a job with no cost on file after those; a name settles a tie.
        uasort($lines, static function (array $a, array $b): int {
            if (($a['profit'] === null) !== ($b['profit'] === null)) {
                return $a['profit'] === null ? 1 : -1;
            }
            $byProfit = ($b['profit'] ?? $b['earned'])->minor() <=> ($a['profit'] ?? $a['earned'])->minor();

            return $byProfit !== 0 ? $byProfit : strnatcasecmp($a['name'], $b['name']);
        });

        $rows   = [];
        $totals = ['earned' => $zero, 'cost' => $zero, 'profit' => $zero];
        $series = [];
        $blank  = 0;

        foreach ($lines as $line) {
            $row = new ReportRow('detail', [
                'job'      => $line['name'],
                'invoiced' => $line['earned']->toDecimal(),
                'cost'     => $line['cost']?->toDecimal(),
                'profit'   => $line['profit']?->toDecimal(),
                'margin'   => $line['profit'] === null ? null : self::margin($line['profit'], $line['earned']),
            ], $line['url']);

            $totals['earned'] = $totals['earned']->plus($line['earned']);
            if ($line['profit'] === null) {
                $blank++;
            } else {
                $totals['cost']   = $totals['cost']->plus($line['cost']);
                $totals['profit'] = $totals['profit']->plus($line['profit']);
                if ($line['profit']->isNegative()) {
                    $row->tones['profit'] = ReportRow::TONE_BAD;
                }
                if (count($series) < self::CHART_NAMES) {
                    $series[self::distinct($series, $line['name'])] = $line['profit']->toDecimal();
                }
            }
            $rows[] = $row;
        }

        if ($rows !== []) {
            // Profit is over the jobs that have a cost, so the margin is worked on their invoiced figure.
            $rows[] = new ReportRow('total', [
                'job'      => 'Total',
                'invoiced' => $totals['earned']->toDecimal(),
                'cost'     => $totals['cost']->toDecimal(),
                'profit'   => $totals['profit']->toDecimal(),
                'margin'   => $blank === 0 ? self::margin($totals['profit'], $totals['earned']) : null,
            ]);
        }

        $notes = ['Invoiced is before tax, for the invoices issued in the period that bill the job: a service\'s own invoices, and the invoices made from the proposal a project came from.'];
        if ($posted !== null) {
            $notes[] = 'Cost is what Books posted against each job in the period: the expenses, bills and trips that name it. A refund or a credit given later is on Books\' Profit by Job, not here.';
        } else {
            $notes[] = 'Cost is the Actual cost typed on each job, whenever it was spent. With Books, a reader who holds its grant sees what was posted against the job in the period.';
            if ($blank > 0) {
                $notes[] = $blank . ($blank === 1 ? ' job has' : ' jobs have') . ' no Actual cost on file, so no profit is shown for ' . ($blank === 1 ? 'it' : 'them') . ' and the total has no margin.';
            }
        }

        return new ReportResult(
            columns: [
                new ReportColumn('job', 'Job'),
                new ReportColumn('invoiced', 'Invoiced', 'money', 'right'),
                new ReportColumn('cost', 'Cost', 'money', 'right'),
                new ReportColumn('profit', 'Profit', 'money', 'right'),
                new ReportColumn('margin', 'Margin', 'percent', 'right'),
            ],
            rows: $rows,
            totals: ['invoiced' => $totals['earned']->toDecimal(), 'cost' => $totals['cost']->toDecimal(), 'profit' => $totals['profit']->toDecimal()],
            chart: $series === [] ? [] : ['Profit' => $series],
            notes: $notes,
            figures: [
                ['label' => 'Invoiced', 'value' => $totals['earned']->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Cost', 'value' => $totals['cost']->toDecimal(), 'tone' => 'grey'],
                ['label' => 'Profit', 'value' => $totals['profit']->toDecimal(), 'tone' => $totals['profit']->isNegative() ? 'red' : 'teal'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'diverging', 'horizontal' => true],
        );
    }

    /** Profit over what was invoiced, to one decimal; null where nothing was invoiced. */
    private static function margin(Money $profit, Money $earned): ?string
    {
        return $earned->isZero() || $earned->isNegative() ? null : ReportChange::percent($profit, $earned);
    }
}

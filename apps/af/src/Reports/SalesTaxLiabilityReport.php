<?php
// src/Reports/SalesTaxLiabilityReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * Sales Tax Liability (modules/reports.md 10): a calendar year of
 * sales tax, an agency a block, a filing period a row with the parts
 * of the rate beneath it. On accrual every figure of a period is
 * PeriodFigures', which the period's own page reads, so the sheet
 * and the page cannot disagree: total sales, each part's taxable
 * sales, collected, adjustments, what earlier periods carried, the
 * net due, what was paid and what is still to pay. On a cash basis it
 * is the tax lines of the cash view by part and period, which is the
 * tax in the payments received.
 *
 * The report opens on accrual whatever the business reads its
 * statements on, because a filing period counts tax as invoiced
 * (modules/taxes.md 2). The year is the calendar year a period ends
 * in, as the Sales tax tab's own year filter reads it. A period row
 * opens the period's page. The chart is a stack a period, a series
 * an agency, so two agencies on different calendars share one axis.
 */
final class SalesTaxLiabilityReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_tax_liability';
    }

    public static function title(): string
    {
        return 'Sales Tax Liability';
    }

    public static function icon(): string
    {
        return 'taxes';
    }

    public static function description(): string
    {
        return 'A year of sales tax by agency and filing period: collected, due, paid and still to pay.';
    }

    public static function group(): string
    {
        return self::GROUP_TAXES;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function period(): string
    {
        return AbstractReport::PERIOD_YEAR;
    }

    public static function bases(): array
    {
        return self::bothBases();
    }

    /** Accrual, whatever the setting says: a filing period counts tax as invoiced. */
    public static function defaultBasis(): string
    {
        return self::BASIS_ACCRUAL;
    }

    /** A filing period is a calendar month, quarter or year, whatever month the books' own year starts in. */
    public static function fiscalYearStartMonth(): int
    {
        return 1;
    }

    public static function chart(): ?string
    {
        return 'stacked';
    }

    public static function aiRows(): int
    {
        return 100;
    }

    /** Filing a period freezes its figures and moves its state with no journal entry. */
    public static function dataVersion(): string
    {
        return '';
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $blocks = [];
        foreach ((new TaxPeriodRepository())->findEndingBetween($request->from, $request->to) as $period) {
            $blocks[(int) $period->agency_id][] = $period;
        }

        // An agency a block, by name; an agency's periods stay in date order.
        $names = [];
        foreach ($blocks as $agencyId => $periods) {
            $names[$agencyId] = $periods[0]->agencyName();
        }
        uasort($names, 'strnatcasecmp');

        return $request->basis === self::BASIS_CASH
            ? $this->cash($request, $blocks, $names)
            : $this->accrual($request, $blocks, $names);
    }

    // -- Accrual: the periods as they file

    /**
     * @param array<int, list<TaxPeriod>> $blocks
     * @param array<int, string>          $names
     */
    private function accrual(ReportRequest $request, array $blocks, array $names): ReportResult
    {
        $zero   = self::zero($request);
        $rows   = [];
        $points = [];
        $all    = ['collected' => $zero, 'adjustments' => $zero, 'paid' => $zero, 'balance' => $zero];
        $live   = false;
        $credit = false;

        foreach ($names as $agencyId => $name) {
            $rows[] = new ReportRow('header', ['period' => $name !== '' ? $name : 'Agency ' . $agencyId]);
            $sum    = ['total_sales' => $zero, 'collected' => $zero, 'adjustments' => $zero, 'paid' => $zero, 'balance' => $zero];

            foreach ($blocks[$agencyId] as $period) {
                $figures = PeriodFigures::shown($period);
                $net     = $figures->netDue();
                $paid    = $period->isPaid() ? $period->paid() : $zero;
                $balance = $period->isPaid() ? $zero : $figures->due();
                $live    = $live || !$figures->frozen;
                $credit  = $credit || $net->isNegative();

                $row = new ReportRow('detail', [
                    'period'      => $period->label(),
                    'state'       => $period->stateLabel(),
                    'total_sales' => $figures->totalSales->toDecimal(),
                    'collected'   => $figures->collected->toDecimal(),
                    'adjustments' => $figures->adjustments->toDecimal(),
                    'carried'     => $figures->carried->isZero() ? null : $figures->carried->toDecimal(),
                    'net_due'     => $net->toDecimal(),
                    'paid'        => $period->isPaid() ? $paid->toDecimal() : null,
                    'balance'     => $balance->toDecimal(),
                ], $period->adminEditUrl());

                if ($period->isOverdue()) {
                    $row->tones['state'] = ReportRow::TONE_BAD;
                }
                $rows[] = $row;

                foreach ($figures->parts as $part) {
                    $rows[] = new ReportRow('detail', [
                        'period'      => $part['name'] . ' ' . Percent::label($part['percent']),
                        'taxable'     => $part['taxable']->toDecimal(),
                        'collected'   => $part['collected']->toDecimal(),
                        'adjustments' => $part['adjustments']->toDecimal(),
                    ], '', 1);
                }

                $sum['total_sales'] = $sum['total_sales']->plus($figures->totalSales);
                $sum['collected']   = $sum['collected']->plus($figures->collected);
                $sum['adjustments'] = $sum['adjustments']->plus($figures->adjustments);
                $sum['paid']        = $sum['paid']->plus($paid);
                $sum['balance']     = $sum['balance']->plus($balance);

                $points[] = [$name, $period, $net];
            }

            $rows[] = new ReportRow('subtotal', ['period' => 'Total, ' . $name] + array_map(static fn(Money $figure): string => $figure->toDecimal(), $sum));

            foreach (array_keys($all) as $key) {
                $all[$key] = $all[$key]->plus($sum[$key]);
            }
        }

        if (count($names) > 1) {
            $rows[] = new ReportRow('total', ['period' => 'Total'] + array_map(static fn(Money $figure): string => $figure->toDecimal(), $all));
        }

        $notes = [self::basisNote(self::BASIS_ACCRUAL) . ' A filing period counts tax as invoiced, so this is what each return files at.'];
        if ($rows === []) {
            $notes[] = 'No filing period ends in ' . $request->year . '.';
        } else {
            $notes[] = 'Net due is collected less adjustments, with what earlier periods carried forward. The two are not totalled: what one period carries, the next takes up.';
        }
        if ($live) {
            $notes[] = 'A period not yet filed reads the journal as it stands; a filed period reads the figures it was filed at.';
        }
        if ($credit) {
            $notes[] = 'A net due below zero is a credit the agency owes. The period files at nothing and the next one carries it.';
        }
        $notes = array_merge($notes, self::looseNote($request));

        return new ReportResult(
            columns: [
                new ReportColumn('period', 'Period'),
                new ReportColumn('state', 'Status'),
                new ReportColumn('total_sales', 'Total sales', 'money', 'right'),
                new ReportColumn('taxable', 'Taxable sales', 'money', 'right'),
                new ReportColumn('collected', 'Collected', 'money', 'right'),
                new ReportColumn('adjustments', 'Adjustments', 'money', 'right'),
                new ReportColumn('carried', 'Carried forward', 'money', 'right'),
                new ReportColumn('net_due', 'Net due', 'money', 'right'),
                new ReportColumn('paid', 'Paid', 'money', 'right'),
                new ReportColumn('balance', 'Balance', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['collected' => $all['collected']->toDecimal(), 'paid' => $all['paid']->toDecimal(), 'balance' => $all['balance']->toDecimal()],
            chart: self::stack($points),
            notes: $notes,
            figures: [
                ['label' => 'Collected', 'value' => $all['collected']->toDecimal(), 'tone' => 'gold'],
                ['label' => 'Paid', 'value' => $all['paid']->toDecimal(), 'tone' => 'teal'],
                ['label' => 'Still to pay', 'value' => $all['balance']->toDecimal(), 'tone' => $all['balance']->isZero() ? 'grey' : 'red'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'categorical'],
        );
    }

    // -- Cash: the tax in the payments received

    /**
     * @param array<int, list<TaxPeriod>> $blocks
     * @param array<int, string>          $names
     */
    private function cash(ReportRequest $request, array $blocks, array $names): ReportResult
    {
        $zero  = self::zero($request);
        $sums   = new CashBasis();
        $rows   = [];
        $points = [];
        $all    = $zero;
        $parts  = [];

        foreach ($names as $agencyId => $name) {
            $rows[]  = new ReportRow('header', ['period' => $name !== '' ? $name : 'Agency ' . $agencyId]);
            $agency  = $blocks[$agencyId][0]->agency();
            $account = $agency instanceof TaxAgency ? (int) ($agency->liability_account_id ?? 0) : 0;
            $sum     = $zero;

            foreach ($blocks[$agencyId] as $period) {
                $byPart = [];
                if ($account > 0) {
                    foreach ($sums->movement((string) $period->period_start, (string) $period->period_end, ['tax_part'], ['account' => $account]) as $line) {
                        $partId = (int) $line['tax_part'];
                        if ($partId > 0) {
                            // Credits add to what was collected.
                            $byPart[$partId] = ($byPart[$partId] ?? $zero)->minus($line['net']);
                        }
                    }
                }

                $collected = $zero;
                foreach ($byPart as $figure) {
                    $collected = $collected->plus($figure);
                }

                $rows[] = new ReportRow('detail', ['period' => $period->label(), 'collected' => $collected->toDecimal()], $period->adminEditUrl());
                foreach ($byPart as $partId => $figure) {
                    $parts[$partId] ??= TaxRateComponent::find($partId);
                    $rows[]           = new ReportRow('detail', [
                        'period'    => $parts[$partId] instanceof TaxRateComponent ? $parts[$partId]->label() : 'Part ' . $partId,
                        'collected' => $figure->toDecimal(),
                    ], '', 1);
                }

                $sum      = $sum->plus($collected);
                $points[] = [$name, $period, $collected];
            }

            $rows[] = new ReportRow('subtotal', ['period' => 'Total, ' . $name, 'collected' => $sum->toDecimal()]);
            $all    = $all->plus($sum);
        }

        if (count($names) > 1) {
            $rows[] = new ReportRow('total', ['period' => 'Total', 'collected' => $all->toDecimal()]);
        }

        $notes = ['Cash basis: the tax in the payments received in each period, by the part of the rate it was charged under.'];
        if ($rows === []) {
            $notes[] = 'No filing period ends in ' . $request->year . '.';
        } else {
            $notes[] = 'A filing period counts tax as invoiced. What each return files at, what was paid and what is still to pay are on the accrual view.';
        }

        return new ReportResult(
            columns: [
                new ReportColumn('period', 'Period'),
                new ReportColumn('collected', 'Collected', 'money', 'right'),
            ],
            rows: $rows,
            totals: ['collected' => $all->toDecimal()],
            chart: self::stack($points),
            notes: array_merge($notes, self::looseNote($request)),
            figures: [
                ['label' => 'Collected', 'value' => $all->toDecimal(), 'tone' => 'gold'],
            ],
            chartOptions: ['type' => 'money', 'palette' => 'categorical'],
        );
    }

    // -- Shared

    /**
     * A stack a period, a series an agency. Periods that end in the
     * same month share a stack: it is named for the period where they
     * all agree on it ("October 2026"), and for the month where a
     * monthly and a quarterly agency meet. A year with nothing but
     * zeros has no chart.
     *
     * @param  list<array{0: string, 1: TaxPeriod, 2: Money}> $points agency name, period, figure
     * @return array<string, array<string, string>>
     */
    private static function stack(array $points): array
    {
        $labels = [];
        $any    = false;
        foreach ($points as [, $period, $figure]) {
            $labels[substr((string) $period->period_end, 0, 7)][$period->label()] = true;
            $any = $any || !$figure->isZero();
        }
        if (!$any) {
            return [];
        }
        ksort($labels);

        $words = [];
        foreach ($labels as $month => $named) {
            $words[$month] = count($named) === 1 ? (string) array_key_first($named) : FormatUtils::date($month . '-01', 'M Y');
        }

        $series = [];
        foreach ($points as [$name, $period, $figure]) {
            $series[$name] ??= array_fill_keys(array_values($words), '0.00');
            $series[$name][$words[substr((string) $period->period_end, 0, 7)]] = $figure->toDecimal();
        }

        return $series;
    }

    /**
     * What the report says while tax sits on Sales Tax Payable itself,
     * under no agency: it is owed, and no block above holds it.
     *
     * @return list<string>
     */
    private static function looseNote(ReportRequest $request): array
    {
        $loose = (new TaxService())->looseTax();
        if ($loose->isZero()) {
            return [];
        }

        $amount = FormatUtils::currency(($loose->isNegative() ? $loose->negate() : $loose)->toDecimal(), $request->currency);

        return [($loose->isNegative() ? 'A tax credit of ' . $amount : $amount . ' of tax')
            . ' is assigned to no agency and is in no block above. It is on Taxes, Sales tax, under Not assigned.'];
    }
}

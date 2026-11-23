<?php
// src/Reports/CrmReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\CrmApp;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The base the CRM's reports stand on (the Books repo's
 * modules/reports.md 10). A CRM report reads CRM tables through CRM
 * repositories and nothing else: it stands with Books absent, and
 * where Books can add a figure (a job's posted cost) it is asked
 * through a contract of core's, never by name.
 *
 * A report says which repositories it reads, and its dataset is
 * cached until one of their tables changes: dataVersion() is their
 * change stamps, the row count and the latest updated_at of each.
 * The rest here is the small arithmetic they share, done in
 * Money so a column's total is its rows summed to the cent.
 */
abstract class CrmReport extends AbstractReport
{
    public const GROUP_SALES    = 'Sales';
    public const GROUP_PIPELINE = 'Pipeline';

    /** How many names a bars chart draws before the rest fold into Other. */
    protected const CHART_NAMES = 10;

    public static function app(): string
    {
        return CrmApp::SLUG;
    }

    /**
     * The repositories whose tables the report reads; a change to
     * any of them turns its cache over.
     *
     * @return list<class-string<AbstractRepository>>
     */
    abstract protected static function reads(): array;

    public static function dataVersion(): string
    {
        $stamps = [];
        foreach (static::reads() as $repository) {
            $stamps[] = (new $repository())->changeStamp();
        }

        return implode('.', $stamps);
    }

    // -- Figures

    protected static function money(string $decimal, ReportRequest $request): Money
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $request->currency);
    }

    protected static function zero(ReportRequest $request): Money
    {
        return Money::ofMinor(0, $request->currency);
    }

    // -- Charts

    /**
     * A name as a chart may key a bar by it: two clients of one name
     * are two bars, the second told apart by its count.
     *
     * @param array<string, string> $series the bars so far
     */
    protected static function distinct(array $series, string $name): string
    {
        $label = $name;
        for ($n = 2; isset($series[$label]); $n++) {
            $label = $name . ' (' . $n . ')';
        }

        return $label;
    }

    // -- Months

    /** @return list<string> every month of a window as Y-m, the oldest first */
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

    /** 'Nov 2026' for 2026-11. */
    protected static function monthLabel(string $month): string
    {
        return FormatUtils::date($month . '-01', 'M Y');
    }

    /** The first and last day of a month, held inside a window. @return array{0: string, 1: string} */
    protected static function monthWithin(string $month, string $from, string $to): array
    {
        $first = $month . '-01';
        $last  = (new \DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');

        return [max($first, $from), min($last, $to)];
    }
}

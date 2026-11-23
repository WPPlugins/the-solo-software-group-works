<?php
// src/Tax/PeriodBuilder.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Utils\Log;

/**
 * The filing periods of an agency (modules/taxes.md 3). A period's
 * bounds follow the agency's cadence on the calendar, never the
 * fiscal year: a month, a calendar quarter, a calendar year. due_on
 * is the agency's due day in the month after the period ends, the
 * month's last day when it is shorter; a weekend or holiday is the
 * agency's own rule and is not computed. Periods exist from the one
 * containing the later of the Books start date and the agency's
 * earliest part, through today's; an agency with no part has none.
 * The rows converge the way the calendar's do: declared periods
 * against the rows present, writing only the difference, so a second
 * run changes nothing and a cadence change rebuilds the periods not
 * yet filed from the day after the last filed one.
 */
final class PeriodBuilder
{
    private TaxPeriodRepository $periods;

    public function __construct()
    {
        $this->periods = new TaxPeriodRepository();
    }

    /** Rows from the agency's first period through the one containing $through; nothing for an agency without a part. */
    public function ensure(TaxAgency $agency, string $through): void
    {
        $this->converge($agency, $through);
    }

    /**
     * ensure() for every live agency. A deadline, the daily task's,
     * stops between two agencies once it has passed and answers false:
     * the rest wait for the next run, or for the Sales tax tab, which
     * asks without one.
     */
    public function ensureAll(?string $through = null, ?float $deadline = null): bool
    {
        $through ??= current_time('Y-m-d');

        foreach ((new TaxAgencyRepository())->findLive() as $agency) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                return false;
            }

            $this->ensure($agency, $through);
        }

        return true;
    }

    /** After a cadence or due day change: the unfiled rows rebuilt from the day after the last filed one. */
    public function rebuildOpen(TaxAgency $agency): void
    {
        $this->converge($agency, current_time('Y-m-d'));
    }

    // -- The calendar

    /**
     * The calendar month, quarter or year a date falls in.
     *
     * @return array{0: string, 1: string} the first and the last day
     */
    public static function bounds(string $cadence, string $date): array
    {
        $day   = new \DateTimeImmutable($date);
        $year  = (int) $day->format('Y');
        $month = (int) $day->format('n');

        [$first, $months] = match ($cadence) {
            TaxAgency::CADENCE_MONTHLY  => [$month, 1],
            TaxAgency::CADENCE_ANNUALLY => [1, 12],
            default                     => [intdiv($month - 1, 3) * 3 + 1, 3],
        };

        $start = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $first));
        $end   = $start->modify('+' . $months . ' months -1 day');

        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /** The due day in the month after the period ends, the month's last day when it is shorter. */
    public static function dueOn(string $periodEnd, int $dueDay): string
    {
        $next = (new \DateTimeImmutable($periodEnd))->modify('first day of next month');
        $day  = min(max(1, $dueDay), (int) $next->format('t'));

        return $next->format('Y-m-') . sprintf('%02d', $day);
    }

    // -- Convergence

    /**
     * The periods the agency should have through a day, against the
     * open rows it has: a row whose first day is wanted takes the
     * wanted last day and due date, a wanted period with no row is
     * inserted, and an open row through that day that is no longer
     * wanted is removed. A filed row is never touched: the wanted
     * periods begin the day after the last filed one, which may fall
     * inside a calendar period after a cadence change, and with
     * nothing filed at the calendar period holding the anchor.
     */
    private function converge(TaxAgency $agency, string $through): void
    {
        if (!$agency->id) {
            return;
        }

        $anchor = $this->anchor($agency);
        if ($anchor === null) {
            return;
        }

        $cadence = (string) $agency->cadence;
        $filed   = $this->periods->latestFiled((int) $agency->id);
        $cursor  = $filed instanceof TaxPeriod
            ? self::dayAfter((string) $filed->period_end)
            : self::bounds($cadence, $anchor)[0];

        $wanted = [];
        while ($cursor <= $through) {
            $end             = self::bounds($cadence, $cursor)[1];
            $wanted[$cursor] = [$end, self::dueOn($end, $agency->dueDay())];
            $cursor          = self::dayAfter($end);
        }

        $open = [];
        foreach ($this->periods->findOpenByAgency((int) $agency->id) as $row) {
            $open[(string) $row->period_start] = $row;
        }

        // The rows no longer wanted go first, so a rebuilt period never
        // meets the one it replaces on the agency and start index. The
        // model's delete takes the row's files, its queued reminder and
        // its calendar entry with it.
        foreach ($open as $start => $row) {
            if (!isset($wanted[$start]) && $start <= $through) {
                $row->forceDelete();
                unset($open[$start]);
            }
        }

        foreach ($wanted as $start => [$end, $due]) {
            $row = $open[$start] ?? null;

            if ($row instanceof TaxPeriod) {
                if ((string) $row->period_end !== $end || (string) $row->due_on !== $due) {
                    $row->period_end = $end;
                    $row->due_on     = $due;
                    $row->save();
                }
                continue;
            }

            $period               = new TaxPeriod();
            $period->agency_id    = (int) $agency->id;
            $period->period_start = $start;
            $period->period_end   = $end;
            $period->due_on       = $due;
            $period->status       = TaxPeriod::STATUS_OPEN;

            if (!$period->save()) {
                Log::debug('[af] tax period ' . $start . ' of agency ' . (int) $agency->id . ' could not be written');
            }
        }
    }

    /** The day an agency's periods begin from: the later of the Books start date and its earliest part; null without a part. */
    private function anchor(TaxAgency $agency): ?string
    {
        $earliest = (new TaxRateComponentRepository())->earliestFromForAgency((int) $agency->id);
        if ($earliest === null) {
            return null;
        }

        $start = (new PeriodService())->booksStartDate();

        return $start !== null && $start > $earliest ? $start : $earliest;
    }

    private static function dayAfter(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    }
}

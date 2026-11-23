<?php
// src/Tasks/RefreshTaxes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Tax\PeriodBuilder;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Service\CalendarReconciler;
use TSSG\Works\Service\ScheduleReconciler;
use TSSG\Works\Tasks\AbstractTask;

/**
 * The daily run that keeps what the Taxes module dates true without
 * a visit to the Taxes page (modules/taxes.md 6 and 8), inside its
 * own five-second budget:
 *
 *   - each live agency's periods through today
 *     (PeriodBuilder::ensureAll()), so the month that began overnight
 *     has its period, and with it a calendar row and a reminder;
 *   - each rate's percentage as of today
 *     (TaxService::refreshPercents()), which writes the Billing
 *     percentage on the day a scheduled change starts;
 *   - the calendar rows of the periods, paid or not, and the
 *     reminders of those not yet paid, converged on what each
 *     declares, the latest due first and at most CONVERGE_LIMIT a
 *     run. That is how a change to the Reminder setting reaches a
 *     reminder already queued, how a period made before the calendar
 *     kind existed gets its row, and how a row that drifted is put
 *     right.
 *
 * A step the budget leaves undone waits for tomorrow's run; the
 * Sales tax tab ensures the periods itself on every visit. Free:
 * AfApp::taskFeatures() maps nothing to it.
 */
class RefreshTaxes extends AbstractTask
{
    private const BUDGET_SECONDS = 5.0;

    /** The periods one run converges, the latest due first: more than thirty years of one agency's months. */
    private const CONVERGE_LIMIT = 400;

    protected static function hook(): string
    {
        return 'tssg_af_refresh_taxes';
    }

    protected static function handle(): void
    {
        if (!BooksSetup::isLive()) {
            static::log('Books setup is not finished; nothing refreshed');

            return;
        }

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        $today    = current_time('Y-m-d');

        if (!(new PeriodBuilder())->ensureAll($today, $deadline)) {
            static::log('the budget ran out while the periods were ensured; the rest waits for the next run');

            return;
        }

        (new TaxService())->refreshPercents();

        if (microtime(true) >= $deadline) {
            static::log('the budget ran out before the calendar rows and reminders were converged');

            return;
        }

        $loadedAt = current_time('mysql');
        $periods  = (new TaxPeriodRepository())->findLatestDue(self::CONVERGE_LIMIT);
        if ($periods === []) {
            return;
        }

        $rows = CalendarReconciler::reconcileMany($periods, $loadedAt);

        // Only a period not paid and not past due can want a reminder,
        // and a queued row is dropped at the save that pays its period,
        // so the rest are left alone.
        ScheduleReconciler::reconcileMany(array_values(array_filter(
            $periods,
            static fn(TaxPeriod $period): bool => !$period->isPaid() && (string) $period->due_on >= $today
        )));

        if ($rows > 0) {
            static::log('converged the calendar rows of ' . $rows . ' filing period' . ($rows === 1 ? '' : 's'));
        }
    }
}

<?php
// src/Reports/ReportRunner.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use WP_Error;

/**
 * The one way a dataset is reached: the page, a widget, a download
 * and a tool all run a report here, so every check is made once and
 * none can be forgotten (REPORTS.md, One door).
 *
 * In order: the report exists and is available(); the person holds
 * the grant of its app, which the page cannot leave to
 * refuseWithoutApp() because a core page has no owner; they hold its
 * tier; the license carries its feature when it names one. Then the
 * request is read, the cache is asked, and only then dataset(). A
 * cached dataset is read after the same checks, and no dataset
 * varies by who asks, since no report is row-scoped, so an entry
 * cannot carry a figure across tiers.
 */
final class ReportRunner
{
    public const ERROR_MISSING = 'tssg_report_missing';
    public const ERROR_REFUSED = 'tssg_report_refused';

    /**
     * @param array<string, mixed> $query the report's arguments, already sanitized by whoever read them
     * @param ?int                 $userId the person asking; the signed-in one when null
     */
    public static function run(string $key, array $query, ?int $userId = null): ReportRun|WP_Error
    {
        $error = self::check($key, $userId);
        if ($error !== null) {
            return $error;
        }

        $class   = (string) Reports::find($key);
        $report  = new $class();
        $request = ReportRequest::fromQuery($report, $query);
        $version = $class::dataVersion();
        $entry   = $version === '' ? '' : $key . '|' . $request->cacheKey() . '|' . $version;

        $result = $entry !== '' ? ReportCache::get($entry) : null;
        if ($result === null) {
            $result = $report->dataset($request);
            if ($entry !== '') {
                ReportCache::put($entry, $result);
            }
        }

        // What the report owes its reader today leads the notes and
        // is never cached; the copy leaves the cached result as built.
        $standing = $class::standingNotes();
        if ($standing !== []) {
            $result        = clone $result;
            $result->notes = array_merge($standing, $result->notes);
        }

        return new ReportRun($class, $request, $result, $entry);
    }

    /**
     * The checks alone, with no dataset built: null when the person
     * may open the report, else the error run() would answer. The
     * page asks on admin_init, so a refusal is a real 403 sent before
     * the admin header.
     */
    public static function check(string $key, ?int $userId = null): ?WP_Error
    {
        $class = Reports::find($key);

        if ($class === null || !$class::available()) {
            return new WP_Error(self::ERROR_MISSING, 'That report does not exist.', ['status' => 404]);
        }

        $refusal = self::refusal($class, $userId);

        return $refusal === null ? null : new WP_Error(self::ERROR_REFUSED, $refusal, ['status' => 403]);
    }

    /**
     * Whether a person may open a report: what the index, a widget
     * and the tools list by, with the same checks run() makes.
     *
     * @param class-string<AbstractReport> $class
     */
    public static function allows(string $class, ?int $userId = null): bool
    {
        return $class::available() && self::refusal($class, $userId) === null;
    }

    /**
     * Why a person may not open a report, or null when they may.
     *
     * @param class-string<AbstractReport> $class
     */
    private static function refusal(string $class, ?int $userId): ?string
    {
        $app = $class::app();
        if ($app !== '' && !Access::hasApp($app, $userId)) {
            return 'This report belongs to an app you do not have access to.';
        }

        $capability = $class::capability();
        if (!($userId === null ? Access::can($capability) : user_can($userId, $capability))) {
            return 'You do not have permission to open this report.';
        }

        $feature = $class::licenseFeature();
        if ($feature !== '' && !Access::available($feature)) {
            return 'This report is not part of this site\'s plan.';
        }

        return null;
    }
}

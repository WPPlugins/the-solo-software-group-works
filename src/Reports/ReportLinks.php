<?php
// src/Reports/ReportLinks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * The reports a page leads to (REPORTS.md, Pages that lead to a
 * report): a tax tab to its liability report, an account's page to
 * its ledger. A page's controller names the reports and their
 * arguments; what comes back is the links the person may follow,
 * each built by Reports::url() and each dropped where ReportRunner
 * would refuse them or the build leaves the report out, so a page
 * never offers a door that answers 403.
 *
 * admin.partials.report-links draws the answer as one line.
 */
final class ReportLinks
{
    /**
     * @param  list<array{0: string, 1: class-string<AbstractReport>, 2?: array<string, string|int>}> $links label, report, arguments
     * @return list<array{label: string, url: string}>
     */
    public static function for(array $links): array
    {
        $out = [];
        foreach ($links as $link) {
            $url = self::url($link[1], $link[2] ?? []);
            if ($url !== '') {
                $out[] = ['label' => $link[0], 'url' => $url];
            }
        }

        return $out;
    }

    /**
     * One report's address for the person asking, or '' where they
     * may not open it.
     *
     * @param class-string<AbstractReport> $class
     * @param array<string, string|int>    $arguments
     */
    public static function url(string $class, array $arguments = []): string
    {
        return class_exists($class) && ReportRunner::allows($class)
            ? Reports::url($class::key(), array_map('strval', $arguments))
            : '';
    }
}

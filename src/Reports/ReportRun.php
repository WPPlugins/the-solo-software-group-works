<?php
// src/Reports/ReportRun.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

/**
 * One report as ReportRunner answered it: the class that was run,
 * the request as resolved, and its dataset. What the page, a
 * widget, a download and a tool each draw from.
 *
 * entry is the key the dataset is cached under, '' for a report
 * that is not cached. Only a run that passed the runner's checks
 * carries one, which is what lets a note about the view be kept
 * beside its dataset (ReportCache::note()).
 */
final class ReportRun
{
    /** @param class-string<AbstractReport> $class */
    public function __construct(
        public string $class,
        public ReportRequest $request,
        public ReportResult $result,
        public string $entry = '',
    ) {
    }

    /** This view's own address, with its arguments. */
    public function url(array $extra = []): string
    {
        return Reports::url($this->class::key(), $extra + $this->request->query());
    }
}

<?php
// src/Reports/AbstractReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;

/**
 * One report: it declares its parameters and builds a dataset, and
 * the core Reports page draws it as a table, a chart, a CSV and a
 * printable sheet (REPORTS.md). The shape is InvoiceExportPreset
 * raised one level: a preset describes a flat CSV, a report a table
 * with structure. A report owns no SQL and reads no request input;
 * dataset() calls its app's repositories and ReportRequest is the
 * one reader. Apps list their reports through AbstractApp::reports().
 *
 * Nothing reaches dataset() but ReportRunner, which checks the
 * report's app grant, tier and license feature first, so a report
 * never checks who is asking.
 */
abstract class AbstractReport
{
    public const PERIOD_RANGE = 'range';
    public const PERIOD_AS_OF = 'as_of';
    public const PERIOD_YEAR  = 'year';
    public const PERIOD_NONE  = 'none';

    /** 'af_profit_loss', 'crm_client_sales': the app's code prefix and an underscore. */
    abstract public static function key(): string;

    abstract public static function title(): string;

    /** The owning app's SLUG; '' for a core report. */
    abstract public static function app(): string;

    /** The index card's one line: what the report answers. */
    public static function description(): string
    {
        return '';
    }

    /**
     * The index card's icon, a name x-tssg.icon knows: core's report
     * set (report-trend, report-balance, report-flow, report-aging,
     * report-list, report-tag, report-pie, report-package,
     * report-target, report-form) or one of the app's own.
     */
    public static function icon(): string
    {
        return 'report';
    }

    /** 'Statements', 'Sales', 'Taxes': the page's tabs. */
    public static function group(): string
    {
        return '';
    }

    /** The tier that may open it. */
    public static function capability(): string
    {
        return Access::CAP_CORE;
    }

    /** '' or a FEATURE_* key, as controllers declare today. */
    public static function licenseFeature(): string
    {
        return '';
    }

    /** False hides the report from everyone: a module the build left out, a provider that is missing. */
    public static function available(): bool
    {
        return true;
    }

    /** How the report is dated: a range, one As of date, a year, or no date at all. */
    public static function period(): string
    {
        return self::PERIOD_RANGE;
    }

    /** @return list<string> [] or ['accrual', 'cash'] */
    public static function bases(): array
    {
        return [];
    }

    /** The basis the report opens on: the first it lists, unless the report says otherwise. */
    public static function defaultBasis(): string
    {
        return static::bases()[0] ?? '';
    }

    /** The month the fiscal year starts in, which the fiscal ranges and quarters are counted from. */
    public static function fiscalYearStartMonth(): int
    {
        return 1;
    }

    /** @return array<string, array{label: string, options: callable|array, placeholder?: string}> name => its filter */
    public static function filters(): array
    {
        return [];
    }

    /** Whether a prior-period column is offered. */
    public static function comparison(): bool
    {
        return false;
    }

    /** 'bars', 'lines', 'stacked', 'donut' or null for a table alone. */
    public static function chart(): ?string
    {
        return null;
    }

    /** @return list<string> the downloads the page offers: 'csv', 'xlsx', or 'zip' for a report that is a package */
    public static function formats(): array
    {
        return ['csv'];
    }

    /**
     * Where a package is downloaded, for a report whose formats()
     * list zip: the address of its own exporter for the view asked,
     * signed for the session, or '' while there is nothing to take
     * (the server cannot build the file, the reader may not have it).
     * The page draws Download package on it and nothing on ''; the
     * report says why in a note.
     */
    public static function packageUrl(ReportRequest $request): string
    {
        return '';
    }

    /**
     * A panel of the app's own, drawn under the report's notes:
     * ['view' => a view's name, 'data' => what it is drawn with], or
     * null for none, which is every report whose table says all it
     * has to say. The page reaches the view through @includeIf, so a
     * paid partial the free build strips is simply not drawn, and
     * the report answers null itself where the class behind the
     * panel is gone. What a panel posts is its app's own handler's;
     * the framework only gives it the place.
     *
     * @return array{view: string, data: array<string, mixed>}|null
     */
    public static function panel(ReportRequest $request): ?array
    {
        return null;
    }

    /**
     * How many detail rows the run_report tool may read, largest
     * first. A report whose rows are sums says how many; a report of
     * records answers zero and gives its count and totals only.
     */
    public static function aiRows(): int
    {
        return 0;
    }

    abstract public function dataset(ReportRequest $request): ReportResult;

    /** The list or record a row opens; '' when it opens nothing. */
    public function drilldownUrl(array $row): string
    {
        return '';
    }

    /**
     * Sentences the reader is owed about the report as it stands
     * today, which are no part of its dataset: that the figures are
     * still filling in while an app reads its history, say.
     * ReportRunner::run() puts them ahead of the result's own notes
     * on every run, after the cache, so one stops being said the
     * moment it stops being true whatever the cache holds.
     *
     * @return list<string>
     */
    public static function standingNotes(): array
    {
        return [];
    }

    /**
     * What the cache key includes, cheap and specific: the highest
     * journal entry id, the latest updated_at. A report that answers
     * '' is not cached.
     */
    public static function dataVersion(): string
    {
        return '';
    }
}

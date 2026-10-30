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
 */
abstract class AbstractReport
{
    /** 'books.profit_and_loss', 'crm.sales_by_client'. */
    abstract public static function key(): string;

    abstract public static function title(): string;

    /** The owning app's SLUG; '' for a core report. */
    abstract public static function app(): string;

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

    /** @return list<string> [] or ['accrual', 'cash']; the first is the default */
    public static function bases(): array
    {
        return [];
    }

    /** @return array<string, array{label: string, options: callable|array}> name => its filter */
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

    abstract public function dataset(ReportRequest $request): ReportResult;

    /** The list or record a row opens; '' when it opens nothing. */
    public function drilldownUrl(array $row): string
    {
        return '';
    }

    /** What the cache key includes, cheap and specific: the highest posting id, the latest updated_at. */
    public static function dataVersion(): string
    {
        return '';
    }
}

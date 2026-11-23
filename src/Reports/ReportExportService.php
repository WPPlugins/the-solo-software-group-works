<?php
// src/Reports/ReportExportService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// messages are caught by ExportStreamHandler, which prints them escaped.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\ExportStreamHandler;
use TSSG\Works\ImportExport\Writers\CellSanitizer;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\ImportExport\Writers\XlsxExportWriter;
use WP_Error;

/**
 * A report as a file: the exporter of the dataset 'report', streamed
 * by ExportStreamHandler through CsvExportWriter or XlsxExportWriter,
 * every cell past CellSanitizer (REPORTS.md, Export).
 *
 * A report's download follows the report. capabilityFor() answers
 * the report's own tier, so ExportStreamHandler lets through whoever
 * may open it where every other export is a Works Admin's; and
 * stream() then runs the report through ReportRunner, so the app
 * grant, the tier and the license feature are the page's own checks,
 * made again against the session. A link opened without that session
 * streams nothing.
 *
 * The file holds what the screen holds and all of it: the request is
 * read with full set, for a report that trims the rows it shows. A
 * section's name is a line of its own, a subtotal and a total keep
 * their label in the first column, and a figure is written as the
 * plain decimal the report handed over, never as formatted text. The
 * report's key and arguments ride the stream's filters value, the
 * one free-form parameter its whitelist carries, as the 1099 export's
 * year does.
 */
final class ReportExportService
{
    public const DATASET = 'report';

    /**
     * The tier that may download: the report's own, or the admin tier
     * for a key no report answers, so the rule fails closed.
     *
     * @param array<string, mixed> $params the stream's whitelisted params
     */
    public static function capabilityFor(array $params): string
    {
        $class = Reports::find(self::keyOf($params));

        return $class !== null ? $class::capability() : Access::CAP_ADMIN;
    }

    /**
     * The download's address for a run, signed for this session with
     * the export nonce, which both editions carry.
     */
    public static function url(ReportRun $run, string $format = 'csv'): string
    {
        return add_query_arg(
            [
                'action'  => 'tssg_export_stream',
                'dataset' => self::DATASET,
                'format'  => $format,
                'filters' => rawurlencode((string) wp_json_encode(['report' => $run->class::key()] + $run->request->query())),
                'nonce'   => wp_create_nonce(ExportStreamHandler::NONCE),
            ],
            admin_url('admin-ajax.php')
        );
    }

    /**
     * The formats a report's page offers a download in: what it
     * declares, less a spreadsheet format this server cannot write
     * and less zip, which is a package's own exporter.
     *
     * @param class-string<AbstractReport> $class
     * @return list<string>
     */
    public static function formatsFor(string $class): array
    {
        return array_values(array_filter(
            $class::formats(),
            static fn(string $format): bool => $format === 'csv' || ($format === 'xlsx' && XlsxExportWriter::available())
        ));
    }

    /**
     * @param array<string, mixed> $params the stream's whitelisted params; filters carries the report's key and arguments
     */
    public function stream(string $dataset, string $format, array $params): void
    {
        if ($dataset !== self::DATASET) {
            throw new \InvalidArgumentException('Unknown export.');
        }

        $key   = self::keyOf($params);
        $class = Reports::find($key);
        if ($class === null || !in_array($format, self::formatsFor($class), true)) {
            throw new \InvalidArgumentException('This report has no download in that format.');
        }

        $arguments = is_array($params['filters'] ?? null) ? $params['filters'] : [];
        unset($arguments['report']);

        // The runner's refusal keeps its status, so a download is
        // refused with the answer the page gives: a 403 for a report
        // the person may not open, the app grant included.
        $run = ReportRunner::run($key, ['full' => true] + $arguments);
        if ($run instanceof WP_Error) {
            $data = $run->get_error_data();

            throw new \RuntimeException($run->get_error_message(), (int) (is_array($data) ? ($data['status'] ?? 400) : 400));
        }

        [$labels, $rows] = self::table($run);

        $writer = $format === 'xlsx' ? new XlsxExportWriter() : new CsvExportWriter();
        $writer->begin(self::filename($run, $format), $labels);
        foreach ($rows as $row) {
            $writer->row($row);
        }
        $writer->finish();
    }

    /**
     * A run as a flat table: the column labels, then one line a row.
     * The labels are escaped here because a writer writes its heading
     * row as given, and a report may head a column with a name from
     * its data (a vendor, a client).
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public static function table(ReportRun $run): array
    {
        $columns = $run->result->columns;
        $labels  = array_map(static fn(ReportColumn $column): string => CellSanitizer::escape($column->label), $columns);
        $rows    = [];

        foreach ($run->result->rows as $row) {
            $line = [];
            foreach ($columns as $index => $column) {
                $line[] = $row->kind === 'header' && $index > 0
                    ? ''
                    : ReportFormat::plain($column->type, $row->cells[$column->key] ?? null);
            }
            $rows[] = $line;
        }

        return [$labels, $rows];
    }

    /** 'profit-and-loss-2026-11-01-to-2026-11-30.csv': the report's title and the period it was read over. */
    public static function filename(ReportRun $run, string $format): string
    {
        $request = $run->request;
        $period  = match (true) {
            $request->year > 0                                      => (string) $request->year,
            $request->from === '' || $request->from === $request->to => $request->to,
            default                                                  => $request->from . '-to-' . $request->to,
        };

        return sanitize_file_name(sanitize_title($run->class::title()) . '-' . $period . '.' . $format);
    }

    /** The report's key from the stream's params, as a key. */
    private static function keyOf(array $params): string
    {
        $filters = $params['filters'] ?? null;

        return is_array($filters) && is_scalar($filters['report'] ?? null) ? sanitize_key((string) $filters['report']) : '';
    }
}

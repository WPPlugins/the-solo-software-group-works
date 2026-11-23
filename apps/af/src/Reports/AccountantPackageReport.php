<?php
// src/Reports/AccountantPackageReport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\AI\Review\HandoffNote;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Reports\ReportColumn;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportResult;
use TSSG\Works\Reports\ReportRow;
use TSSG\Works\Reports\ReportRun;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Accountant Package's page (modules/reports.md 4 and 10): a
 * report whose table lists the files the zip will hold for the range
 * and basis chosen, each with the rows it carries, so a person sees
 * what they are about to hand over before they take it. Its one
 * action is Download package; AccountantPackage builds the zip and is
 * the one that counts the rows here, so the list and the zip cannot
 * disagree.
 *
 * A file's row opens the report it holds, on the same view. On a
 * server that cannot build a zip there is no download and the page
 * says so, with the way round it.
 *
 * Where the build and the license carry the assistant, the page
 * gains the handoff note (section 9): a Summary filter, whose one
 * choice puts the note in the zip as HANDOFF.txt, and under the
 * notes the section that writes one, which is the report's panel().
 */
final class AccountantPackageReport extends BooksReport
{
    public static function key(): string
    {
        return 'af_accountant_package';
    }

    public static function title(): string
    {
        return 'Accountant Package';
    }

    public static function icon(): string
    {
        return 'report-package';
    }

    public static function description(): string
    {
        return 'The books for a period as one zip of files, for your accountant.';
    }

    public static function group(): string
    {
        return self::GROUP_ACCOUNTING;
    }

    public static function capability(): string
    {
        return Access::CAP_FEATURES;
    }

    public static function bases(): array
    {
        return self::bothBases();
    }

    public static function formats(): array
    {
        return ['zip'];
    }

    /** Include a summary is the assistant's: offered where the build carries the note and the license the assistant. */
    public static function filters(): array
    {
        if (!class_exists(HandoffNote::class) || !Access::hasAi()) {
            return [];
        }

        return [
            'summary' => ['label' => 'Summary', 'placeholder' => 'No summary', 'options' => [HandoffNote::INCLUDE => 'Include a summary']],
        ];
    }

    /** The Handoff note section, where the build carries it. */
    public static function panel(ReportRequest $request): ?array
    {
        if (!class_exists(HandoffNote::class)) {
            return null;
        }

        return [
            'view' => 'admin.modules.ledger.partials.handoff-note',
            'data' => ['handoff' => HandoffNote::panel($request)],
        ];
    }

    public static function packageUrl(ReportRequest $request): string
    {
        return AccountantPackage::url($request);
    }

    /** The lock date and a tax filing change what the page says with no journal entry; each report it runs keeps its own cache. */
    public static function dataVersion(): string
    {
        return '';
    }

    public function dataset(ReportRequest $request): ReportResult
    {
        $rows  = [];
        $files = 0;
        $lines = 0;

        foreach (AccountantPackage::runs($request->from, $request->to, $request->basis) as $file => $run) {
            if (!$run instanceof ReportRun) {
                $rows[] = new ReportRow('detail', ['file' => $file, 'holds' => 'Not in this package: ' . $run->get_error_message(), 'rows' => null]);
                continue;
            }

            $count  = count($run->result->rows);
            $rows[] = new ReportRow('detail', ['file' => $file, 'holds' => AccountantPackage::describe($run), 'rows' => $count], $run->url());
            $files++;
            $lines += $count;
        }

        $chart  = count(AccountantPackage::chartRows());
        $rows[] = new ReportRow('detail', ['file' => AccountantPackage::CHART_FILE, 'holds' => 'Chart of accounts, archived accounts included', 'rows' => $chart]);

        // The note's row is there once a summary is asked for, and
        // says whether there is a note to take: the zip is built from
        // what is held or saved, never by asking the model.
        if (($request->filters['summary'] ?? '') !== '') {
            $note   = AccountantPackage::handoffNote($request);
            $rows[] = new ReportRow('detail', [
                'file'  => AccountantPackage::HANDOFF_FILE,
                'holds' => $note === null
                    ? 'Not written yet: write the handoff note below and it joins the package'
                    : 'The handoff note, written ' . FormatUtils::date(substr((string) ($note['written_at'] ?? ''), 0, 10)),
                'rows'  => null,
            ]);
            $files += $note === null ? 0 : 1;
        }
        $rows[] = new ReportRow('detail', ['file' => AccountantPackage::README_FILE, 'holds' => 'What the package is: the business, the period, the basis, the lock date, who built it and when', 'rows' => null]);
        $rows[] = new ReportRow('total', ['file' => 'Total', 'rows' => $lines + $chart]);

        $lock  = (new PeriodService())->lockDate();
        $notes = [
            self::basisNote($request->basis) . ' A report that is read one way only keeps its own basis.',
            'The balance sheet, the trial balance and the two agings are as of ' . FormatUtils::date($request->to) . '. The sales tax file covers the calendar year that day falls in.',
            $lock === null
                ? 'No lock date is set, so an entry can still be posted into this period after the package is built.'
                : ($lock >= $request->to
                    ? 'The books are locked through ' . FormatUtils::date($lock) . ', so this period cannot change.'
                    : 'The books are locked through ' . FormatUtils::date($lock) . '. An entry can still be posted after that day.'),
            'Each download leaves a row on the Accounting activity page.',
        ];
        if (!AccountantPackage::available()) {
            array_unshift($notes, AccountantPackage::NO_ZIP);
        }

        return new ReportResult(
            columns: [
                new ReportColumn('file', 'File'),
                new ReportColumn('holds', 'Holds'),
                new ReportColumn('rows', 'Rows', 'count', 'right'),
            ],
            rows: $rows,
            totals: ['rows' => $lines + $chart],
            notes: $notes,
            figures: [
                ['label' => 'Files', 'value' => (string) ($files + 2), 'type' => 'count', 'tone' => 'gold'],
                ['label' => 'Rows', 'value' => (string) ($lines + $chart), 'type' => 'count', 'tone' => 'grey'],
            ],
        );
    }
}

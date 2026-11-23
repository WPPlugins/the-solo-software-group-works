<?php
// src/Reports/AccountantPackage.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// messages are caught by ExportStreamHandler, which prints them escaped.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the
// package is built in a directory of its own under the private uploads
// guard, streamed to the response body and removed in the same request.

use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\AI\Review\HandoffNote;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Handlers\ExportStreamHandler;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\Reports\AbstractReport;
use TSSG\Works\Reports\ReportExportService;
use TSSG\Works\Reports\ReportRanges;
use TSSG\Works\Reports\ReportRequest;
use TSSG\Works\Reports\ReportRun;
use TSSG\Works\Reports\ReportRunner;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\UploadProtection;
use WP_Error;

/**
 * The accountant package (modules/reports.md 5): the books for a
 * period as one zip, for whoever keeps or files them. It is the
 * exporter of the dataset af_accountant_package, streamed by core's
 * ExportStreamHandler, in the mould Tax\Form1099Export set.
 *
 * Eight reports, each run through ReportRunner for the range and
 * basis asked and written as the CSV its own page downloads, then the
 * chart of accounts and a README that says what the zip is: the
 * business, the range, the basis, the lock date, the version, who
 * built it and when. The files are written into a directory of their
 * own under the private uploads guard, zipped with ZipArchive, sent
 * to the response body and removed, whether the build finished or
 * not. Nothing of a package stays on the server.
 *
 * It is the whole ledger leaving the site. The stream answers a
 * signed-in Works Manager who holds the Books grant and nobody else:
 * capabilityFor() lets that tier past core's nonce mode, and
 * allowed() restates it against the session with the grant beside
 * it. Every download leaves a row on the Accounting activity page
 * with who took it, the range, the basis and the files (section 8).
 * A server without the zip extension offers no download and the
 * report page says so.
 *
 * With Include a summary chosen on the page, the zip also carries
 * the handoff note as HANDOFF.txt (section 9): the one the person
 * holds, else the one saved for the range, where the build carries
 * the assistant. Building a package never asks a model, and with no
 * note written the zip simply goes without one.
 */
final class AccountantPackage
{
    public const DATASET = 'af_accountant_package';

    /** What a server without the zip extension reads in place of the button. */
    public const NO_ZIP = "This server cannot build a zip. Download each report's CSV from its own page.";

    public const CHART_FILE   = 'chart-of-accounts.csv';
    public const HANDOFF_FILE = 'HANDOFF.txt';
    public const README_FILE  = 'README.txt';

    /** @var array<string, class-string<AbstractReport>> a file of the zip => the report it holds, in the zip's order */
    public const REPORTS = [
        'trial-balance.csv'             => TrialBalanceReport::class,
        'general-ledger.csv'            => GeneralLedgerReport::class,
        'journal.csv'                   => JournalReport::class,
        'profit-and-loss.csv'           => ProfitAndLossReport::class,
        'balance-sheet.csv'             => BalanceSheetReport::class,
        'accounts-receivable-aging.csv' => ReceivablesAgingReport::class,
        'accounts-payable-aging.csv'    => PayablesAgingReport::class,
        'sales-tax-liability.csv'       => SalesTaxLiabilityReport::class,
    ];

    private const CHART_COLUMNS = ['Code', 'Account', 'Type', 'Subtype', 'Under', 'Schedule C line', 'Status'];

    /** How much of the zip one write hands the response. */
    private const CHUNK = 1048576;

    // -- Who and whether

    /** True where PHP can build a zip. */
    public static function available(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    /** The tier core's stream lets through: a Works Manager, where every other export is a Works Admin's. */
    public static function capabilityFor(array $params): string
    {
        return Access::CAP_FEATURES;
    }

    /** A signed-in Works Manager holding the Books grant. */
    public static function allowed(): bool
    {
        return is_user_logged_in() && Access::can(Access::CAP_FEATURES) && Access::hasApp(AfApp::SLUG);
    }

    /**
     * The package's address for a view of its report, signed for this
     * session, or '' for anyone the stream would refuse and on a
     * server that cannot zip. The range and the basis ride the
     * stream's filters value, as a report's own arguments do.
     */
    public static function url(ReportRequest $request): string
    {
        if (!self::allowed() || !self::available()) {
            return '';
        }

        return add_query_arg(
            [
                'action'  => 'tssg_export_stream',
                'dataset' => self::DATASET,
                'format'  => 'zip',
                'filters' => rawurlencode((string) wp_json_encode($request->query())),
                'nonce'   => wp_create_nonce(ExportStreamHandler::NONCE),
            ],
            admin_url('admin-ajax.php')
        );
    }

    // -- What it holds

    /**
     * The package's reports, each run in full for a window and a
     * basis: the file it is written to => its run, or the refusal
     * ReportRunner answered. The package's page counts the rows of
     * these and the stream writes them, so the page lists what the
     * zip holds.
     *
     * @return array<string, ReportRun|WP_Error>
     */
    public static function runs(string $from, string $to, string $basis): array
    {
        $runs = [];
        foreach (self::REPORTS as $file => $class) {
            $runs[$file] = ReportRunner::run($class::key(), ['full' => true] + self::argumentsFor($class, $from, $to, $basis));
        }

        return $runs;
    }

    /**
     * The day the package's balances and agings are read on: the
     * period's last day, or today while the period is still running.
     * A day that has not come holds no entry the books lack, but an
     * aging counts its days from it, so a package for the month in
     * hand aged every invoice and bill to the month's end.
     */
    public static function asOfDay(string $to): string
    {
        $today = ReportRanges::today();

        return $to > $today ? $today : $to;
    }

    /**
     * A window as one report's arguments: both dates for a report
     * read over a range, asOfDay() for one read on a date, and for
     * one read by year the year the last day falls in, on that
     * report's own calendar. A report that offers one basis keeps it.
     *
     * @param  class-string<AbstractReport> $class
     * @return array<string, string>
     */
    public static function argumentsFor(string $class, string $from, string $to, string $basis): array
    {
        $dates = match ($class::period()) {
            AbstractReport::PERIOD_AS_OF => ['as_of' => self::asOfDay($to)],
            AbstractReport::PERIOD_YEAR  => ['year' => (string) ReportRanges::fiscalYearOf($to, $class::fiscalYearStartMonth())],
            AbstractReport::PERIOD_NONE  => [],
            default                      => ['from' => $from, 'to' => $to],
        };

        return $dates + ['basis' => $basis];
    }

    /**
     * 'Trial Balance, Nov 13, 2026, accrual basis': a run in the
     * words the page's list and the README share.
     */
    public static function describe(ReportRun $run): string
    {
        $class   = $run->class;
        $request = $run->request;
        $period  = $class::period() === AbstractReport::PERIOD_AS_OF ? 'as of ' . $request->periodLabel() : $request->periodLabel();

        return $class::title() . ', ' . $period . ($request->basis !== '' ? ', ' . $request->basis . ' basis' : '');
    }

    /**
     * The chart of accounts as the zip lists it: every finished
     * account in the chart's order, archived ones included, a
     * sub-account naming the account it sits under.
     *
     * @return list<list<string>>
     */
    public static function chartRows(): array
    {
        $names = [];
        $rows  = [];
        $chart = (new AccountRepository())->chartOrder();

        foreach ($chart as $row) {
            $names[(int) $row['account']->id] = (string) $row['account']->name;
        }
        foreach ($chart as $row) {
            /** @var Account $account */
            $account = $row['account'];
            $rows[]  = [
                trim((string) ($account->code ?? '')),
                (string) $account->name,
                $account->typeLabel(),
                $account->subtypeLabel(),
                $row['depth'] > 0 ? ($names[(int) ($account->parent_id ?? 0)] ?? '') : '',
                trim((string) ($account->tax_line ?? '')),
                $account->isArchived() ? 'Archived' : 'Active',
            ];
        }

        return $rows;
    }

    // -- The stream

    /**
     * @param array<string, mixed> $params the stream's whitelisted params; filters carries the range and the basis
     */
    public function stream(string $dataset, string $format, array $params): void
    {
        if ($dataset !== self::DATASET || $format !== 'zip') {
            throw new \InvalidArgumentException('Unknown export.');
        }
        if (!self::allowed()) {
            throw new \RuntimeException('Only a Works Manager with Books takes the accountant package.', 403);
        }
        if (!self::available()) {
            throw new \RuntimeException(self::NO_ZIP);
        }

        // The package's own report reads the range and the basis, so
        // the zip is built for exactly the view its page showed, and
        // the runner's checks are made once more on the way.
        $refusal = ReportRunner::check(AccountantPackageReport::key());
        if ($refusal instanceof WP_Error) {
            throw new \RuntimeException($refusal->get_error_message(), 403);
        }
        $request = ReportRequest::fromQuery(new AccountantPackageReport(), is_array($params['filters'] ?? null) ? $params['filters'] : []);

        // The working folder sits in core's private imports directory,
        // whose hourly cleanup takes a folder a day old, and goes at
        // the end of this request however it ends: a request the host's
        // time limit stops, or one whose reader left mid-download, runs
        // no finally, and it runs its shutdown functions. Until pass 5
        // of the security review either left the period's ledger on
        // disk under a packages folder nothing emptied.
        UploadProtection::ensure();
        $dir = UploadProtection::privateBaseDir() . '/imports/package-' . Crypt::urlToken(20);
        if (!wp_mkdir_p($dir)) {
            throw new \RuntimeException('The package could not be built: its working folder could not be made.');
        }
        register_shutdown_function(static function () use ($dir): void {
            self::remove($dir);
        });

        try {
            $files = $this->build($dir, $request);
            $zip   = $dir . '/package.zip';
            $this->zip($zip, $dir, array_keys($files));

            $this->log($request, $files);
            $this->send($zip, sanitize_file_name('accountant-package-' . $request->from . '-to-' . $request->to . '.zip'));
        } finally {
            self::remove($dir);
        }
    }

    /**
     * Writes every file of the package into its directory.
     *
     * @return array<string, string> file => what it holds, in the zip's order
     */
    private function build(string $dir, ReportRequest $request): array
    {
        $files = [];

        foreach (self::runs($request->from, $request->to, $request->basis) as $file => $run) {
            if ($run instanceof WP_Error) {
                // A report the build or the plan leaves out is named in the README, never silently missing.
                $files[$file] = 'Not in this package: ' . $run->get_error_message();
                continue;
            }

            [$labels, $rows] = ReportExportService::table($run);
            $this->csv($dir . '/' . $file, $labels, $rows);
            $files[$file] = self::describe($run) . ', ' . self::rowsLabel(count($rows));
        }

        $chart = self::chartRows();
        $this->csv($dir . '/' . self::CHART_FILE, self::CHART_COLUMNS, $chart);
        $files[self::CHART_FILE] = 'Chart of accounts, archived accounts included, ' . self::rowsLabel(count($chart));

        $note = self::handoffNote($request);
        if ($note !== null) {
            $this->text($dir . '/' . self::HANDOFF_FILE, HandoffNote::text($note));
            $files[self::HANDOFF_FILE] = 'The handoff note, written ' . FormatUtils::date(substr((string) ($note['written_at'] ?? ''), 0, 10));
        }

        $files[self::README_FILE] = 'This file';
        $this->text($dir . '/' . self::README_FILE, $this->readme($request, $files));

        return $files;
    }

    /**
     * The handoff note a package for this view carries, or null:
     * none where the page did not ask for a summary, where the build
     * has no assistant, or where no note is held or saved.
     *
     * @return array<string, mixed>|null
     */
    public static function handoffNote(ReportRequest $request): ?array
    {
        if (!class_exists(HandoffNote::class) || ($request->filters['summary'] ?? '') !== HandoffNote::INCLUDE) {
            return null;
        }

        return HandoffNote::forPackage($request->from, $request->to, $request->basis, get_current_user_id());
    }

    /** One text file of the package, in its own private directory. */
    private function text(string $path, string $text): void
    {
        if (file_put_contents($path, $text) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one file in the package's own private directory
            throw new \RuntimeException('The package could not be built: a file could not be written.');
        }
    }

    /**
     * @param list<string>       $labels
     * @param list<list<string>> $rows
     */
    private function csv(string $path, array $labels, array $rows): void
    {
        $writer = new CsvExportWriter($path);
        $writer->begin(basename($path), $labels);
        foreach ($rows as $row) {
            $writer->row($row);
        }
        $writer->finish();

        if (!is_file($path)) {
            throw new \RuntimeException('The package could not be built: a file could not be written.');
        }
    }

    /**
     * The README: what the zip is, in plain text a person and a
     * spreadsheet's owner can both read.
     *
     * @param array<string, string> $files
     */
    private function readme(ReportRequest $request, array $files): string
    {
        $periods  = new PeriodService();
        $lock     = $periods->lockDate();
        $start    = $periods->booksStartDate();
        $business = Settings::companyName() !== '' ? Settings::companyName() : Settings::siteTitle();
        $width    = max(array_map('strlen', array_keys($files))) + 2;
        $asOf     = self::asOfDay($request->to);
        $asOfNote = $asOf === $request->to
            ? ', the last day of the period.'
            : ', the day this was built: the period has not ended, and a day still to come would age every invoice and bill forward.';

        $lines = [
            'Accountant package',
            $business,
            '',
            'Period:           ' . $request->periodLabel(),
            'Balances as of:   ' . FormatUtils::date($asOf),
            'Basis:            ' . ucfirst($request->basis),
            'Currency:         ' . $request->currency,
            'Books start date: ' . ($start === null ? 'not set' : FormatUtils::date($start)),
            'Lock date:        ' . ($lock === null ? 'none' : FormatUtils::date($lock)),
            'Built:            ' . FormatUtils::date(current_time('Y-m-d')) . ' at ' . current_time('g:i a') . ' by ' . UserSettings::displayName(get_current_user_id()),
            'Version:          ' . Edition::name() . ' ' . (defined('TSSG_WORKS_VERSION') ? TSSG_WORKS_VERSION : '') . ', Books ' . AfApp::VERSION,
            '',
            'Files',
        ];
        foreach ($files as $file => $holds) {
            $lines[] = str_pad($file, $width) . $holds;
        }

        $lines = array_merge($lines, [
            '',
            'Notes',
            'Each CSV is the file its report downloads on its own page: a section\'s name is a line of its own, a subtotal and a total keep their label in the first column, and every amount is a plain decimal.',
            'A report that is read one way only keeps its own basis, whatever the basis above: the General Ledger, the Journal and the two agings are read as posted.',
            'The balance sheet, the trial balance and the two agings are as of ' . FormatUtils::date($asOf) . $asOfNote . ' The sales tax file covers the calendar year the period\'s last day falls in.',
            'The books stay on the site; this is a copy of them as they stood when it was built.',
            '',
        ]);

        return implode("\r\n", $lines);
    }

    /**
     * @param list<string> $files the names written into $dir
     */
    private function zip(string $path, string $dir, array $files): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The package could not be built: the zip could not be opened.');
        }

        foreach ($files as $file) {
            if (is_file($dir . '/' . $file)) {
                $zip->addFile($dir . '/' . $file, $file);
            }
        }

        if (!$zip->close() || !is_file($path)) {
            throw new \RuntimeException('The package could not be built: the zip could not be written.');
        }
    }

    /** The zip to the response body, a megabyte a write. */
    private function send(string $path, string $filename): void
    {
        $in  = fopen($path, 'rb');
        $out = fopen('php://output', 'wb');
        if ($in === false || $out === false) {
            throw new \RuntimeException('The package could not be sent.');
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (int) filesize($path));
        header('Cache-Control: no-store');

        while (!feof($in)) {
            $bytes = fread($in, self::CHUNK);
            if ($bytes === false) {
                break;
            }
            fwrite($out, $bytes);
        }

        fclose($in);
        fclose($out);
    }

    /**
     * The row on the Accounting activity page: who, the range, the
     * basis and the files, on the month the period ends in, or this
     * month where it ends later, or the Books start month where it
     * ends before (PeriodService::logDayFor()).
     *
     * @param array<string, string> $files
     */
    private function log(ReportRequest $request, array $files): void
    {
        $periods = new PeriodService();

        LedgerActivityLog::recordFor(
            $periods->ensure($periods->logDayFor($request->to)),
            LedgerActivityLog::ACTION_PACKAGE_DOWNLOADED,
            'Accountant package downloaded for ' . $request->periodLabel() . ', ' . $request->basis . ' basis'
                . (isset($files[self::HANDOFF_FILE]) ? ', with the handoff note' : ''),
            ['from' => $request->from, 'to' => $request->to, 'basis' => $request->basis, 'files' => array_keys($files)],
            get_current_user_id()
        );
        Log::debug('[Books] accountant package built, ' . count($files) . ' files');
    }

    /** The package's working directory and everything in it. */
    private static function remove(string $dir): void
    {
        foreach ((array) glob($dir . '/*') as $path) {
            if (is_string($path) && is_file($path)) {
                wp_delete_file($path);
            }
        }
        if (is_dir($dir)) {
            rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the package's own private folder, emptied by wp_delete_file() above, removed in a finally and at shutdown where WP_Filesystem may ask for credentials nobody can give
        }
    }

    private static function rowsLabel(int $rows): string
    {
        return number_format($rows) . ($rows === 1 ? ' row' : ' rows');
    }
}

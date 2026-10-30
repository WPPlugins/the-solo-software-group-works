<?php
// src/Handlers/ImportHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\ImportExport\ImportContext;
use TSSG\Works\ImportExport\Importer;
use TSSG\Works\ImportExport\Readers\XlsxRowReader;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\UploadProtection;

/**
 * Import endpoints, driven by the importer an app registers
 * through importers() (the CRM's client importer, the one dataset
 * at 2.0.0). A request names its dataset, else the first importer
 * answers; a run remembers its importer in its state.
 *
 * stage        Validate and stash the upload under the private
 *              uploads dir, analyze its shape, create run state.
 * run          Process one time-budgeted chunk of rows.
 * finalize     Delete the staged file and clear state. Cancel
 *              and normal completion both land here; records
 *              already created stay.
 * errors       Stream the run's row report as a CSV (GET link).
 * welcome      Queue welcome messages for the run's created
 *              clients; idempotent via a state flag.
 * single_parse Parse the first record of an upload and return
 *              canonical fields without creating anything, plus
 *              an existing-client identity match for the
 *              duplicate warning. Backs Fill from file on the
 *              client edit page.
 *
 * Capability resolves per action and fails closed: single_parse
 * is core-tier (the edit page it serves is core), everything
 * else, including any unknown action name, is admin-tier. The
 * Access handler map entry stays CAP_ADMIN.
 */
class ImportHandler extends AbstractAjaxHandler
{
    private const MAX_BYTES = 10485760;
    private const MAX_ROWS  = 10000;

    private const EXTENSIONS = ['csv', 'xlsx', 'ods', 'vcf'];

    private const LEGACY_EXTENSIONS = ['xls', 'xlsm', 'xlsb'];

    private const MIME_ALLOW = [
        'text/plain',
        'text/csv',
        'application/csv',
        'text/vcard',
        'text/x-vcard',
        'application/zip',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/octet-stream',
    ];

    protected static function actions(): array
    {
        return [
            'tssg_import_stage'        => 'handleStage',
            'tssg_import_run'          => 'handleRun',
            'tssg_import_finalize'     => 'handleFinalize',
            'tssg_import_errors'       => 'handleErrors',
            'tssg_import_welcome'      => 'handleWelcome',
            'tssg_import_single_parse' => 'handleSingleParse',
        ];
    }

    protected static function nonceAction(): string
    {
        return 'tssg_import';
    }

    /**
     * Per-action tier, failing closed. Only the exact
     * single_parse action is core; anything else, known or not,
     * is admin. The action is read the way dispatch() routed it,
     * so the tier and the method always come from one value.
     */
    protected static function capability(): string
    {
        return self::dispatchedAction() === 'tssg_import_single_parse'
            ? Access::CAP_CORE
            : Access::CAP_ADMIN;
    }

    // -- Stage ------------------------------------------------------------

    public static function handleStage(): array
    {
        $dataset  = self::optionalKey('dataset');
        $importer = self::importer($dataset);
        $active   = ImportContext::activeToken();

        if ($active !== null) {
            // Chunks stamp state every few seconds, so an idle
            // run was abandoned (closed tab, dead browser), not
            // concurrent. Release it instead of blocking imports
            // for the state TTL; its created records stay.
            if (!ImportContext::idle($active)) {
                throw new AjaxException(
                    'An import is already running. Finish or cancel it before starting another.',
                    409
                );
            }

            self::releaseRun($active);
        }

        $upload = self::validatedUpload();
        $ext    = $upload['ext'];

        UploadProtection::ensure();

        $dir = UploadProtection::privateBaseDir() . '/imports';
        wp_mkdir_p($dir);

        $dest = self::storeUpload($upload['file'], $dir, Crypt::urlToken(20) . '.' . $ext);

        try {
            $analysis = $importer->analyze($dest, $ext);
        } catch (\Throwable $e) {
            wp_delete_file($dest);
            throw new AjaxException('The file could not be read: ' . $e->getMessage());
        }

        if ($analysis['row_count'] > self::MAX_ROWS) {
            wp_delete_file($dest);
            wp_delete_file($dest . '.norm');
            throw new AjaxException(
                'The file has ' . number_format($analysis['row_count'])
                . ' rows; the limit is ' . number_format(self::MAX_ROWS)
                . '. Split it and import in parts.'
            );
        }

        if ($analysis['row_count'] === 0) {
            wp_delete_file($dest);
            wp_delete_file($dest . '.norm');
            throw new AjaxException('The file has a header row but no data rows.');
        }

        $token = ImportContext::createState([
            'importer'       => self::importerId($dataset),
            'file'           => $dest,
            'ext'            => $ext,
            'errors_path'    => $dest . '.report',
            'mapping'        => [],
            'options'        => [],
            'offset'         => 0,
            'total'          => $analysis['row_count'],
            'counters'       => [
                'created' => 0, 'drafts' => 0, 'updated' => 0,
                'skipped' => 0, 'errors' => 0, 'warnings' => 0,
            ],
            'created_ids'    => [],
            'welcome_queued' => false,
            'done'           => false,
        ]);

        $columns = [];
        foreach ($analysis['headers'] as $i => $header) {
            $columns[] = [
                'header'    => $header,
                'sample'    => $analysis['samples'][$i] ?? '',
                'suggested' => $analysis['automap'][$i] ?? '',
            ];
        }

        return [
            'token'     => $token,
            'row_count' => $analysis['row_count'],
            'columns'   => $columns,
            'is_vcf'    => $ext === 'vcf',
        ];
    }

    // -- Run ---------------------------------------------------------------

    public static function handleRun(): array
    {
        $token = self::requireString('token');
        $state = ImportContext::readState($token);

        if ($state === null) {
            throw new AjaxException('This import has expired. Start again.', 410);
        }

        $importer = self::importer((string) ($state['importer'] ?? ''));

        // First run call locks in mapping and options.
        if (empty($state['mapping'])) {
            $state['mapping'] = self::parseMapping($importer);
            $state['options'] = self::parseOptions();

            if (empty(array_filter($state['mapping']))) {
                throw new AjaxException('Map at least one column before running.');
            }

            ImportContext::writeState($token, $state);
        }

        return $importer->runChunk($token, $state);
    }

    private static function parseMapping(Importer $importer): array
    {
        $raw = self::optionalJson('mapping');

        if (!is_array($raw)) {
            throw new AjaxException('Invalid column mapping.');
        }

        $mapping = [];
        $seen    = [];

        foreach ($raw as $index => $key) {
            $key = sanitize_key((string) $key);

            if ($key !== '' && !$importer->hasField($key)) {
                throw new AjaxException('Unknown field in mapping: ' . $key);
            }

            // A field mapped twice would write unpredictably;
            // the first mapping wins and later ones are cleared.
            if ($key !== '' && isset($seen[$key])) {
                $key = '';
            }

            $seen[$key]              = true;
            $mapping[(int) $index]   = $key;
        }

        return $mapping;
    }

    private static function parseOptions(): array
    {
        $strategy = self::optionalString('type_strategy', 'auto');
        $dupes    = self::optionalString('duplicates', 'skip');
        $status   = self::optionalString('default_status', 'lead');

        return [
            'type_strategy' => in_array($strategy, ['auto', 'residential', 'commercial'], true) ? $strategy : 'auto',
            'duplicates'    => in_array($dupes, ['update', 'create'], true) ? $dupes : 'skip',
            'status'        => in_array($status, ['lead', 'active', 'inactive'], true) ? $status : 'lead',
            'welcome'       => self::optionalString('welcome', '0') === '1',
        ];
    }

    // -- Finalize -----------------------------------------------------------

    public static function handleFinalize(): array
    {
        self::releaseRun(self::requireString('token'));

        return ['cleared' => true];
    }

    /** Delete a run's staged artifacts and clear its state. */
    private static function releaseRun(string $token): void
    {
        $state = ImportContext::readState($token);

        if ($state !== null) {
            wp_delete_file($state['file']);
            wp_delete_file($state['file'] . '.norm');
            wp_delete_file($state['errors_path']);
        }

        ImportContext::clearState($token);
    }

    // -- Error report ------------------------------------------------------

    /**
     * Streams the row report CSV and exits before the JSON
     * envelope. Reached by a GET link; check_ajax_referer reads
     * the nonce from the request either way.
     */
    public static function handleErrors(): array
    {
        $token = self::optionalQueryArg('token');
        $state = ImportContext::readState($token);

        if ($state === null || !file_exists($state['errors_path'])) {
            wp_die('No report is available for this import.', 'Import report', 404);
        }

        // The same streaming writer the exports use: BOM, CRLF, RFC 4180
        // quoting, every cell through CellSanitizer.
        $writer = new CsvExportWriter();
        $writer->begin('tssg-import-report.csv', ['Row', 'Level', 'Reason', 'Values']);

        // Streamed line by line from the plugin's own uploads directory;
        // WP_Filesystem has no line reader.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen($state['errors_path'], 'rb');
        while (($line = fgets($handle)) !== false) {
            $entry = json_decode($line, true);
            if (!is_array($entry)) {
                continue;
            }

            $writer->row([
                (string) ($entry['row'] ?? ''),
                (string) ($entry['level'] ?? ''),
                (string) ($entry['reason'] ?? ''),
                (string) wp_json_encode($entry['values'] ?? []),
            ]);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($handle);
        $writer->finish();

        exit;
    }

    // -- Welcome ------------------------------------------------------------

    /**
     * Queue welcomes for the run's created records. Idempotent:
     * a repeat call (double tap) is a no-op via the state flag.
     */
    public static function handleWelcome(): array
    {
        $token = self::requireString('token');
        $state = ImportContext::readState($token);

        if ($state === null) {
            throw new AjaxException('This import has expired.', 410);
        }

        if (!empty($state['welcome_queued'])) {
            return ['queued' => 0, 'already' => true];
        }

        $queued = self::importer((string) ($state['importer'] ?? ''))
            ->welcome((array) $state['created_ids']);

        $state['welcome_queued'] = true;
        ImportContext::writeState($token, $state);

        return ['queued' => $queued, 'already' => false];
    }

    // -- Single parse ---------------------------------------------------------

    /**
     * Parse the first record of an upload into canonical fields.
     * Reads the tmp upload directly; nothing is stored.
     */
    public static function handleSingleParse(): array
    {
        $importer = self::importer(self::optionalKey('dataset'));
        $upload   = self::validatedUpload();
        $tmpName  = $upload['file']['tmp_name'];

        try {
            $reader = $importer->makeReader($tmpName, $upload['ext']);

            $headers = $reader->headers();
            $rows    = $reader->rows(0, 1);
        } catch (\Throwable $e) {
            throw new AjaxException('The file could not be read: ' . $e->getMessage());
        } finally {
            // CSV normalization may sit beside the tmp file.
            wp_delete_file($tmpName . '.norm');
        }

        if (empty($rows) || isset($rows[0]['error'])) {
            throw new AjaxException(
                'No readable record found' . (isset($rows[0]['error']) ? ': ' . $rows[0]['error'] : '.')
            );
        }

        $cells  = $rows[0]['cells'];
        $fields = [];

        foreach ($headers as $i => $header) {
            $key = $upload['ext'] === 'vcf'
                ? ($importer->fieldKeys()[$i] ?? '')
                : $importer->autoMap($header);

            $raw = trim((string) ($cells[$i] ?? ''));
            if ($key === '' || $raw === '' || isset($fields[$key])) {
                continue;
            }

            $result = $importer->normalize($key, $raw);
            if ($result['value'] !== null) {
                $fields[$key] = $result['value'];
            }
        }

        if (empty($fields)) {
            throw new AjaxException('No recognizable fields in the first record.');
        }

        return [
            'fields'    => $fields,
            'labels'    => $importer->fields(),
            'duplicate' => $importer->identityMatch(
                $fields,
                self::optionalInt('exclude_id')
            ),
        ];
    }

    // -- The importer -----------------------------------------------------------

    /**
     * The importer for a dataset: the one named, else the first an
     * installed app registers. A dataset nothing imports is refused.
     */
    private static function importer(string $dataset): Importer
    {
        $class = self::importers()[self::importerId($dataset)] ?? null;

        if ($class === null || !class_exists($class)) {
            throw new AjaxException('Nothing imports this kind of file.', 400);
        }

        return new $class();
    }

    /** The dataset id a request or a run state resolves to. */
    private static function importerId(string $dataset): string
    {
        return $dataset !== '' ? $dataset : (string) (array_key_first(self::importers()) ?? '');
    }

    /** @return array<string, class-string<Importer>> dataset => importer, each installed app's */
    private static function importers(): array
    {
        static $importers = null;

        return $importers ??= Apps::merged('importers');
    }

    // -- Upload validation ------------------------------------------------------

    /**
     * Move the validated upload into the private imports directory
     * through wp_handle_upload(), which is the WordPress way to
     * take an uploaded file off the request. The upload_dir filter
     * points it at our directory for this one call; the filename
     * callback fixes the random name so nothing about the original
     * name survives.
     *
     * The import types are added to the allowed list for the same
     * call so WordPress's own extension and content check runs
     * (test_type). vCard is not in its stock list, and a network
     * can trim the others.
     *
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int} $file
     */
    private static function storeUpload(array $file, string $dir, string $name): string
    {
        $redirect = static function (array $uploads) use ($dir): array {
            $uploads['path']   = $dir;
            $uploads['subdir'] = '';
            $uploads['url']    = '';
            $uploads['error']  = false;

            return $uploads;
        };

        $importTypes = static function (array $mimes): array {
            return $mimes + [
                'csv'  => 'text/csv',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
                'vcf'  => 'text/vcard',
            ];
        };

        // The core check compares the extension's type with what
        // libmagic says about the content and forgives a few text
        // mismatches, but not a vCard it reads as text/plain (a UTF-8
        // BOM does that, and VcfRowReader strips one) or as
        // text/x-vcard (older libmagic). Nobody holds unfiltered_upload
        // on an ordinary install, so without this the stage would
        // refuse those files. validatedUpload() already accepted
        // the three types for a .vcf; restore its answer for that case.
        $vcardCheck = static function (array $check, string $path, string $filename, ?array $mimes, $realMime): array {
            if (!empty($check['ext'])) {
                return $check;
            }

            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if ($ext === 'vcf' && in_array($realMime, ['text/vcard', 'text/x-vcard', 'text/plain'], true)) {
                $check['ext']  = 'vcf';
                $check['type'] = 'text/vcard';
            }

            return $check;
        };

        add_filter('upload_dir', $redirect);
        add_filter('upload_mimes', $importTypes);
        add_filter('wp_check_filetype_and_ext', $vcardCheck, 10, 5);

        // An admin helper, absent on front-end requests; core's own
        // pattern is to load it and call it at once.
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $result = wp_handle_upload($file, [
            'test_form'                => false,
            'unique_filename_callback' => static fn () => $name,
        ]);

        remove_filter('wp_check_filetype_and_ext', $vcardCheck);
        remove_filter('upload_mimes', $importTypes);
        remove_filter('upload_dir', $redirect);

        if (!is_array($result) || empty($result['file']) || !empty($result['error'])) {
            throw new AjaxException('Could not store the uploaded file.', 500);
        }

        return (string) $result['file'];
    }

    /**
     * The upload as requireUpload() read it, checked before anything
     * touches it: complete, error-free, under the size cap, and of
     * a type the importer reads.
     *
     * @return array{file: array{name: string, type: string, tmp_name: string, error: int, size: int}, ext: string}
     */
    private static function validatedUpload(): array
    {
        $file = self::requireUpload('file');

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new AjaxException('No file was uploaded.');
        }

        if ($file['size'] > self::MAX_BYTES) {
            throw new AjaxException('The file exceeds the 10 MB limit.');
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (in_array($ext, self::LEGACY_EXTENSIONS, true)) {
            throw new AjaxException(
                'Legacy Excel formats (.' . $ext . ') are not supported. Open the file and save it as .xlsx or .csv.'
            );
        }

        if (!in_array($ext, self::EXTENSIONS, true)) {
            throw new AjaxException('Supported file types: .csv, .xlsx, .ods, .vcf.');
        }

        if (in_array($ext, ['xlsx', 'ods'], true) && !XlsxRowReader::available()) {
            throw new AjaxException(
                'This server cannot read spreadsheet files (PHP zip extension missing). Save the file as CSV and try again.'
            );
        }

        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if ($mime !== '' && !in_array($mime, self::MIME_ALLOW, true)) {
                throw new AjaxException('The file content does not match a supported type.');
            }
        }

        return ['file' => $file, 'ext' => $ext];
    }
}

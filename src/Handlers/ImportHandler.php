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
use TSSG\Works\ImportExport\ImportUpload;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;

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
 *
 * The upload is checked and stored by ImportUpload, which the move
 * shares (MoveHandler), so both take a file on the same terms.
 */
class ImportHandler extends AbstractAjaxHandler
{
    private const EXTENSIONS = ['csv', 'xlsx', 'ods', 'vcf'];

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

        $upload = ImportUpload::validated(self::requireUpload('file'), self::EXTENSIONS);
        $ext    = $upload['ext'];
        $dest   = ImportUpload::store($upload['file'], $ext);

        try {
            $analysis = $importer->analyze($dest, $ext);
        } catch (\Throwable $e) {
            wp_delete_file($dest);
            throw new AjaxException('The file could not be read: ' . $e->getMessage());
        }

        if ($analysis['row_count'] > ImportUpload::MAX_ROWS) {
            wp_delete_file($dest);
            wp_delete_file($dest . '.norm');
            throw new AjaxException(
                'The file has ' . number_format($analysis['row_count'])
                . ' rows; the limit is ' . number_format(ImportUpload::MAX_ROWS)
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
        $upload   = ImportUpload::validated(self::requireUpload('file'), self::EXTENSIONS);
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

        // The handler is core's, so the dispatch asks no app's grant
        // for it, and the importer is an app's: asked here, of the
        // importer's own app. The single-file probe is a Works User's
        // and answers a match by id and name, which it told a person
        // without the CRM about the CRM's clients until pass 5.
        if (!Apps::holds($class)) {
            throw new AjaxException('You do not have access to the app this import belongs to.', 403);
        }

        // A card of the move is listed here too, under its own id, so
        // its reader could be driven through the probe at the core
        // tier. The move is a Works Admin's (MOVE.md), on every door.
        if (is_a($class, AbstractMoveCard::class, true) && !current_user_can(Access::CAP_ADMIN)) {
            throw new AjaxException('You do not have permission to do that.', 403);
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
}

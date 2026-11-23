<?php
// src/Handlers/MoveHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Apps\Apps;
use TSSG\Works\Controllers\Admin\MoveController;
use TSSG\Works\ImportExport\ImportContext;
use TSSG\Works\ImportExport\ImportUpload;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Readers\HeaderSignature;
use TSSG\Works\ImportExport\Readers\IifRowReader;
use TSSG\Works\ImportExport\Readers\ReportSheet;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\Lock;

/**
 * The move page's endpoints (MOVE.md, The page). The page is
 * core's and the cards are the apps': this handler owns the upload,
 * the run's state and the chunk loop, and asks the card for
 * everything a row means.
 *
 * stage     Check and store the upload as ImportUpload does for the
 *           client import, read its header row or its IIF lists,
 *           settle which card it is for and create the run's state.
 *           A file whose header row matches a kept layout is read
 *           through it; one no card recognises is put to the person.
 * assign    The answer to Which list is this? and the columns
 *           picked. Where the build carries the assistant, a reading
 *           of the file a person confirms lands the same way,
 *           through MoveLayoutHandler and settle(). The layout waits
 *           with the run and is kept once the file has been used.
 * run       One time-budgeted chunk of the card's reading. With dry
 *           it is Check, which writes nothing; without it, Import.
 *           The person's answers are taken once, when a pass starts:
 *           a row's by its key, and what was said of the whole file
 *           as the run's options. A run that imports the file keeps
 *           the layout it was read through, so the same export is
 *           recognised from then on; a file taken away before that
 *           leaves none. An import that leaves no row waiting marks
 *           the file used, and one that leaves some says how many,
 *           so the page neither counts a finished file as waiting nor
 *           calls one that wrote nothing imported.
 * finalize  Delete the staged file and clear the state; what was
 *           made stays. Only a person's own press reaches it: the
 *           page removes nothing by itself (MOVE.md, The page).
 * report    Stream the run's row report as a CSV (GET link).
 *
 * Several files may be staged at once, one to a card, and one is
 * read at a time: a pass takes ImportContext's active marker when it
 * starts and gives it back when it ends, so neither a second card
 * nor the client import runs beside it.
 *
 * A Works Admin's, like every import. The page belongs to no app,
 * so each run also asks for the grant of the app its card is of.
 */
class MoveHandler extends AbstractAjaxHandler
{
    private const EXTENSIONS = ['csv', 'xlsx', 'ods', 'iif'];

    /** How many layouts are kept; the oldest goes when one more is saved. */
    private const LAYOUTS_KEPT = 60;

    /** What a pass found, after a check and after a run: one view, told which. */
    private const RESULT_VIEW = 'admin.modules.move.partials.move-result';

    /** How many matched rows a result lists before Show all. */
    private const MATCHES_SHOWN = 5;

    /** The lock a pass over a staged file is read under (run()), and how long a dead holder keeps it where the database has no named lock. */
    private const RUN_LOCK     = 'move_run';
    private const RUN_LOCK_TTL = 60;

    protected static function actions(): array
    {
        return [
            'tssg_move_stage'    => 'stage',
            'tssg_move_assign'   => 'assign',
            'tssg_move_run'      => 'run',
            'tssg_move_finalize' => 'finalize',
            'tssg_move_report'   => 'report',
        ];
    }

    protected static function nonceAction(): string
    {
        return 'tssg_move';
    }

    // -- Stage

    public static function stage(): array
    {
        $source = self::optionalKey('source', Move::QUICKBOOKS);
        if (!Move::has($source)) {
            throw new AjaxException('Works has no move from that product.');
        }

        // The card a file was dropped on says which list it is; a file
        // dropped on the page says nothing and is recognised.
        $wanted = self::optionalKey('list');
        if ($wanted !== '' && Move::card($source, $wanted) === null) {
            throw new AjaxException('That list is not part of this move.');
        }

        $upload = ImportUpload::validated(self::requireUpload('file'), self::EXTENSIONS);
        $dest   = ImportUpload::store($upload['file'], $upload['ext']);
        $name   = $upload['file']['name'];

        try {
            $staged = $upload['ext'] === 'iif'
                ? self::stageIif($source, $dest, $name, $wanted)
                : [self::stageSheet($source, $dest, $upload['ext'], $name, $wanted)];
        } catch (AjaxException $e) {
            self::discard($dest);
            throw $e;
        } catch (\Throwable $e) {
            self::discard($dest);
            throw new AjaxException('The file could not be read: ' . $e->getMessage());
        }

        return ['files' => $staged];
    }

    /**
     * A QuickBooks Desktop list file: one staged run for each list it
     * holds that a card reads, each on a copy of the file, so
     * clearing one card leaves the others' file where it is.
     *
     * @return list<array<string, mixed>>
     */
    private static function stageIif(string $source, string $path, string $name, string $wanted): array
    {
        $staged = [];
        $first  = true;

        foreach (IifRowReader::lists($path) as $list => $count) {
            $card = self::cardForIif($source, $list, $wanted);
            if ($card === null) {
                continue;
            }

            $file = $path;
            if (!$first) {
                $file = dirname($path) . '/' . Crypt::urlToken(20) . '.iif';
                copy($path, $file);
            }
            $first = false;

            $reader = new IifRowReader($file, $list);
            $token  = self::createState($source, $card, $name, $file, 'iif', [
                'iif_list' => $list,
                'direct'   => $wanted !== '',
                'mapping'  => $card::mapHeaders($reader->headers()),
                'total'    => self::rowCount($reader->count(), $file),
            ]);

            $staged[] = self::describe($token);
        }

        if ($staged === []) {
            throw new AjaxException(
                $wanted !== ''
                    ? 'This file holds no list for that section.'
                    : 'This IIF file holds none of the lists Works reads: the accounts, customers, vendors or items.'
            );
        }

        return $staged;
    }

    /**
     * The card that reads one list of an IIF file: the card the file
     * was chosen on, where that list is its own, else the first card
     * in the page's order that reads it.
     *
     * @return ?class-string<AbstractMoveCard>
     */
    private static function cardForIif(string $source, string $list, string $wanted = ''): ?string
    {
        if ($wanted !== '') {
            $card = Move::card($source, $wanted);

            return $card !== null && $card::iifList() === $list ? $card : null;
        }

        foreach (Move::cards($source) as $card) {
            if ($card::iifList() === $list) {
                return $card;
            }
        }

        return null;
    }

    /**
     * A spreadsheet or a CSV: its header row is found by a kept
     * layout first, then by the card it was dropped on, then by
     * whichever card recognises it most surely. With none, the
     * likeliest row stands and the person is asked.
     *
     * @return array<string, mixed>
     */
    private static function stageSheet(string $source, string $path, string $ext, string $name, string $wanted): array
    {
        $sheet = AbstractMoveCard::sheet($path, $ext);
        $top   = ReportSheet::top($sheet);

        $card      = null;
        $headerRow = 0;
        $mapping   = [];
        $by        = '';
        $looks     = '';

        // 1. A layout a person picked, or confirmed, for this header row.
        $layouts = Settings::json(SettingKeys::MOVE_LAYOUTS);
        foreach ($top as $row => $cells) {
            $layout = $layouts[self::signature($cells)] ?? null;
            $kept   = is_array($layout) ? Move::card($source, (string) ($layout['list'] ?? '')) : null;

            if ($kept !== null && ($wanted === '' || $kept::listKey() === $wanted)) {
                $card      = $kept;
                $headerRow = $row;
                $mapping   = array_map('strval', (array) ($layout['columns'] ?? []));
                $by        = (string) ($layout['by'] ?? 'person');
                break;
            }
        }

        // 2. The card the file was dropped on. The person has said
        // which list it is and is taken at their word; where another
        // card reads the file more surely, the page says so and no
        // more, since a file of vendors chosen on Customers would
        // otherwise come in as clients.
        if ($card === null && $wanted !== '') {
            $card      = Move::card($source, $wanted);
            $headerRow = ReportSheet::locate($sheet, [$card, 'isHeaderRow']) ?? 0;

            $claims = self::claims($source, $sheet, $top, $ext);
            $surest = array_key_first($claims);

            if ($surest !== null && $surest !== $card && $claims[$surest]['score'] > ($claims[$card]['score'] ?? 0)) {
                $looks = $surest::listKey();
            }
        }

        // 3. The card that recognises it most surely, unless two tie.
        if ($card === null) {
            $claims = self::claims($source, $sheet, $top, $ext);
            $scores = array_column($claims, 'score');

            if ($claims !== [] && ($scores[1] ?? -1) !== $scores[0]) {
                $card      = (string) array_key_first($claims);
                $headerRow = $claims[$card]['row'];
            }
        }

        if ($headerRow === 0) {
            $headerRow = ReportSheet::guess($sheet);
        }
        if ($card !== null && $mapping === []) {
            $mapping = $card::mapHeaders(self::columnsOf($sheet, $headerRow));
        }

        $total = self::rowCount((new ReportSheet($sheet, $headerRow))->count(), $path);
        $token = self::createState($source, $card, $name, $path, $ext, [
            'header_row' => $headerRow,
            'signature'  => self::signature($top[$headerRow] ?? []),
            'direct'     => $wanted !== '',
            'mapping'    => $mapping,
            'layout_by'  => $by,
            'looks'      => $looks,
            'total'      => $total,
            'rows'       => self::rowsFor($card, ['file' => $path, 'ext' => $ext, 'header_row' => $headerRow, 'mapping' => $mapping], $total),
        ]);

        return self::describe($token);
    }

    /**
     * How surely each card reads a sheet, the surest first. Each
     * looks for its own header row, since a report's sits under its
     * title, and adds what the rows around that row show. A card
     * that does not reach Move::SURE makes no claim.
     *
     * @param array<int, string[]> $top the sheet's first rows, row number => cells
     * @return array<class-string<AbstractMoveCard>, array{score: int, row: int}>
     */
    private static function claims(string $source, RowReader $sheet, array $top, string $ext): array
    {
        $claims = [];

        foreach (Move::cards($source) as $candidate) {
            $row = ReportSheet::locate($sheet, [$candidate, 'isHeaderRow']);
            if ($row === null) {
                continue;
            }

            $samples = array_values(array_filter($top, static fn(int $r): bool => $r > $row, ARRAY_FILTER_USE_KEY));
            $above   = array_values(array_filter($top, static fn(int $r): bool => $r < $row, ARRAY_FILTER_USE_KEY));
            $score   = $candidate::recognises($top[$row], $ext);

            if ($score >= Move::SURE) {
                $claims[$candidate] = ['score' => $score + $candidate::evidence($top[$row], $samples, $above), 'row' => $row];
            }
        }

        uasort($claims, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return $claims;
    }

    /** The rows a staged file holds, refused when there are none or too many. */
    private static function rowCount(int $rows, string $path): int
    {
        if ($rows > ImportUpload::MAX_ROWS) {
            throw new AjaxException(
                'The file has ' . number_format($rows) . ' rows; the limit is '
                . number_format(ImportUpload::MAX_ROWS) . '. Split it and import it in parts.'
            );
        }

        if ($rows === 0) {
            throw new AjaxException('The file has a header row but no rows under it.');
        }

        return $rows;
    }

    /**
     * The rows a staged sheet holds as its card will count them: the
     * figure the page says of the file, so the counts a check draws
     * under it add up to it (AbstractMoveCard::rowsIn()). The
     * reader's count stands while no card that walks rows can read
     * the file's columns yet.
     *
     * @param ?class-string<AbstractMoveCard> $card
     * @param array<string, mixed>           $state the file, its kind, its header row and its mapping
     */
    private static function rowsFor(?string $card, array $state, int $total): int
    {
        if ($card === null || !$card::walksRows() || $card::unmapped((array) ($state['mapping'] ?? [])) !== []) {
            return $total;
        }

        return (new $card())->rowsIn($state);
    }

    /**
     * @param ?class-string<AbstractMoveCard> $card
     * @param array<string, mixed>           $with what the file's kind adds: its list or header row, its mapping, its rows
     */
    private static function createState(string $source, ?string $card, string $name, string $path, string $ext, array $with): string
    {
        return ImportContext::createState($with + [
            'importer'       => $card !== null ? $card::importerId() : '',
            'move'           => $source,
            'list'           => $card !== null ? $card::listKey() : '',
            'name'           => $name,
            'file'           => $path,
            'ext'            => $ext,
            'iif_list'       => '',
            'header_row'     => 1,
            'signature'      => '',
            'layout_by'      => '',
            'layout_pending' => '',
            'looks'          => '',
            // How the file reached its card: chosen on the card
            // (direct), or dropped on the page; and whether a person
            // then said which list it is (chosen).
            'direct'         => false,
            'chosen'         => false,
            'errors_path'    => $path . '.report',
            'mapping'        => [],
            'answers'        => [],
            'options'        => [],
            'pass'           => '',
            'offset'         => 0,
            'total'          => 0,
            'counters'       => [],
            'created_ids'    => [],
            'noted'          => 0,
            'welcome_queued' => false,
            'done'           => false,
        ], false);
    }

    // -- Assign

    /**
     * Which list a file is, from the person, and which column is
     * which where they picked. With no columns posted the card maps
     * the headers itself, and the person is asked for them only when
     * the card cannot find what it expects.
     */
    public static function assign(): array
    {
        $token = self::requireString('token');
        $state = self::stateOf($token);
        $card  = Move::card((string) $state['move'], self::optionalKey('list'));

        if ($card === null) {
            throw new AjaxException('Choose which list this file is.');
        }
        if ($state['ext'] === 'iif') {
            throw new AjaxException('An IIF file names its own lists.');
        }

        $posted  = self::optionalJson('mapping');
        $sheet   = AbstractMoveCard::sheet((string) $state['file'], (string) $state['ext']);
        $picked  = is_array($posted) && array_filter($posted) !== [];
        $mapping = [];

        if ($picked) {
            foreach ($posted as $index => $key) {
                $key = sanitize_key((string) $key);
                if ($key !== '' && !(new $card())->hasField($key)) {
                    throw new AjaxException('Unknown column: ' . $key);
                }
                $mapping[(int) $index] = in_array($key, $mapping, true) ? '' : $key;
            }

            $mapping = self::overColumns($card, $sheet, (int) $state['header_row'], $mapping);
        } else {
            $state['header_row'] = ReportSheet::locate($sheet, [$card, 'isHeaderRow']) ?? (int) $state['header_row'];
            $mapping             = $card::mapHeaders(self::columnsOf($sheet, (int) $state['header_row']));
        }

        $state['chosen'] = true;

        return self::settle($token, $state, $card, $mapping, $picked ? 'person' : '');
    }

    /**
     * A mapping made over the file's own columns, by a person or by
     * the assistant, with the one column that is not the file's: the
     * reader adds a last column for a group's heading, and that one
     * is the card's to name, as it is when the card maps the row
     * itself.
     *
     * @param class-string<AbstractMoveCard> $card
     * @param array<int, string>             $mapping
     * @return array<int, string>
     */
    public static function overColumns(string $card, RowReader $sheet, int $headerRow, array $mapping): array
    {
        $all   = self::columnsOf($sheet, $headerRow);
        $group = count($all) - 1;
        $named = (new $card())->autoMap((string) $all[$group]);

        $mapping[$group] = in_array($named, $mapping, true) ? '' : $named;

        return $mapping;
    }

    /**
     * A staged file settled on its card: the list it is and the
     * columns it is read through, under the header row the state
     * names. A layout that gives the card what it expects waits with
     * the run under $by, the person or the assistant whose reading a
     * person confirmed (MoveLayoutHandler), and is kept when the file
     * has been used (keepPending()); '' keeps none, since the card
     * mapped the row itself.
     *
     * @param class-string<AbstractMoveCard> $card
     * @param array<int, string>             $mapping
     * @return array<string, mixed> the staged file as describe() draws it
     */
    public static function settle(string $token, array $state, string $card, array $mapping, string $by): array
    {
        $sheet = AbstractMoveCard::sheet((string) $state['file'], (string) $state['ext']);

        $state['importer'] = $card::importerId();
        $state['list']     = $card::listKey();
        $state['mapping']  = $mapping;
        $state['pass']     = '';
        $state['done']     = false;

        // What an import under another list left waiting says nothing
        // of this one.
        unset($state['waits']);

        // A file moved to the card it looked like has nothing left to
        // be told about that card.
        if (($state['looks'] ?? '') === $card::listKey()) {
            $state['looks'] = '';
        }

        $headers            = ReportSheet::top($sheet)[(int) $state['header_row']] ?? [];
        $state['signature'] = self::signature($headers);
        $state['total']     = self::rowCount((new ReportSheet($sheet, (int) $state['header_row']))->count(), (string) $state['file']);
        $state['rows']      = self::rowsFor($card, $state, (int) $state['total']);

        // A reading that was held for a confirmation has been used or passed over.
        unset($state['read']);

        // A layout is worth keeping once the file it was picked for
        // has been used: one picked for a file that was then taken
        // away would read the next file like it wrongly, unasked.
        $state['layout_pending'] = $by !== '' && $card::unmapped($mapping) === [] ? $by : '';

        ImportContext::writeState($token, $state);

        return self::describe($token);
    }

    /**
     * Keep the layout a person picked, or confirmed, for a staged
     * file, now that the file has been used: imported, or read
     * whole by a card that is no list.
     */
    private static function keepPending(array $state): void
    {
        $by   = (string) ($state['layout_pending'] ?? '');
        $card = Move::card((string) $state['move'], (string) $state['list']);

        if ($by === '' || $card === null) {
            return;
        }

        self::keepLayout((string) $state['signature'], (string) $state['move'], $card::listKey(), (array) $state['mapping'], $by);
    }

    /**
     * Keep the layout a header row is read through, by the hash the
     * row is known by, so the same export is recognised without a
     * question. $by says who made it: a person, or the assistant
     * whose reading a person confirmed (MoveLayoutHandler).
     *
     * @param array<int, string> $mapping
     */
    public static function keepLayout(string $signature, string $source, string $list, array $mapping, string $by): void
    {
        if ($signature === '') {
            return;
        }

        $layouts = Settings::json(SettingKeys::MOVE_LAYOUTS);
        unset($layouts[$signature]);

        $layouts[$signature] = ['source' => $source, 'list' => $list, 'columns' => $mapping, 'by' => $by];

        Settings::set(
            SettingKeys::MOVE_LAYOUTS,
            (string) wp_json_encode(array_slice($layouts, -self::LAYOUTS_KEPT, null, true))
        );
    }

    // -- Run

    /**
     * One request reads a staged file at a time. A chunk reads its
     * offset as it starts and writes it as it ends, so two requests
     * for one file (a second sign-in, a press repeated after a
     * gateway gave up on the first) each read the same rows and each
     * made the record: a file of 80 customers came in as 132 clients
     * (pass 5 of the security review, P5-11). The lock is held for
     * one request, which is one chunk, and a request that finds it
     * held is told to wait and not queued behind it: the page that
     * has the turn goes on by itself, and takeTurn() below is the
     * same answer between two chunks.
     */
    public static function run(): array
    {
        $token = self::requireString('token');

        if (!Lock::acquire(self::RUN_LOCK, self::RUN_LOCK_TTL)) {
            throw new AjaxException('A file is being read right now. Wait for it to finish, then try again.', 409);
        }

        try {
            return self::runChunk($token);
        } finally {
            Lock::release(self::RUN_LOCK);
        }
    }

    /** One chunk of a check or an import, or a card that is no list read whole; run() holds the lock around it. */
    private static function runChunk(string $token): array
    {
        $state = self::stateOf($token);
        $card  = Move::card((string) $state['move'], (string) $state['list']);

        if ($card === null) {
            throw new AjaxException('Choose which list this file is first.');
        }
        if (!Apps::holds($card)) {
            throw new AjaxException('You do not have access to the app this list belongs to.', 403);
        }

        $blocked = $card::blocked();
        if ($blocked !== null) {
            throw new AjaxException($blocked);
        }

        $missing = $card::unmapped((array) $state['mapping']);
        if ($missing !== [] && $state['ext'] !== 'iif') {
            throw new AjaxException('Pick the column for ' . implode(', ', $missing) . ' first.');
        }

        if (!$card::walksRows()) {
            $data  = $card::panelData((new $card())->readWhole($token, $state));
            $found = self::view($card::panel(), $data);

            self::keepPending($state);

            return [
                'done'  => true,
                'pass'  => AbstractMoveCard::PASS_CHECK,
                'found' => $found,
                // A card that is no list may refuse the file it read
                // whole, a trial balance as of another day: its panel
                // answers the sentence as `refusal` and draws it, and
                // the page says the file cannot be used where it
                // would say File read.
                'refused' => trim((string) ($data['refusal'] ?? '')) !== '',
            ];
        }

        $pass = self::optionalBool('dry', true) ? AbstractMoveCard::PASS_CHECK : AbstractMoveCard::PASS_BRING;

        if (($state['pass'] ?? '') !== $pass || !empty($state['done'])) {
            $state = self::beginPass($token, $state, $pass);
        }

        self::takeTurn($token);

        $result = (new $card())->runChunk($token, $state);

        if ($result['done']) {
            ImportContext::rest($token);

            $state = self::stateOf($token);
            $run   = [
                'token'    => $token,
                'counters' => (array) $state['counters'],
                'notes'    => AbstractMoveCard::notes($state),
                'state'    => $state,
            ];

            // The counts as figures, beside the markup that draws
            // them: the page holds Import where a check found
            // nothing a run would write.
            $result['tally'] = array_map('intval', (array) $state['counters']);

            if ($pass === AbstractMoveCard::PASS_CHECK) {
                $result['found'] = self::view(self::RESULT_VIEW, self::summary($card, $run, $pass) + [
                    'pass'      => $pass,
                    'panel'     => $card::panel(),
                    'panelData' => $card::panelData($run),
                    'extras'    => [],
                    // A check writes the row report a run does, so
                    // every row that will wait or be left out can be
                    // read by name before anything is imported.
                    'reportUrl' => self::reportUrl($token, $state),
                ]);
            } else {
                // An import that left no row waiting has used its
                // file: the file stops resting on its card (staged()),
                // whatever is pressed on it afterwards, a second Check
                // among them. One that left rows waiting keeps the
                // file there with how many, since there is still work
                // in it once what they wait for is in Works.
                $result['waits'] = self::waiting($result['tally']);
                $state['waits']  = $result['waits'];
                $state['used']   = !empty($state['used']) || $result['waits'] === 0;
                ImportContext::writeState($token, $state);
                $run['state']    = $state;

                // What was imported may be something another app
                // has a word to say about: each adds a view of its own.
                $result['result'] = self::view(self::RESULT_VIEW, self::summary($card, $run, $pass) + [
                    'pass'      => $pass,
                    'panel'     => $card::resultView(),
                    'panelData' => $card::resultData($run),
                    'extras'    => Move::resultPanels((string) $state['move'], $card),
                    'reportUrl' => self::reportUrl($token, $state),
                ]);
                $result['standing'] = $card::standing();
                $result['checks']   = MoveController::checklist((string) $state['move']);

                self::keepPending($state);
            }
        }

        return $result;
    }

    /**
     * Start a pass over the file from its first row: the person's
     * answers taken once, the counters and what the last pass wrote
     * beside the file cleared.
     */
    private static function beginPass(string $token, array $state, string $pass): array
    {
        $posted = self::optionalJson('answers');
        if ($posted === null) {
            throw new AjaxException('The answers could not be read. Reload the page and try again.');
        }

        $answers = [];
        foreach ($posted as $key => $answer) {
            if (is_array($answer) && preg_match('/^[a-f0-9]{32}$/', (string) $key)) {
                $answers[(string) $key] = array_map('strval', array_filter($answer, 'is_scalar'));
            }
        }

        // What the person said of the whole file rides _run: core's
        // again, and a card's own question of the file (the CRM's
        // Customers card asks People or Businesses), a key and a
        // one-word answer that the card reads through option().
        $options = ['again' => !empty($posted['_run']['again'])];
        foreach ((array) ($posted['_run'] ?? []) as $key => $value) {
            if ($key !== 'again' && is_scalar($value) && preg_match('/^[a-z_]{1,32}$/', (string) $key)) {
                $options[(string) $key] = sanitize_key((string) $value);
            }
        }

        $state['pass']        = $pass;
        $state['answers']     = $answers;
        $state['options']     = $options;
        $state['offset']      = 0;
        $state['counters']    = array_fill_keys(array_keys(AbstractMoveCard::OUTCOME_LABELS), 0) + ['warnings' => 0, 'gone' => 0];
        $state['created_ids'] = [];
        $state['noted']       = 0;
        $state['done']        = false;

        foreach (['.report', '.found', '.pass'] as $sidecar) {
            wp_delete_file($state['file'] . $sidecar);
        }

        ImportContext::writeState($token, $state);

        return $state;
    }

    /**
     * One file is read at a time. A pass that stopped writing was
     * abandoned (a closed tab), not concurrent, and gives way.
     */
    private static function takeTurn(string $token): void
    {
        $active = ImportContext::activeToken();

        if ($active !== null && $active !== $token && !ImportContext::idle($active)) {
            throw new AjaxException('Another file is being read. Wait for it to finish, then try again.', 409);
        }

        ImportContext::activate($token);
    }

    /**
     * What the result view says first, after a check and after a
     * run: the card, the file, and the four outcomes with the rows
     * that wait and the rows not read.
     *
     * @param class-string<AbstractMoveCard> $card
     */
    private static function summary(string $card, array $run, string $pass): array
    {
        $counts = [];
        foreach (AbstractMoveCard::labelsFor($pass) as $outcome => $label) {
            $counts[] = ['key' => $outcome, 'label' => $label, 'count' => (int) ($run['counters'][$outcome] ?? 0)];
        }

        // Each matched row beside the record it matched: the first
        // few on show and the rest behind Show all. A pass keeps so
        // many notes and no more, so a very long file's last matches
        // are in the row report alone, and the view says so.
        $matches = self::notesOf($run, AbstractMoveCard::NOTE_MATCH);
        $matched = (int) ($run['counters'][AbstractMoveCard::MATCHED] ?? 0);

        return [
            'list'         => $card::listKey(),
            'label'        => $card::label(),
            'file'         => (string) $run['state']['name'],
            'counts'       => $counts,
            'warnings'     => (int) ($run['counters']['warnings'] ?? 0),
            'gone'         => (int) ($run['counters']['gone'] ?? 0),
            'questions'    => self::notesOf($run, AbstractMoveCard::NOTE_QUESTION),
            'matched'      => $matched,
            'matchesShown' => array_slice($matches, 0, self::MATCHES_SHOWN),
            'matchesMore'  => array_slice($matches, self::MATCHES_SHOWN),
            'matchesShort' => count($matches) < $matched,
            'waiting'      => self::waits(self::notesOf($run, AbstractMoveCard::NOTE_WAIT)),
            'importLabel'  => Move::importLabel($card),
            'token'        => $run['token'],
        ];
    }

    /** How many rows a pass left waiting: for the person, or for their answer. */
    private static function waiting(array $tally): int
    {
        return (int) ($tally[AbstractMoveCard::HELD] ?? 0) + (int) ($tally[AbstractMoveCard::ASKED] ?? 0);
    }

    /**
     * The rows that wait, a group for each thing they wait for: the
     * reason once, how many rows share it, the first few by name and
     * the rest behind Show all. A count of rows waiting does not say
     * what for, and the reason is what a person acts on.
     *
     * @param list<array<string, mixed>> $notes notes of kind NOTE_WAIT
     * @return list<array{reason: string, count: int, shown: list<string>, more: list<string>}>
     */
    private static function waits(array $notes): array
    {
        $groups = [];

        foreach ($notes as $note) {
            $reason = trim((string) ($note['reason'] ?? ''));
            if ($reason === '') {
                continue;
            }

            $groups[$reason][] = (string) ($note['name'] ?? '');
        }

        $out = [];
        foreach ($groups as $reason => $names) {
            $names = array_values(array_filter($names, static fn(string $name): bool => $name !== ''));
            $out[] = [
                'reason' => $reason,
                'count'  => count($groups[$reason]),
                'shown'  => array_slice($names, 0, self::MATCHES_SHOWN),
                'more'   => array_slice($names, self::MATCHES_SHOWN),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> what a pass noted of one kind, in the file's order */
    private static function notesOf(array $run, string $kind): array
    {
        return array_values(array_filter($run['notes'], static fn(array $note): bool => ($note['kind'] ?? '') === $kind));
    }

    private static function reportUrl(string $token, array $state): string
    {
        if (!file_exists((string) $state['errors_path'])) {
            return '';
        }

        return add_query_arg([
            'action' => 'tssg_move_report',
            'token'  => $token,
            'nonce'  => wp_create_nonce(self::nonceAction()),
        ], admin_url('admin-ajax.php'));
    }

    // -- Finalize

    public static function finalize(): array
    {
        $token = self::requireString('token');
        $state = ImportContext::readState($token);

        if ($state !== null) {
            self::discard((string) $state['file']);
        }

        ImportContext::clearState($token);

        return ['cleared' => true];
    }

    /** A staged file and everything a run wrote beside it. */
    private static function discard(string $path): void
    {
        foreach (['', '.norm', '.report', '.found', '.pass'] as $sidecar) {
            wp_delete_file($path . $sidecar);
        }
    }

    // -- Report

    /**
     * Streams the row report CSV and exits before the JSON envelope.
     * Reached by a GET link that carries the nonce; it only reads.
     */
    public static function report(): array
    {
        $state = ImportContext::readState(self::optionalQueryArg('token'));

        if ($state === null || !file_exists((string) $state['errors_path'])) {
            wp_die('No report is available for this file.', 'Move report', 404);
        }

        // The same streaming writer the exports use: BOM, CRLF, RFC 4180
        // quoting, every cell through CellSanitizer.
        $writer = new CsvExportWriter();
        $writer->begin('tssg-move-report.csv', ['Row', 'Outcome', 'Reason', 'Values']);

        // Streamed line by line from the plugin's own uploads directory;
        // WP_Filesystem has no line reader.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $handle = fopen((string) $state['errors_path'], 'rb');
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

    // -- What the page is told about a staged file

    /**
     * The files the person staged for a source and has neither used
     * nor taken away, as the page draws them: a staged file outlives
     * the page it was dropped on by a day, so a reload, a phone that
     * put the tab to sleep or a second visit finds each still on its
     * card. $list narrows it to one card's, for a card drawn alone on
     * another page. A file that has done its work is not among them:
     * its card's standing line says what came of it. That is a state
     * the file keeps (used), not the last thing pressed on it: a file
     * imported and then checked again is as finished as it was, and
     * counted as waiting it sent a person to import it twice.
     *
     * @return list<array<string, mixed>> each as describe() answers it
     */
    public static function staged(string $source, string $list = ''): array
    {
        $staged = [];

        foreach (ImportContext::statesOf(get_current_user_id()) as $token => $state) {
            if (($state['move'] ?? '') !== $source
                || self::spent($state)
                || ($list !== '' && ($state['list'] ?? '') !== $list)
                || !is_file((string) ($state['file'] ?? ''))
            ) {
                continue;
            }

            try {
                $staged[] = self::describe((string) $token);
            } catch (\Throwable $e) {
                // A file that can no longer be read is no file to
                // draw; the hourly cleanup takes it.
                continue;
            }
        }

        return $staged;
    }

    /**
     * Whether a staged file has done its work: an import of it left
     * no row waiting, or a card that is no list used it
     * (Move::used()). A state written before the mark existed is
     * read by what it held then, an import that had ended.
     */
    public static function spent(array $state): bool
    {
        if (!empty($state['used'])) {
            return true;
        }

        return !array_key_exists('waits', $state)
            && ($state['pass'] ?? '') === AbstractMoveCard::PASS_BRING
            && !empty($state['done']);
    }

    /**
     * A staged file as the page draws it on its card: the card it is
     * for and why the card cannot run yet, or the question of which
     * list it is with the columns to pick from.
     *
     * @return array<string, mixed>
     */
    public static function describe(string $token): array
    {
        $state = self::stateOf($token);
        $card  = Move::card((string) $state['move'], (string) $state['list']);
        $looks = Move::card((string) $state['move'], (string) ($state['looks'] ?? ''));

        // How the file came to be read as this card's: a person
        // picked its columns, or confirmed the assistant's reading of
        // them, a layout kept from an earlier file fitted it, a
        // person said which list it is or chose it on the card
        // itself, or the page worked it out.
        $how = match (true) {
            ($state['layout_pending'] ?? '') === 'person'    => 'picked',
            ($state['layout_pending'] ?? '') === 'assistant' => 'confirmed',
            (string) $state['layout_by'] !== ''              => 'kept',
            !empty($state['chosen'])                         => 'chosen',
            !empty($state['direct'])                         => 'direct',
            default                                          => 'recognised',
        };

        $out = [
            'token'   => $token,
            'file'    => (string) $state['name'],
            'ext'     => (string) $state['ext'],
            // The rows an import of this file left waiting, where
            // one has run: the card says the file is partly in.
            'waits'   => (int) ($state['waits'] ?? 0),
            // The rows the card will count, where it has said: a
            // report's own lines are in the reader's total and in no
            // count a check draws.
            'rows'    => (int) ($state['rows'] ?? $state['total']),
            'list'    => $card !== null ? $card::listKey() : '',
            'label'   => $card !== null ? $card::label() : '',
            'walks'   => $card !== null && $card::walksRows(),
            'blocked' => $card !== null ? $card::blocked() : null,
            'how'     => $how,
            'fits'    => (string) $state['layout_by'] !== '',
            // The card that reads the file more surely than the one
            // it was chosen on, by its label and its list; '' when
            // none does. The list is what Move it there settles on.
            'looks'     => $looks !== null && $looks !== $card ? $looks::label() : '',
            'looksList' => $looks !== null && $looks !== $card ? $looks::listKey() : '',
            'ask'       => null,
        ];

        if ($state['ext'] === 'iif') {
            return $out;
        }

        $missing = $card !== null ? $card::unmapped((array) $state['mapping']) : [];
        if ($card !== null && $missing === []) {
            return $out;
        }

        $out['ask'] = self::asking($state, (array) $state['mapping'], $missing);

        return $out;
    }

    /**
     * What Which list is this? and Pick the columns are drawn with:
     * the lists a file may be with each one's fields, the columns
     * under the header row the state names with a sample of each and
     * the field a mapping gives it, and what the card still lacks.
     *
     * @param array<int, string> $mapping
     * @param list<string>       $missing
     * @return array{lists: array<string, array{label: string, fields: array<string, string>, needs: list<string>}>, columns: list<array{index: int, header: string, sample: string, field: string}>, missing: list<string>}
     */
    public static function asking(array $state, array $mapping, array $missing): array
    {
        $sheet   = AbstractMoveCard::sheet((string) $state['file'], (string) $state['ext']);
        $top     = ReportSheet::top($sheet);
        $headers = $top[(int) $state['header_row']] ?? [];
        $sample  = $top[(int) $state['header_row'] + 1] ?? [];

        $columns = [];
        foreach ($headers as $index => $header) {
            $columns[] = [
                'index'  => $index,
                'header' => $header,
                'sample' => (string) ($sample[$index] ?? ''),
                'field'  => (string) ($mapping[$index] ?? ''),
            ];
        }

        $lists = [];
        foreach (Move::cards((string) $state['move']) as $class) {
            $lists[$class::listKey()] = [
                'label'  => $class::label(),
                'fields' => (new $class())->fields(),
                'needs'  => array_keys($class::needed()),
            ];
        }

        return [
            'lists'   => $lists,
            'columns' => $columns,
            'missing' => $missing,
        ];
    }

    private static function stateOf(string $token): array
    {
        $state = ImportContext::readState($token);

        if ($state === null || !isset($state['move'])) {
            throw new AjaxException('This file is no longer here: it was removed, or its day ran out. Upload it again.', 410);
        }

        return $state;
    }

    /**
     * The columns a run reads under a header row: the row's own
     * cells and, last, the one the reader adds for a group's
     * heading. A mapping is made over these, so its indexes are the
     * reader's.
     *
     * @return list<string>
     */
    private static function columnsOf(RowReader $sheet, int $headerRow): array
    {
        return (new ReportSheet($sheet, $headerRow))->headers();
    }

    /** @param list<string> $headers */
    private static function signature(array $headers): string
    {
        return array_filter($headers) === [] ? '' : HeaderSignature::of($headers, count($headers), '');
    }

    private static function view(string $view, array $data): string
    {
        return $view === '' ? '' : (string) tssg_works_render_view($view, $data);
    }
}

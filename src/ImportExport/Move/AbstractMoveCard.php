<?php
// src/ImportExport/Move/AbstractMoveCard.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use RuntimeException;
use TSSG\Works\Events\Events;
use TSSG\Works\Events\Move\MoveCardRan;
use TSSG\Works\ImportExport\ImportContext;
use TSSG\Works\ImportExport\Importer;
use TSSG\Works\ImportExport\Readers\CsvRowReader;
use TSSG\Works\ImportExport\Readers\IifRowReader;
use TSSG\Works\ImportExport\Readers\ReportSheet;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\ImportExport\Readers\XlsxRowReader;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Notifications\NotificationSuppression;
use TSSG\Works\Utils\FormatUtils;

/**
 * One card of the move page (MOVE.md, Cards). The loop is this
 * class's; a card says what a row is and how its record is made.
 *
 * A row is read in four steps, checking or bringing in:
 *
 *   1. The cells become fields through the card's synonyms, or
 *      through the layout kept for the file's header row.
 *   2. The row's name is folded and looked up in the record of the
 *      move. A record brought in before is Already in Works: its
 *      blanks are filled from the row where the row changed, and
 *      nothing it holds is replaced. One in the trash, or deleted
 *      for good, is Left out and never brought back unasked.
 *   3. With no record of it, the card says what Works already holds
 *      that is plainly this row. That record is Matched to one you
 *      had: linked, then filled. A Question holds the row until the
 *      person answers it.
 *   4. With neither, the card makes the record through its app's
 *      own creation path, the link is written with what a later
 *      card wants from the row, and the row is Imported.
 *
 * Check is the same reading with every write off, so what it counts
 * is what Import will do. That holds because a pass remembers what
 * it has read (the names it met, the records it took), in a file
 * beside the staged one: a second row of the same name is Already in
 * Works in both readings, and a record one row took is never matched
 * by another.
 *
 * A run writes under NotificationSuppression, keeps its state in
 * ImportContext, works in chunks inside the client import's budget
 * and writes the row report the client import writes. When a run
 * that writes has read its last row, MoveCardRan is dispatched for
 * each of the card's lists. The card is an Importer, listed by its
 * app's importers() under the source's prefix and its list
 * (qb_customers), so ImportHandler's welcome and report read a run
 * of it as they read any import.
 *
 * A card that is no list (a trial balance set beside the ledger)
 * answers walksRows() false and reads its file whole in readWhole().
 */
abstract class AbstractMoveCard implements Importer
{
    public const BROUGHT = 'brought';
    public const ALREADY = 'already';
    public const MATCHED = 'matched';
    public const LEFT    = 'left';
    public const HELD    = 'held';
    public const ASKED   = 'asked';
    public const ERROR   = 'errors';

    /** What a row's outcome reads as once a file has been imported, on the page and in the row report. */
    public const OUTCOME_LABELS = [
        self::BROUGHT => 'Imported',
        self::ALREADY => 'Already in Works',
        self::MATCHED => 'Matched to one you had',
        self::LEFT    => 'Left out',
        self::HELD    => 'Still waiting',
        self::ASKED   => 'Still waiting for your answer',
        self::ERROR   => 'Not read',
    ];

    /**
     * The same outcomes as a check says them: nothing has been
     * written yet, so a row to import is not yet an imported one.
     */
    public const CHECK_LABELS = [
        self::BROUGHT => 'To import',
        self::ALREADY => 'Already in Works',
        self::MATCHED => 'Matches one you have',
        self::LEFT    => 'Left out',
        self::HELD    => 'Waiting for you',
        self::ASKED   => 'Waiting for your answer',
        self::ERROR   => 'Not read',
    ];

    /** The pass that reads and writes nothing, and the one that brings in. */
    public const PASS_CHECK = 'check';
    public const PASS_BRING = 'bring';

    /**
     * The three kinds of note the loop keeps for the page itself: a
     * row that waits for an answer, a row matched to a record Works
     * had, and a row that waits for something only the person can
     * give or do, with what that is. A card's own notes take other
     * kinds.
     */
    public const NOTE_QUESTION = 'question';
    public const NOTE_MATCH    = 'match';
    public const NOTE_WAIT     = 'wait';

    protected const CHUNK_BUDGET_SECONDS = 8.0;
    protected const READ_BATCH           = 50;

    /** How many of the things a pass noted for the card's panel are kept. */
    protected const NOTES_KEPT = 2000;

    private string $token = '';
    private bool $dry = true;

    /** @var array<string, array<string, string>> the person's answers, row key => field => value */
    private array $answers = [];

    /** @var array<string, mixed> */
    private array $options = [];

    /** @var array{seen: array<string, string>, taken: array<string, bool>, known: array} */
    private array $memory = ['seen' => [], 'taken' => [], 'known' => []];

    /** @var array<string, mixed> the run's state, for the hooks that note or report */
    private array $state = [];

    private string $rowKey = '';
    private int $rowNumber = 0;
    private int $noted = 0;

    // -- What the card is

    /** The product the card reads a file of: Move::QUICKBOOKS. */
    abstract public static function source(): string;

    /** The list the card brings in: 'customers'. */
    abstract public static function listKey(): string;

    abstract public static function label(): string;

    /** Where the card stands on the page; a later card may name what an earlier one brought. */
    abstract public static function order(): int;

    /** Null, or the sentence why the card cannot run yet. */
    public static function blocked(): ?string
    {
        return null;
    }

    /**
     * Where a blocked card sends the person: the label and address of
     * the one thing that opens it (Set up Books), or [] for none.
     *
     * @return array{label?: string, url?: string}
     */
    public static function unblock(): array
    {
        return [];
    }

    /**
     * What only the person can know before they start, key => the
     * sentence, drawn above the checklist with no tick: reconcile
     * every account in the old product first. Two cards that say
     * one thing give it one key.
     *
     * @return array<string, string>
     */
    public static function reminders(): array
    {
        return [];
    }

    /** Which export the card reads and where it is found, for the page's What to export. */
    public static function whatToExport(): string
    {
        return '';
    }

    /**
     * What the assistant's guide says of the card, in the card's own
     * words: what it brings in, what it leaves, what it asks. The
     * guide lists the cards a site has, so a card an edition does
     * not carry is not described (AI.md, Keeping the assistant true).
     * What to export, where a card says no more.
     */
    public static function guide(): string
    {
        return static::whatToExport();
    }

    /** The IIF list the card reads from a QuickBooks Desktop file ('CUST'), '' for none. */
    public static function iifList(): string
    {
        return '';
    }

    /** False for a card that is no list: it reads its file whole, in readWhole(), and has no Import. */
    public static function walksRows(): bool
    {
        return true;
    }

    /**
     * Whether the page lists each matched row beside the record it
     * matched, under the counts. False for a card whose own panel
     * already shows every match where the person can change it (the
     * chart's mapping table): a second list would say it twice, and
     * its advice, to change a name, is not how such a card is mended.
     */
    public static function listsMatches(): bool
    {
        return true;
    }

    /**
     * Whether the page lists the rows that wait under the counts,
     * each kind of wait with its reason and the rows it holds: a
     * count of rows waiting says nothing of what for, and a person
     * who cannot tell imports a file that then brings nothing in.
     * False for a card whose own panel already draws every waiting
     * row with the control that answers it (the bills' categories).
     */
    public static function listsWaiting(): bool
    {
        return true;
    }

    /** The outcome labels a pass is drawn and reported with: a check's, or an import's. */
    public static function labelsFor(string $pass): array
    {
        return $pass === self::PASS_CHECK ? self::CHECK_LABELS : self::OUTCOME_LABELS;
    }

    /**
     * The lists the card keeps links under: its own, and a second
     * where its file holds two (the credits beside the invoices).
     *
     * @return list<string>
     */
    public static function lists(): array
    {
        return [static::listKey()];
    }

    /** The card's id in its app's importers(): the source's prefix and the list. */
    final public static function importerId(): string
    {
        return Move::prefix(static::source()) . '_' . static::listKey();
    }

    /**
     * 0 to 100: how surely a file with these headers, or this IIF
     * list, is this card's. A file whose header row holds every
     * column the card expects is the card's, and more surely the
     * more of the file the card reads: its titled columns the card
     * has a field for, over all of them. A card that reads three
     * columns of a sheet of twenty is less sure of it than one that
     * reads eighteen, however many layouts either card knows.
     */
    public static function recognises(array $headers, string $ext): int
    {
        if ($ext === 'iif') {
            return static::iifList() !== '' && strtoupper((string) ($headers[0] ?? '')) === '!' . static::iifList() ? 100 : 0;
        }

        if (!static::isHeaderRow($headers)) {
            return 0;
        }

        $named  = count(array_filter(static::mapHeaders($headers)));
        $titled = count(array_filter($headers, static fn ($header): bool => trim((string) $header) !== ''));

        return Move::SURE + (int) round((100 - Move::SURE) * $named / max(1, $titled));
    }

    /**
     * What the file adds to the card's score where two cards read
     * the same headers: a few of its rows (an aging detail of
     * receivables and one of payables both say Name), or the title
     * lines a report prints above its header row (two trial balances
     * differ only in the day they are as of). 0 here.
     *
     * @param list<string>             $headers
     * @param list<array<int, string>> $samples the first rows under the header
     * @param list<array<int, string>> $above   the rows above it
     */
    public static function evidence(array $headers, array $samples, array $above = []): int
    {
        return 0;
    }

    /** Views of the card's own app, '' for none: its controls under the file, and its result. */
    public static function panel(): string
    {
        return '';
    }

    public static function resultView(): string
    {
        return '';
    }

    /**
     * What the card's panel is drawn with once a check has read the
     * file, and its result once a run has brought it in.
     *
     * @param array{token: string, counters: array<string, int>, notes: list<array>, state: array} $run
     */
    public static function panelData(array $run): array
    {
        return $run;
    }

    public static function resultData(array $run): array
    {
        return $run;
    }

    /**
     * Where the card stands, in one line: "212 imported, 3 matched
     * to ones you had, Nov 15, 2026", or '' when nothing of its lists
     * was ever imported.
     */
    public static function standing(): string
    {
        $counts  = ImportLinks::counts(static::source());
        $created = 0;
        $linked  = 0;
        $left    = 0;
        $last    = '';

        foreach (static::lists() as $list) {
            $created += $counts[$list]['created'] ?? 0;
            $linked  += $counts[$list]['linked'] ?? 0;
            $left    += $counts[$list]['left'] ?? 0;
            $last     = max($last, (string) ($counts[$list]['last'] ?? ''));
        }

        if ($created + $linked + $left === 0) {
            return '';
        }

        $parts = [number_format_i18n($created) . ' imported'];
        if ($linked > 0) {
            $parts[] = number_format_i18n($linked) . ' matched to ' . ($linked === 1 ? 'one' : 'ones') . ' you had';
        }
        if ($left > 0) {
            $parts[] = number_format_i18n($left) . ' left out';
        }
        if ($last !== '') {
            $parts[] = FormatUtils::date($last);
        }

        return implode(', ', $parts);
    }

    /**
     * A view of the card's own app drawn under its standing line on
     * every visit, '' for none: what an earlier run left that still
     * waits for the person (the reminders held on the invoices a run
     * brought in). The page takes it away once a new run's result is
     * drawn, which says the same of that run.
     */
    public static function standingView(): string
    {
        return '';
    }

    /** What standingView() is drawn with. */
    public static function standingData(): array
    {
        return [];
    }

    /**
     * The card's rows on the page's checklist, key => row, each
     * ticked from what Works holds and never from a visit. Two cards
     * that answer one key share a row, done when both are. A row's
     * note, where given, is the line under it that says why it is
     * open.
     *
     * @return array<string, array{label: string, complete: bool, order: int, note?: string}>
     */
    public static function checklist(): array
    {
        return [];
    }

    // -- The card's columns

    /** @return array<string, string> field key => label, the columns the card reads */
    abstract protected static function columns(): array;

    /**
     * Header as the file writes it, folded by Cells::header(), =>
     * field key. A column's own label and key always match; this is
     * for the names another product gives the column.
     *
     * @return array<string, string>
     */
    protected static function synonyms(): array
    {
        return [];
    }

    /** @return list<string> the fields a row of the file must name for the row to be the card's header */
    protected static function expects(): array
    {
        return [];
    }

    /** Whether a row of a sheet is this card's header row: it names every column the card expects. */
    public static function isHeaderRow(array $cells): bool
    {
        $expects = static::expects();

        return $expects !== [] && array_diff($expects, static::mapHeaders($cells)) === [];
    }

    /**
     * The columns a file must give the card, field key => label, for
     * the form a person picks columns on: it says what the list needs
     * and holds its button until each is picked.
     *
     * @return array<string, string>
     */
    public static function needed(): array
    {
        $needed = [];

        foreach (static::expects() as $key) {
            $needed[$key] = static::columns()[$key] ?? $key;
        }

        return $needed;
    }

    /**
     * The labels of the columns the card expects that a mapping does
     * not name: what a person is asked to pick before the card runs.
     *
     * @param array<int, string> $mapping
     * @return list<string>
     */
    public static function unmapped(array $mapping): array
    {
        $labels = [];

        foreach (array_diff(static::expects(), $mapping) as $key) {
            $labels[] = static::columns()[$key] ?? $key;
        }

        return $labels;
    }

    /**
     * Column index => the field it is read as, '' for a column the
     * card does not read; a field two columns name keeps the first.
     *
     * @param list<string> $headers
     * @return array<int, string>
     */
    public static function mapHeaders(array $headers): array
    {
        $map  = [];
        $seen = [];

        foreach (array_values($headers) as $index => $header) {
            $key = static::fieldFor((string) $header);

            if ($key !== '' && isset($seen[$key])) {
                $key = '';
            }

            $seen[$key]  = true;
            $map[$index] = $key;
        }

        return $map;
    }

    private static function fieldFor(string $header): string
    {
        $folded = Cells::header($header);

        foreach (static::columns() as $key => $label) {
            if ($folded === Cells::header($label) || $folded === str_replace('_', ' ', $key)) {
                return $key;
            }
        }

        return static::synonyms()[$folded] ?? '';
    }

    // -- Importer

    public function fields(): array
    {
        return static::columns();
    }

    public function fieldKeys(): array
    {
        return array_keys(static::columns());
    }

    public function hasField(string $key): bool
    {
        return isset(static::columns()[$key]);
    }

    public function autoMap(string $header): string
    {
        return static::fieldFor($header);
    }

    /**
     * A raw cell as a field value. A card overrides this for the
     * fields that are not text: a date, an amount, a yes or a no.
     */
    public function normalize(string $key, string $raw): array
    {
        $value = trim($raw);

        return ['value' => $value === '' ? null : $value, 'warning' => null];
    }

    /** No welcome follows a move unless a card's result offers one. */
    public function welcome(array $createdIds): int
    {
        return 0;
    }

    public function identityMatch(array $fields, int $excludeId): ?array
    {
        return null;
    }

    public function analyze(string $path, string $ext): array
    {
        $reader  = $this->makeReader($path, $ext);
        $headers = $reader->headers();
        $first   = $reader->rows(0, 1);
        $cells   = $first[0]['cells'] ?? [];
        $map     = static::mapHeaders($headers);

        $samples = [];
        foreach ($headers as $i => $header) {
            $samples[$i] = (string) ($cells[$i] ?? '');
        }

        return [
            'headers'   => $headers,
            'row_count' => $reader->count(),
            'samples'   => $samples,
            'automap'   => $map,
        ];
    }

    /**
     * A reader over a file as this card finds it: its own list of an
     * IIF file, or the table under the header row the card
     * recognises, else under the likeliest one.
     */
    public function makeReader(string $path, string $ext): RowReader
    {
        $ext = strtolower($ext);

        if ($ext === 'iif') {
            return new IifRowReader($path, static::iifList());
        }

        $sheet = self::sheet($path, $ext);

        return new ReportSheet(
            $sheet,
            ReportSheet::locate($sheet, [static::class, 'isHeaderRow']) ?? ReportSheet::guess($sheet)
        );
    }

    /** The sheet a staged file is, before anything says where its header is. */
    public static function sheet(string $path, string $ext): RowReader
    {
        return in_array(strtolower($ext), ['xlsx', 'ods'], true)
            ? new XlsxRowReader($path, $ext)
            : new CsvRowReader($path);
    }

    /** The reader a run reads through: the list or the header row its staging settled. */
    protected function readerFor(array $state): RowReader
    {
        $ext = strtolower((string) ($state['ext'] ?? ''));

        if ($ext === 'iif') {
            return new IifRowReader((string) $state['file'], (string) ($state['iif_list'] ?? static::iifList()));
        }

        return new ReportSheet(self::sheet((string) $state['file'], $ext), (int) ($state['header_row'] ?? 1));
    }

    /**
     * How many of a staged file's lines the loop counts as rows of
     * this card's list: the reader's rows less the empty lines and
     * the ones isRow() passes over. The page says this figure of a
     * file ("looks like Unpaid invoices, 6 rows"), so the counts a
     * check draws under it add up to it.
     *
     * @param array<string, mixed> $state the staged file: its path, its kind, its header row and its mapping
     */
    public function rowsIn(array $state): int
    {
        $reader  = $this->readerFor($state);
        $mapping = (array) ($state['mapping'] ?? []);
        $rows    = 0;
        $offset  = 0;

        do {
            $batch = $reader->rows($offset, 500);

            foreach ($batch as $row) {
                if (isset($row['error'])) {
                    $rows++;
                    continue;
                }

                $cells = (array) ($row['cells'] ?? []);
                if (array_filter($cells, static fn($c): bool => trim((string) $c) !== '') === []) {
                    continue;
                }

                if ($this->isRow($this->canonicalize($cells, $mapping)[0])) {
                    $rows++;
                }
            }

            $offset += count($batch);
        } while (count($batch) === 500);

        return $rows;
    }

    // -- The loop

    /**
     * Read rows from the run's offset until the budget or the file
     * ends, in the pass the state names, and answer how far it got.
     */
    public function runChunk(string $token, array $state): array
    {
        $this->token   = $token;
        $this->state   = $state;
        $this->dry     = ($state['pass'] ?? self::PASS_CHECK) !== self::PASS_BRING;
        $this->answers = (array) ($state['answers'] ?? []);
        $this->options = (array) ($state['options'] ?? []);
        $this->noted   = (int) ($state['noted'] ?? 0);

        $reader   = $this->readerFor($state);
        $offset   = (int) $state['offset'];
        $total    = (int) $state['total'];
        $counters = (array) $state['counters'];
        $created  = (array) ($state['created_ids'] ?? []);
        $start    = microtime(true);

        if ($offset === 0) {
            $this->memory = ['seen' => [], 'taken' => [], 'known' => $this->begin($reader, (array) $state['mapping'])];
        } else {
            $this->memory = $this->recall();
        }

        if (!$this->dry) {
            NotificationSuppression::suppress(true);
        }

        try {
            while ($offset < $total && (microtime(true) - $start) < static::CHUNK_BUDGET_SECONDS) {
                $rows = $reader->rows($offset, static::READ_BATCH);
                if ($rows === []) {
                    $offset = $total;
                    break;
                }

                foreach ($rows as $row) {
                    $this->readRow($row, (array) $state['mapping'], $counters, $created);
                    $offset++;

                    if ((microtime(true) - $start) >= static::CHUNK_BUDGET_SECONDS) {
                        break;
                    }
                }
            }
        } finally {
            if (!$this->dry) {
                NotificationSuppression::suppress(false);
            }
        }

        $this->remember();

        $state['offset']      = $offset;
        $state['counters']    = $counters;
        $state['created_ids'] = $created;
        $state['noted']       = $this->noted;
        $state['done']        = $offset >= $total;

        ImportContext::writeState($token, $state);

        if ($state['done'] && !$this->dry) {
            $this->ran($state, $counters);

            foreach (static::lists() as $list) {
                Events::dispatch(new MoveCardRan(static::source(), $list, $token));
            }
        }

        return [
            'offset'   => $offset,
            'total'    => $total,
            'done'     => $state['done'],
            'pass'     => $this->dry ? self::PASS_CHECK : self::PASS_BRING,
            'counters' => $counters,
        ];
    }

    /**
     * What a card that is no list reads from its file, for its
     * panel. Never asked of a card that walks rows.
     */
    public function readWhole(string $token, array $state): array
    {
        throw new RuntimeException('This card reads its file row by row.');
    }

    private function readRow(array $row, array $mapping, array &$counters, array &$created): void
    {
        $this->rowNumber = (int) ($row['row'] ?? 0);
        $this->rowKey    = '';

        if (isset($row['error'])) {
            $this->settle($counters, self::ERROR, (string) $row['error'], []);
            return;
        }

        $cells = (array) ($row['cells'] ?? []);

        // A fully empty line passes silently; offsets stay stable.
        if (array_filter($cells, static fn($c): bool => trim((string) $c) !== '') === []) {
            return;
        }

        [$fields, $warnings, $original] = $this->canonicalize($cells, $mapping);

        // A line a card says is no row of its list passes as an empty
        // one does.
        if (!$this->isRow($fields)) {
            return;
        }

        $name = trim($this->nameOf($fields));
        if ($name === '') {
            $this->settle($counters, self::ERROR, 'No name in the row', $original);
            return;
        }

        $list         = $this->listOf($fields);
        $this->rowKey = Fold::key($name);

        $reason = $this->leftOut($fields);
        if ($reason !== null) {
            $this->settle($counters, self::LEFT, $reason, $original);
            $this->observe($fields, self::LEFT, null);
            return;
        }

        $fingerprint = md5((string) wp_json_encode($this->sorted($fields)));
        $link        = $this->linkOf($list, $name);
        $seen        = $this->memory['seen'][$list . '|' . $this->rowKey] ?? null;

        // A row the person leaves out, or one this site has no place
        // for, is written down so a second run leaves it out as well.
        // A row that was brought in is past leaving out.
        $left = $link === null || $link->isLeft() ? $this->leaves($fields, $link) : null;
        if ($left !== null) {
            if (!$this->dry) {
                $this->writeLink($list, $name, $left['record'], ImportLink::OUTCOME_LEFT, $fingerprint, $left['carried']);
            }
            $this->memory['seen'][$list . '|' . $this->rowKey] = self::LEFT;
            $this->settle($counters, self::LEFT, $left['reason'], $original);
            $this->observe($fields, self::LEFT, $left['record']);
            return;
        }

        // The same name earlier in this file: a run would have written
        // its link by now, so a check answers as the run will.
        if ($seen !== null && $seen !== self::LEFT && ($link === null || $link->isLeft())) {
            $this->settle($counters, self::ALREADY, 'The same name is earlier in this file', $original);
            $this->observe($fields, self::ALREADY, null);
            return;
        }

        if ($link !== null && !$link->isLeft()) {
            $record = $link->target();

            if ($record !== null && $record->isDeleted()) {
                $this->settle($counters, self::LEFT, 'In the trash. Restore it there to have it back.', $original);
                $this->observe($fields, self::LEFT, $record);
                return;
            }

            if ($record !== null) {
                $filled = false;
                if (!$this->dry) {
                    if ((string) $link->fingerprint !== $fingerprint) {
                        $filled = $this->fill($record, $fields, $warnings);
                    }
                    $this->touchLink($link, $fingerprint, $this->carried($fields));
                }
                $reason = implode('. ', array_filter([
                    $seen !== null ? 'The same name is earlier in this file' : '',
                    $filled ? 'Filled what was blank' : '',
                ]));

                $this->take($record);
                $this->memory['seen'][$list . '|' . $this->rowKey] = self::ALREADY;
                $this->settle($counters, self::ALREADY, $reason, $original, $warnings);
                $this->observe($fields, self::ALREADY, $record);
                return;
            }

            // Deleted for good since it was brought in.
            if (!$this->dry && !$link->isForgotten()) {
                $this->forgetLink($link);
            }
            if (empty($this->options['again'])) {
                $counters['gone'] = (int) ($counters['gone'] ?? 0) + 1;
                $this->settle($counters, self::LEFT, 'Imported before and since deleted', $original);
                $this->observe($fields, self::LEFT, null);
                return;
            }
        }

        // The row is about to be matched or made: what only the person
        // can give is asked for now, and not of a row already in Works.
        $need = $this->needs($fields);
        if ($need !== null) {
            // What a row waits for is said on the page, with the row:
            // the count alone does not tell a person what to do next.
            if (static::listsWaiting()) {
                $this->note(self::NOTE_WAIT, ['name' => $this->said($fields), 'reason' => $need]);
            }
            $this->settle($counters, self::HELD, $need, $original);
            $this->observe($fields, self::HELD, null);
            return;
        }

        $existing = $this->existing($fields);

        if ($existing instanceof Question) {
            $answer = (string) ($this->answer()['same'] ?? '');

            if ($this->taken($existing->record)) {
                $existing = null;
            } elseif ($answer === Question::SAME) {
                $existing = $existing->record;
            } elseif ($answer === Question::ANEW) {
                $existing = null;
            } else {
                $this->note(self::NOTE_QUESTION, [
                    'name'    => $name,
                    'text'    => $existing->text,
                    'record'  => $existing->record->displayTitle(),
                    'details' => $existing->details,
                ]);
                $this->settle($counters, self::ASKED, $existing->text, $original);
                $this->observe($fields, self::ASKED, $existing->record);
                return;
            }
        }

        if ($existing instanceof AbstractModel && !$this->taken($existing)) {
            if (!$this->dry) {
                $this->fill($existing, $fields, $warnings);
                $this->writeLink($list, $name, $existing, ImportLink::OUTCOME_LINKED, $fingerprint, $this->carried($fields));
            }
            $this->take($existing);
            $this->memory['seen'][$list . '|' . $this->rowKey] = self::MATCHED;
            // Which record a row was matched to is said on the page,
            // in a check as in a run, before a person takes it on trust.
            if (static::listsMatches()) {
                $this->note(self::NOTE_MATCH, ['name' => $name, 'record' => $existing->displayTitle()]);
            }
            $this->settle($counters, self::MATCHED, $existing->displayTitle(), $original, $warnings);
            $this->observe($fields, self::MATCHED, $existing);
            return;
        }

        if ($this->dry) {
            $this->memory['seen'][$list . '|' . $this->rowKey] = self::BROUGHT;
            $this->settle($counters, self::BROUGHT, '', $original, $warnings);
            $this->observe($fields, self::BROUGHT, null);
            return;
        }

        $record = $this->create($fields, $warnings);
        if ($record === null) {
            $this->settle($counters, self::ERROR, $warnings !== [] ? implode('; ', $warnings) : 'The record could not be saved', $original);
            return;
        }

        $this->writeLink($list, $name, $record, ImportLink::OUTCOME_CREATED, $fingerprint, $this->carried($fields));
        $this->take($record);
        $this->memory['seen'][$list . '|' . $this->rowKey] = self::BROUGHT;
        $created[] = (int) $record->id;

        $this->settle($counters, self::BROUGHT, '', $original, $warnings);
        $this->observe($fields, self::BROUGHT, $record);
    }

    /**
     * Cells to the card's fields, each through its normalizer.
     *
     * @return array{0: array<string, mixed>, 1: string[], 2: array<string, string>}
     */
    private function canonicalize(array $cells, array $mapping): array
    {
        $fields   = [];
        $warnings = [];
        $original = [];

        foreach ($mapping as $index => $key) {
            if ($key === '' || !$this->hasField((string) $key) || isset($original[$key])) {
                continue;
            }

            $raw = trim((string) ($cells[$index] ?? ''));
            if ($raw === '') {
                continue;
            }

            $original[$key] = $raw;
            $result         = $this->normalize((string) $key, $raw);

            if ($result['warning'] !== null) {
                $warnings[] = $result['warning'];
            }
            if ($result['value'] !== null) {
                $fields[$key] = $result['value'];
            }
        }

        return [$fields, $warnings, $original];
    }

    private function sorted(array $fields): array
    {
        ksort($fields, SORT_STRING);

        return $fields;
    }

    /** Count a row's outcome and write its line of the report, with a line more for each warning. */
    private function settle(array &$counters, string $outcome, string $reason, array $original, array $warnings = []): void
    {
        $counters[$outcome] = (int) ($counters[$outcome] ?? 0) + 1;

        // Rows that came in clean and rows already there fill a report
        // nobody reads; the report lists what a person may act on.
        if ($reason !== '' || !in_array($outcome, [self::BROUGHT, self::ALREADY], true)) {
            $this->report(self::labelsFor($this->dry ? self::PASS_CHECK : self::PASS_BRING)[$outcome], $reason, $original);
        }

        foreach ($warnings as $warning) {
            $counters['warnings'] = (int) ($counters['warnings'] ?? 0) + 1;
            $this->report('Warning', $warning, $original);
        }
    }

    /** Append one ndjson line to the run's private sidecar, the client import's row report. */
    private function report(string $level, string $reason, array $original): void
    {
        $line = wp_json_encode([
            'row'    => $this->rowNumber,
            'level'  => $level,
            'reason' => $reason,
            'values' => $original,
        ]);

        file_put_contents((string) $this->state['errors_path'], $line . "\n", FILE_APPEND);
    }

    // -- What a pass remembers

    private function recall(): array
    {
        $path   = (string) $this->state['file'] . '.pass';
        $memory = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($memory) ? $memory + ['seen' => [], 'taken' => [], 'known' => []] : ['seen' => [], 'taken' => [], 'known' => []];
    }

    private function remember(): void
    {
        file_put_contents((string) $this->state['file'] . '.pass', (string) wp_json_encode($this->memory));
    }

    /** Whether an earlier row of this pass was linked or matched to a record, or made it. */
    protected function taken(AbstractModel $record): bool
    {
        return isset($this->memory['taken'][get_class($record) . ':' . (int) $record->id]);
    }

    private function take(AbstractModel $record): void
    {
        $this->memory['taken'][get_class($record) . ':' . (int) $record->id] = true;
    }

    // -- What the hooks may ask

    /** The person's answer for the row being read: field => value, [] when they gave none. */
    protected function answer(): array
    {
        return (array) ($this->answers[$this->rowKey] ?? []);
    }

    /**
     * What the person said of the whole file: 'again', bring in what
     * was deleted, or the answer to a card's own question of the
     * file, posted under _run by a control marked data-move-key
     * "_run" (MOVE.md, A card's own panel). Null where nothing was
     * said.
     */
    protected function option(string $key): mixed
    {
        return $this->options[$key] ?? null;
    }

    /** True while the pass only checks. */
    protected function checking(): bool
    {
        return $this->dry;
    }

    /** The run's token, which every link the run touches carries. */
    protected function runToken(): string
    {
        return $this->token;
    }

    /** What begin() learned from the whole file. */
    protected function known(): array
    {
        return (array) $this->memory['known'];
    }

    /** The key the row being read is known by: the md5 of its folded name. */
    protected function rowKey(): string
    {
        return $this->rowKey;
    }

    /**
     * Keep something about the row for the card's panel or result: a
     * sub-customer's name, a bundle, a credit and its choice. Kept in
     * a file beside the staged one, the first NOTES_KEPT of a pass.
     * kind, key and row are the note's own: a card names its data
     * otherwise, since those three are never overwritten.
     */
    protected function note(string $kind, array $data): void
    {
        if ($this->noted >= static::NOTES_KEPT) {
            return;
        }

        $this->noted++;

        file_put_contents(
            (string) $this->state['file'] . '.found',
            wp_json_encode(['kind' => $kind, 'key' => $this->rowKey, 'row' => $this->rowNumber] + $data) . "\n",
            FILE_APPEND
        );
    }

    /**
     * What a pass noted, in the order it read the file.
     *
     * @return list<array<string, mixed>>
     */
    public static function notes(array $state): array
    {
        $path = (string) ($state['file'] ?? '') . '.found';
        if (!is_file($path)) {
            return [];
        }

        $notes = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $note = json_decode($line, true);
            if (is_array($note)) {
                $notes[] = $note;
            }
        }

        return $notes;
    }

    /**
     * What begin() learned from the whole file, for the card's panel
     * and result, which are drawn outside a pass.
     */
    public static function knownOf(array $state): array
    {
        $path   = (string) ($state['file'] ?? '') . '.pass';
        $memory = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($memory) ? (array) ($memory['known'] ?? []) : [];
    }

    // -- The record of the move, as this card keeps it

    /**
     * The link a name has in one of the card's lists. Core's record
     * by default; a card that keeps its own (Books' chart, whose
     * mapping is also a decision a person edits) answers from there.
     */
    protected function linkOf(string $list, string $name): ?ImportLink
    {
        return ImportLinks::find(static::source(), $list, $name);
    }

    protected function writeLink(string $list, string $name, AbstractModel $record, string $outcome, string $fingerprint, array $carried): void
    {
        ImportLinks::record(static::source(), $list, $name, $record, $outcome, $fingerprint, $carried, $this->token);
    }

    protected function touchLink(ImportLink $link, string $fingerprint, array $carried): void
    {
        ImportLinks::touch($link, $fingerprint, $carried, $this->token);
    }

    /** The link's record is gone for good: its name goes with it. */
    protected function forgetLink(ImportLink $link): void
    {
        ImportLinks::forget((string) $link->target_type, (int) $link->target_id);
    }

    // -- What a card says

    /** The row's name in the source, from its mapped fields. */
    abstract protected function nameOf(array $fields): string;

    /**
     * What the page calls a row where it lists one that waits: the
     * row's name unless the card has a plainer way to say it (an
     * invoice by its number and its customer).
     */
    protected function said(array $fields): string
    {
        return trim($this->nameOf($fields));
    }

    /**
     * Whether the cells are a row of this card's list at all. A report
     * lays out more than its rows: a section's heading in a column the
     * header names, a line that only labels the block under it. A card
     * that reads a report answers false for those, and the line passes
     * as an empty one does: not counted, not noted and not written
     * down, in a check as in a run. A row the card reads and leaves
     * out is leftOut()'s, which says why.
     */
    protected function isRow(array $fields): bool
    {
        return true;
    }

    /** What Works already holds that is plainly this row: the record, a Question for the person, or null. */
    abstract protected function existing(array $fields): AbstractModel|Question|null;

    /** Makes the record through its app's own creation path. */
    abstract protected function create(array $fields, array &$warnings): ?AbstractModel;

    /** Fills the record's blanks from the row; true when it wrote. */
    abstract protected function fill(AbstractModel $record, array $fields, array &$warnings): bool;

    /** What a later card wants from this row, kept on its link. */
    protected function carried(array $fields): array
    {
        return [];
    }

    /** The list the row's link is kept under: the card's own, unless its file holds two. */
    protected function listOf(array $fields): string
    {
        return static::listKey();
    }

    /**
     * Null, or the sentence why the row is not the card's to bring
     * in and no record is kept of it: a bundle, a row of a type the
     * card does not read, an invoice whose customer Works does not
     * have yet.
     */
    protected function leftOut(array $fields): ?string
    {
        return null;
    }

    /**
     * Null, or the sentence of what the row needs from the person
     * before it can come in: a category for a bill. Asked of a row
     * that is about to be matched or made, never of one already in
     * Works or one the person left out.
     */
    protected function needs(array $fields): ?string
    {
        return null;
    }

    /**
     * Null, or the row left out with a record kept of the choice: the
     * record it belongs to (a credit's client), the sentence for the
     * report, and what the link carries (the amount, what the source
     * called it, and why: ImportLink::LEFT_CHOICE or LEFT_UNAVAILABLE).
     * $link is the row's link where it has one, so a row left out
     * before stays out until the person says otherwise.
     *
     * @return ?array{record: AbstractModel, reason: string, carried: array}
     */
    protected function leaves(array $fields, ?ImportLink $link): ?array
    {
        return null;
    }

    /**
     * What the card learns from the whole file before its first row
     * (the emails two customers share), kept for the pass and handed
     * back by known().
     */
    protected function begin(RowReader $reader, array $mapping): array
    {
        return [];
    }

    /**
     * Called once a row is settled, in a check and in a run, with its
     * outcome and its record where there is one: where a card notes
     * what its panel or its result lists.
     */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
    }

    /** Called once when a run that writes has read its last row: where a card logs the run. */
    protected function ran(array $state, array $counters): void
    {
    }
}

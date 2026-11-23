<?php
// src/ImportExport/Readers/ReportSheet.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

use RuntimeException;

/**
 * A table whose header is not its first row (MOVE.md, Readers): a
 * report another product exported, with its title lines above the
 * header, a total under each group and under the whole, and the
 * group's name on a line of its own. It wraps the CSV and
 * spreadsheet readers, which take the first row for the header, and
 * answers the table inside: the header row it is told, the rows
 * under it with the blank rows and the total rows dropped, and each
 * group's heading handed to the rows under it in a last column,
 * GROUP ("31 - 60 days past due" on an aging detail).
 *
 * A heading is told from a row of data by where it sits: a report
 * prints it in the column the header row leaves unnamed, alone on
 * its line. A list with every column named therefore has no
 * headings, and a row that holds a name and nothing else stays a
 * row. A total is a line that reads Total, Total for something, or
 * Total and the heading above it; a customer called Total Lawn Care
 * is none of the three. The line a report ends on, when it was run
 * and on which basis, is no row either: it stands alone under the
 * table, in a column the header may well name.
 *
 * A sheet read through here is small, a list or a report, so it is
 * read whole on first use; the row a line is reported under is the
 * sheet's own, the one a person finds in the file.
 */
final class ReportSheet implements RowReader
{
    public const GROUP = 'Group';

    /** How far down a sheet the header row is looked for. */
    private const DEPTH = 40;

    private RowReader $source;
    private int $headerRow;

    /** @var string[]|null */
    private ?array $headers = null;

    /** @var array<int, array{row: int, cells: string[]}> */
    private array $rows = [];

    /**
     * @param int $headerRow the header's row in the sheet, counted from 1
     */
    public function __construct(RowReader $source, int $headerRow)
    {
        $this->source    = $source;
        $this->headerRow = max(1, $headerRow);
    }

    /**
     * The first row, among the sheet's first few, that $isHeader says
     * is the header, counted from 1; null when none is.
     *
     * @param callable(string[]): bool $isHeader
     */
    public static function locate(RowReader $source, callable $isHeader): ?int
    {
        foreach (self::top($source) as $row => $cells) {
            if ($isHeader($cells)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The row most likely to be the header of a sheet nothing
     * recognises: the first that names two columns or more and has a
     * row as wide within the three under it, since a report prints a
     * group's heading, alone on its line, before the group's rows.
     * The first row when none is.
     */
    public static function guess(RowReader $source): int
    {
        $top   = self::top($source);
        $width = static fn(array $cells): int => count(array_filter($cells, static fn(string $c): bool => $c !== ''));

        foreach ($top as $row => $cells) {
            if ($width($cells) < 2) {
                continue;
            }

            foreach ([1, 2, 3] as $under) {
                if ($width($top[$row + $under] ?? []) >= 2) {
                    return $row;
                }
            }
        }

        return 1;
    }

    /**
     * The sheet's first rows as they stand, row number => cells.
     *
     * @return array<int, string[]>
     */
    public static function top(RowReader $source): array
    {
        $top = [1 => self::clean($source->headers())];

        foreach ($source->rows(0, self::DEPTH - 1) as $row) {
            $top[(int) $row['row'] + 1] = self::clean($row['cells'] ?? []);
        }

        return $top;
    }

    public function headers(): array
    {
        $this->load();

        return $this->headers;
    }

    public function count(): int
    {
        $this->load();

        return count($this->rows);
    }

    public function rows(int $offset, int $limit): array
    {
        $this->load();

        return array_slice($this->rows, $offset, $limit);
    }

    // -- Internals

    private function load(): void
    {
        if ($this->headers !== null) {
            return;
        }

        $header  = null;
        $group   = '';
        $unnamed = [];

        foreach ($this->sheet() as $row => $cells) {
            if ($row < $this->headerRow) {
                continue;
            }

            if ($row === $this->headerRow) {
                $header  = $cells;
                $unnamed = array_keys(array_filter($cells, static fn(string $c): bool => $c === ''));
                continue;
            }

            $filled = array_keys(array_filter($cells, static fn(string $c): bool => $c !== ''));
            if ($filled === []) {
                continue;
            }

            $first = $cells[$filled[0]];
            if (self::isTotal($first, $group)) {
                continue;
            }

            if (count($filled) === 1 && self::isFooter($first)) {
                continue;
            }

            if (count($filled) === 1 && in_array($filled[0], $unnamed, true)) {
                $group = $first;
                continue;
            }

            $cells   = array_slice(array_pad($cells, count($header), ''), 0, count($header));
            $cells[] = $group;

            $this->rows[] = ['row' => $row, 'cells' => $cells];
        }

        if ($header === null) {
            throw new RuntimeException('The file has no header row.');
        }

        $this->headers   = $header;
        $this->headers[] = self::GROUP;
    }

    /**
     * Every row of the sheet, numbered from 1 as the file has them.
     *
     * @return iterable<int, string[]>
     */
    private function sheet(): iterable
    {
        yield 1 => self::clean($this->source->headers());

        $offset = 0;
        do {
            $batch = $this->source->rows($offset, 500);

            foreach ($batch as $row) {
                yield (int) $row['row'] + 1 => self::clean($row['cells'] ?? []);
            }

            $offset += count($batch);
        } while (count($batch) === 500);
    }

    private static function isTotal(string $first, string $group): bool
    {
        return strcasecmp($first, 'Total') === 0
            || stripos($first, 'Total for ') === 0
            || ($group !== '' && strcasecmp($first, 'Total ' . $group) === 0);
    }

    /**
     * The line a report is signed off with, alone on its row: the
     * basis and nothing else, or a clock time beside the day it was
     * run ("Sunday, Nov 15, 2026 08:15:06 PM GMT-8 - Accrual Basis").
     * A name holds no time of day, so a customer called Sunday Brunch
     * Club stays a row.
     */
    private static function isFooter(string $cell): bool
    {
        if (preg_match('/^(accrual|cash) basis$/i', $cell)) {
            return true;
        }

        return preg_match('/\b\d{1,2}:\d{2}(:\d{2})?\b/', $cell) === 1
            && preg_match('/\b(19|20)\d{2}\b/', $cell) === 1
            && preg_match('/\b(AM|PM|GMT|UTC|(mon|tues|wednes|thurs|fri|satur|sun)day)\b/i', $cell) === 1;
    }

    /** @return string[] */
    private static function clean(array $cells): array
    {
        return array_map(static fn($c): string => trim((string) $c), array_values($cells));
    }
}

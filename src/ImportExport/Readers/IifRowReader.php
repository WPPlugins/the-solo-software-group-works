<?php
// src/ImportExport/Readers/IifRowReader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

use RuntimeException;

/**
 * One list of a QuickBooks Desktop IIF file (MOVE.md, Readers).
 *
 * An IIF file is tab-separated text holding several lists one after
 * another. A list is declared by a line that opens with "!" and its
 * name (!ACCNT, !CUST, !VEND, !INVITEM), whose cells are the
 * columns, and its records are the lines that open with the name
 * alone. One file may therefore feed four cards, and lists() says
 * which it holds before anything is staged against one.
 *
 * The header row keeps its first cell, the "!NAME" marker, and each
 * record its own, so the cells stay aligned with the headers and a
 * card recognises its list by that first header. QuickBooks writes
 * the file in the Windows code page; Utf8File converts it once.
 */
final class IifRowReader implements RowReader
{
    /** The lists a move reads, by the name each of their record lines opens with. */
    public const LISTS = ['ACCNT', 'CUST', 'VEND', 'INVITEM'];

    private string $list;

    /** @var string[] */
    private array $headers = [];

    /** @var array<int, string[]> */
    private array $records = [];

    public function __construct(string $path, string $list)
    {
        $this->list = strtoupper(ltrim($list, '!'));

        foreach (self::lines($path) as $cells) {
            $marker = strtoupper($cells[0] ?? '');

            if ($marker === '!' . $this->list && $this->headers === []) {
                $this->headers    = $cells;
                $this->headers[0] = '!' . $this->list;
                continue;
            }

            if ($marker === $this->list && $this->headers !== []) {
                $this->records[] = $cells;
            }
        }

        if ($this->headers === []) {
            throw new RuntimeException('The file does not hold that list.');
        }
    }

    /**
     * The lists a file holds that a move reads, each with its record
     * count; a list declared with no records is left out.
     *
     * @return array<string, int>
     */
    public static function lists(string $path): array
    {
        $declared = [];
        $counts   = [];

        foreach (self::lines($path) as $cells) {
            $marker = strtoupper($cells[0] ?? '');

            if (str_starts_with($marker, '!')) {
                $declared[substr($marker, 1)] = true;
                continue;
            }

            if (isset($declared[$marker]) && in_array($marker, self::LISTS, true)) {
                $counts[$marker] = ($counts[$marker] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function count(): int
    {
        return count($this->records);
    }

    public function rows(int $offset, int $limit): array
    {
        $rows = [];

        foreach (array_slice($this->records, $offset, $limit) as $i => $cells) {
            $rows[] = ['row' => $offset + $i + 1, 'cells' => $cells];
        }

        return $rows;
    }

    // -- Internals

    /**
     * The file's lines as cells, blank lines dropped. A list file is
     * small, so it is read whole; a cell QuickBooks quoted loses its
     * quotes, a doubled quote inside one becoming a single quote.
     *
     * @return array<int, string[]>
     */
    private static function lines(string $path): array
    {
        $text = (string) file_get_contents(Utf8File::path($path));
        $rows = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $rows[] = array_map(static function (string $cell): string {
                $cell = trim($cell);

                if (strlen($cell) >= 2 && $cell[0] === '"' && substr($cell, -1) === '"') {
                    $cell = str_replace('""', '"', substr($cell, 1, -1));
                }

                return $cell;
            }, explode("\t", $line));
        }

        return $rows;
    }
}

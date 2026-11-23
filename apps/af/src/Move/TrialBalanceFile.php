<?php
// src/Move/TrialBalanceFile.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Readers\ReportSheet;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A trial balance as another product exports one (modules/setup.md
 * 5): the day it is as of, the basis it was run on, and a row an
 * account with its debit or its credit. The Opening balances card and
 * the comparison both read one, each through the chart's mappings.
 *
 * The report prints the account in a column its header row leaves
 * unnamed, the day above the header (QuickBooks Online in a title
 * line, "As of December 31, 2025", or a period whose last day it is;
 * QuickBooks Desktop as the title of its two columns), and the basis
 * in a line of its own. Nothing here asks the chart anything: a row
 * is a name and an amount, debits above zero.
 *
 * A trial balance balances, and QuickBooks' own always does. One
 * whose two columns disagree was cut or changed after it was
 * exported, and whoever read it would have to make the difference
 * up: fault() is the sentence both cards refuse it with.
 */
final class TrialBalanceFile
{
    /** How many rows of a trial balance are read: a chart many times the largest a small business keeps. */
    private const ROWS = 5000;

    /** "As of December 31, 2025": what follows the two words. */
    private const AS_OF = '/\bas of\s+(.+)$/i';

    /** A period, "January 1 - December 31, 2025" or "January through December 2025": what follows the dash or the word. */
    private const PERIOD = '/(?:\s[-\x{2013}\x{2014}]\s|\bthrough\b|\bto\b)\s*([^-\x{2013}\x{2014}]+)$/iu';

    /** A date at the start of a line that goes on: "December 31, 2025 (Cash Basis)". */
    private const DATE_FIRST = '/^(?:[A-Za-z]{3,9} \d{1,2}, \d{2,4}|\d{1,2} [A-Za-z]{3,9},? \d{4}|\d{1,4}[\/.-]\d{1,2}[\/.-]\d{2,4}|[A-Za-z]{3,9} \d{4})/';

    /** The shapes core's Cells::date() does not read: a year of two digits, as Desktop titles a column, and a comma after the month. */
    private const SHAPES = ['M j, y', 'F j, y', 'j F, Y', 'j M, Y'];

    /** How many cells that could not be read as an amount a refusal names. */
    private const UNREAD_NAMED = 3;

    /** @var list<array{name: string, net: Money, row: int}> */
    private array $rows = [];

    /** The Debit column and the Credit column, each added up over the account rows. */
    private Money $debits;

    private Money $credits;

    /** @var list<array{name: string, cell: string}> the cells of the two columns that hold a figure and read as no amount */
    private array $unread = [];

    private ?string $asOf = null;

    private string $basis = '';

    /**
     * Read the file a run staged, through the header row and the
     * columns its staging settled.
     *
     * @param array<string, mixed> $state the run's state: file, ext, header_row, mapping
     */
    public static function fromState(array $state): self
    {
        $ext      = strtolower((string) ($state['ext'] ?? ''));
        $sheet    = AbstractMoveCard::sheet((string) ($state['file'] ?? ''), $ext);
        $header   = max(1, (int) ($state['header_row'] ?? 1));
        $at       = array_flip(array_filter(array_map('strval', (array) ($state['mapping'] ?? []))));
        $currency = AfSettings::currency();
        $file     = new self();

        $file->debits  = Money::ofMinor(0, $currency);
        $file->credits = Money::ofMinor(0, $currency);

        // The title lines sit above the header; the basis may be said
        // there or in the line the report closes with.
        $top   = ReportSheet::top($sheet);
        $above = array_values(array_filter($top, static fn(int $number): bool => $number < $header, ARRAY_FILTER_USE_KEY));

        $file->asOf = self::dayAmong($above, $top[$header] ?? []);

        foreach ($top as $cells) {
            foreach ($cells as $cell) {
                $file->basis = $file->basis !== '' ? $file->basis : self::basisIn((string) $cell);
            }
        }

        $table  = new ReportSheet($sheet, $header);
        $nameAt = $at['account'] ?? self::unnamed($table->headers(), $at);

        if ($file->basis === '') {
            foreach ($sheet->rows(0, self::ROWS) as $row) {
                foreach ((array) ($row['cells'] ?? []) as $cell) {
                    $file->basis = $file->basis !== '' ? $file->basis : self::basisIn((string) $cell);
                }
            }
        }

        foreach ($table->rows(0, self::ROWS) as $row) {
            $cells = (array) ($row['cells'] ?? []);
            $name  = trim((string) ($cells[$nameAt] ?? ''));

            if ($name === '' || Cells::header($name) === 'total') {
                continue;
            }

            $debit  = $file->amountIn($name, (string) ($cells[$at['debit'] ?? -1] ?? ''), $currency);
            $credit = $file->amountIn($name, (string) ($cells[$at['credit'] ?? -1] ?? ''), $currency);

            $file->debits  = $file->debits->plus($debit);
            $file->credits = $file->credits->plus($credit);
            $file->rows[]  = [
                'name' => $name,
                'net'  => $debit->minus($credit),
                'row'  => (int) ($row['row'] ?? 0),
            ];
        }

        return $file;
    }

    /**
     * A cell of the Debit or the Credit column as money, nothing for
     * an empty one. A cell that holds a figure and still reads as no
     * amount ("12,00O.00", "1,200.00*") is remembered with its
     * account, since a figure dropped would leave the columns apart; a
     * dash or a word that stands for nothing is nothing.
     */
    private function amountIn(string $name, string $cell, string $currency): Money
    {
        $read = Cells::amount($cell);

        if ($read === null && preg_match('/\d/', $cell) === 1) {
            $this->unread[] = ['name' => $name, 'cell' => trim($cell)];
        }

        return Money::fromDecimal($read ?? '0.00', $currency);
    }

    /** @return list<array{name: string, net: Money, row: int}> each account's debits less its credits */
    public function rows(): array
    {
        return $this->rows;
    }

    /** The day the report is as of, Y-m-d, or null where its title does not say. */
    public function asOf(): ?string
    {
        return $this->asOf;
    }

    /** accrual or cash, as the report says; '' where it says neither. */
    public function basis(): string
    {
        return $this->basis;
    }

    /**
     * Why the file cannot be read as a trial balance, '' when it can.
     * Its debits and its credits, added up over the account rows, are
     * not the same figure: the sentence gives both totals and how far
     * apart they are. The file's own Total line is no row, so a total
     * that was typed over does not hide rows that disagree. Or a cell
     * of the two columns holds a figure that reads as no amount, which
     * is named with its account whether the rest balances or not,
     * since the figure would be left out.
     */
    public function fault(): string
    {
        $apart    = $this->debits->minus($this->credits);
        $currency = $this->debits->currency();
        $shown    = static fn(Money $money): string => FormatUtils::currency($money->toDecimal(), $currency);

        $said = $apart->isZero()
            ? ''
            : 'This trial balance does not balance: its debits come to ' . $shown($this->debits)
                . ' and its credits to ' . $shown($this->credits) . ', '
                . $shown($apart->isNegative() ? $apart->negate() : $apart) . ' apart. ';

        if ($this->unread !== []) {
            $count = count($this->unread);
            $named = array_map(
                static fn(array $cell): string => '"' . $cell['cell'] . '" for ' . $cell['name'],
                array_slice($this->unread, 0, self::UNREAD_NAMED)
            );

            return $said . ($count === 1 ? 'One amount in this file could not be read: ' : $count . ' amounts in this file could not be read: ')
                . implode(', ', $named) . ($count > count($named) ? ', and ' . ($count - count($named)) . ' more' : '')
                . '. Correct ' . ($count === 1 ? 'it' : 'them') . ' in the file, or export the report again.';
        }

        return $said === ''
            ? ''
            : $said . 'A trial balance from QuickBooks always balances, so a row of this file was cut or changed. Export the report again and use that file.';
    }

    /**
     * The day a report is as of, from the rows above its header row:
     * what tells an opening trial balance from one to compare before
     * the file is staged against a card, and what each card then
     * holds the file to.
     *
     * QuickBooks Online says it in a title line, "As of December 31,
     * 2025", or names a period whose last day it is. A file saved
     * again without its quotes has that line cut in two at the comma,
     * so a row is also read whole. QuickBooks Desktop prints the day
     * as the title of its two columns, in the line just above Debit
     * and Credit. A date anywhere else among the title lines is the
     * day the report was run, and is never taken for the day it is
     * as of.
     *
     * @param list<array<int, string>> $above   the rows above the header, in the file's order
     * @param array<int, string>       $headers the header row's cells
     */
    public static function dayAmong(array $above, array $headers = []): ?string
    {
        $lines = [];
        foreach ($above as $cells) {
            $filled = self::filled((array) $cells);

            array_push($lines, ...array_values($filled));
            if (count($filled) > 1) {
                $lines[] = implode(', ', $filled);
            }
        }

        foreach ([self::AS_OF, self::PERIOD] as $pattern) {
            foreach ($lines as $line) {
                $day = preg_match($pattern, $line, $m) === 1 ? self::day($m[1]) : null;
                if ($day !== null) {
                    return $day;
                }
            }
        }

        return self::columnTitle($above, $headers);
    }

    // -- Reading the title lines

    /**
     * The day the two columns are titled with: the last line above
     * the header that holds anything, where it holds one date and
     * nothing else, over a column the header names.
     *
     * @param list<array<int, string>> $above
     * @param array<int, string>       $headers
     */
    private static function columnTitle(array $above, array $headers): ?string
    {
        $named = self::filled($headers);

        foreach (array_reverse($above) as $cells) {
            $filled = self::filled((array) $cells);
            if ($filled === []) {
                continue;
            }

            $days = array_values(array_unique(array_map(static fn(string $cell): string => (string) self::day($cell, false), $filled)));

            return count($days) === 1 && $days[0] !== '' && array_intersect_key($filled, $named) !== [] ? $days[0] : null;
        }

        return null;
    }

    /**
     * A date as a report's title writes one: however it is cased,
     * with the full stop a short month may carry, and with whatever
     * the line says after it. A month and a year is that month's last
     * day, where $month allows one.
     */
    private static function day(string $text, bool $month = true): ?string
    {
        $text = (string) preg_replace(['/\s+/', '/\b([A-Za-z]{3,9})\./', '/\s*,\s*/'], [' ', '$1', ', '], $text);
        $text = ucwords(strtolower(trim($text, " \t.,;:\"'")));

        $tries = [$text];
        if (preg_match(self::DATE_FIRST, $text, $m) === 1 && $m[0] !== $text) {
            $tries[] = $m[0];
        }

        foreach ($tries as $try) {
            $date = Cells::date($try);
            if ($date !== null) {
                return $date;
            }

            foreach (self::SHAPES as $shape) {
                $day = DateTimeImmutable::createFromFormat('!' . $shape, $try);
                if ($day !== false && $day->format($shape) === $try) {
                    return $day->format('Y-m-d');
                }
            }

            foreach ($month ? ['F Y', 'M Y'] : [] as $shape) {
                $first = DateTimeImmutable::createFromFormat('!' . $shape, $try);
                if ($first !== false && $first->format($shape) === $try) {
                    return $first->modify('last day of this month')->format('Y-m-d');
                }
            }
        }

        return null;
    }

    /** @return array<int, string> a row's cells that hold something, trimmed, each under its own place */
    private static function filled(array $cells): array
    {
        return array_filter(
            array_map(static fn($cell): string => trim((string) $cell, " \t\""), array_values($cells)),
            static fn(string $cell): bool => $cell !== ''
        );
    }

    private static function basisIn(string $cell): string
    {
        if (preg_match('/\b(accrual|cash)\s+basis\b/i', $cell, $m) === 1) {
            return strtolower($m[1]) === 'cash' ? AfSettings::BASIS_CASH : AfSettings::BASIS_ACCRUAL;
        }

        return '';
    }

    /** The first column the header row leaves unnamed and the card reads nothing else from: the account's. */
    private static function unnamed(array $headers, array $at): int
    {
        $taken = array_flip(array_map('intval', $at));

        foreach (array_values($headers) as $index => $header) {
            if (!isset($taken[$index]) && trim((string) $header) === '') {
                return $index;
            }
        }

        foreach (array_keys(array_values($headers)) as $index) {
            if (!isset($taken[$index])) {
                return $index;
            }
        }

        return 0;
    }
}

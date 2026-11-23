<?php
// src/ImportExport/Move/Cells.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use DateTimeImmutable;

/**
 * A cell of another product's file as the value it stands for
 * (MOVE.md, Readers): a date, an amount, a yes or a no. A cell is
 * read as its text and never evaluated; what cannot be read is null,
 * and the card that asked says so in the row's report.
 *
 * No float is made on the way: an amount comes back as the
 * two-decimal string a money column holds, so a card of Books' hands
 * it straight to Money::fromDecimal().
 */
final class Cells
{
    /** The shapes a date is written in, month first; the spreadsheet reader hands a date cell over as the first. */
    private const MONTH_FIRST = ['Y-m-d', 'm/d/Y', 'n/j/Y', 'm/d/y', 'n/j/y', 'm-d-Y', 'M j, Y', 'F j, Y', 'd-M-Y', 'Y/m/d'];
    private const DAY_FIRST   = ['Y-m-d', 'd/m/Y', 'j/n/Y', 'd/m/y', 'j/n/y', 'd-m-Y', 'j M Y', 'j F Y', 'd-M-Y', 'Y/m/d'];

    /**
     * A date cell as Y-m-d, or null. QuickBooks writes the month
     * first in the United States and the day first elsewhere, so the
     * caller says which the file's country uses; a value only one
     * order can read (13/02/2026) is read in that order either way.
     */
    public static function date(string $raw, bool $dayFirst = false): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $orders = $dayFirst ? [self::DAY_FIRST, self::MONTH_FIRST] : [self::MONTH_FIRST, self::DAY_FIRST];

        foreach ($orders as $shapes) {
            foreach ($shapes as $shape) {
                $date = DateTimeImmutable::createFromFormat('!' . $shape, $raw);

                if ($date !== false && $date->format($shape) === $raw) {
                    return $date->format('Y-m-d');
                }
            }
        }

        return null;
    }

    /**
     * A money cell as a two-decimal string, or null when it holds no
     * number: "$1,250.00", "(80.00)", "80.00-" and "1.250,00" all
     * read, and "12OO", with the letter for the digit, does not. A
     * third decimal rounds half away from zero, as every total in
     * Works does.
     */
    public static function amount(string $raw): ?string
    {
        $text = trim($raw);
        if ($text === '') {
            return null;
        }

        $negative = false;
        if (preg_match('/^\((.*)\)$/', $text, $inside)) {
            $negative = true;
            $text     = $inside[1];
        }

        // What may stand around the figure: white space, a sign before
        // or after it, and a currency mark or code. Anything else (a
        // formula, a word) makes the cell no amount.
        $text = (string) preg_replace('/\s+/u', '', $text);
        if (str_starts_with($text, '-') || str_ends_with($text, '-')) {
            $negative = !$negative;
            $text     = trim($text, '-');
        }
        // Letters that pass for digits are no currency code: "12OO"
        // is twelve hundred somebody mistyped, and read as twelve of
        // a currency called OO it was wrong a hundredfold with
        // nothing said. They stay, and the cell is then no amount.
        $text = (string) preg_replace_callback(
            '/^(?:[A-Za-z]{1,3}|\p{Sc})|(?:[A-Za-z]{1,3}|\p{Sc})$/u',
            static fn(array $mark): string => preg_match('/^[OoIl]+$/', $mark[0]) === 1 ? $mark[0] : '',
            $text
        );
        if (str_starts_with($text, '-')) {
            $negative = !$negative;
            $text     = substr($text, 1);
        }
        if (!preg_match('/^[\d.,]+$/', $text)) {
            return null;
        }

        // The mark that comes last is the decimal mark, unless three
        // digits follow a comma, which is a thousands group.
        $dot   = strrpos($text, '.');
        $comma = strrpos($text, ',');
        if ($comma !== false && ($dot === false || $comma > $dot) && strlen($text) - $comma - 1 !== 3) {
            $text = str_replace(',', '.', str_replace('.', '', $text));
        } else {
            $text = str_replace(',', '', $text);
        }

        if ($text === '' || $text === '.' || !preg_match('/^\d*(\.\d*)?$/', $text)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $fraction           = substr(str_pad($fraction, 3, '0'), 0, 3);
        $minor              = (int) ($whole === '' ? '0' : $whole) * 100
            + (int) substr($fraction, 0, 2)
            + ((int) $fraction[2] >= 5 ? 1 : 0);

        return ($negative && $minor !== 0 ? '-' : '') . sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }

    /** True, false, or null for a cell that says neither. */
    public static function yes(string $raw): ?bool
    {
        $text = strtolower(trim($raw));

        if (in_array($text, ['yes', 'y', 'true', '1', 'x'], true)) {
            return true;
        }
        if (in_array($text, ['no', 'n', 'false', '0'], true)) {
            return false;
        }

        return null;
    }

    /** A header as it is compared: lower case, every run of anything but a letter or a digit one space. */
    public static function header(string $header): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim($header))));
    }
}

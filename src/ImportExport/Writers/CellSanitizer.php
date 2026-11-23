<?php
// src/ImportExport/Writers/CellSanitizer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Writers;

defined('ABSPATH') || exit;

/**
 * Formula-injection escaping for exported cells.
 *
 * A value opening with =, +, -, or @ executes as a formula when
 * the file opens in Excel, Sheets, or Calc. Every writer passes
 * every cell through escape() so an attacker-controlled client
 * name can never become code on the operator's machine. The first
 * character tested is the first after any leading whitespace and
 * control characters, a tab and a carriage return among them
 * (OWASP's list has both): a spreadsheet drops those before it
 * reads the cell, so a tab in front of an equals sign hid nothing
 * from it and, until pass 5 of the security review, everything
 * from this.
 *
 * A cell that is nothing but a number is left as it is, which is
 * the standard's own line (OWASP, CSV injection): the escape is for
 * text, and a figure below zero made text is a figure a spreadsheet
 * will not add. Only an optional minus, digits and an optional
 * decimal fraction count, to the end of the value: "-350.00" is a
 * number, and "-350+cmd", "+5", "-5e3" and "- 5" are still escaped.
 * Decided by the owner on 12 November 2026, with the report
 * downloads, whose statements are full of such figures.
 */
final class CellSanitizer
{
    public static function escape(?string $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        $first = ltrim($value, "\x00..\x20");

        if ($first !== '' && in_array($first[0], ['=', '+', '-', '@'], true) && !self::isPlainNumber($value)) {
            return "'" . $value;
        }

        return $value;
    }

    private static function isPlainNumber(string $value): bool
    {
        return preg_match('/\A-?\d+(?:\.\d+)?\z/', $value) === 1;
    }
}

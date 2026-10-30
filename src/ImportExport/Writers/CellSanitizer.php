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
 * name can never become code on the operator's machine.
 */
final class CellSanitizer
{
    public static function escape(?string $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        if (in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }
}

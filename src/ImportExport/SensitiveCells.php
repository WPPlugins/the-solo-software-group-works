<?php
// src/ImportExport/SensitiveCells.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport;

defined('ABSPATH') || exit;

/**
 * The cells of an imported file that are kept, or sent to a model, by
 * their last four alone: a tax id (an SSN, an EIN, a TIN), and an
 * account, card, IBAN or routing number. Works never holds a full
 * account number (Books' BANKING.md, Stance), and a model reading a
 * file to map its columns needs a column's title and its shape, never
 * a person's tax id.
 *
 * Two readers ask it: Books' statement reader for the cells it keeps
 * and the sample rows its layout reader sends (TableReader::keepable()),
 * and the move's Read this file with AI for the rows it sends
 * (LayoutReader). Until pass 5 of the security review a statement kept
 * an account number whole, and a QuickBooks vendor list's Tax ID column
 * went to the model with the rest of its first ten rows.
 */
final class SensitiveCells
{
    /** A column a file names for an account, a card, an IBAN or a routing number. */
    private const NUMBER_COLUMN = '/\b(acc(oun)?t|acct|card|iban|routing|aba)\b/';

    /** A column that names a tax id: Tax ID, TaxID, SSN, EIN, TIN, Federal ID. */
    private const TAX_COLUMN = '/\b(tax ?id|taxid|ssn|ein|tin|fein|federal ?id|social security)\b/';

    /** A column of money that names its account ("Account Balance"), which keeps its figures. */
    private const MONEY_COLUMN = '/\b(balance|amount|total|limit|available)\b/';

    /** A value written as an SSN (123-45-6789) or an EIN (12-3456789), whatever its column says. */
    private const TAX_SHAPE = '/^\s*(\d{3}-\d{2}-\d{4}|\d{2}-\d{7})\s*$/';

    /**
     * The cell as it may be kept or sent: its last four after a mask
     * where it is one of these numbers, else as written.
     */
    public static function keepable(string $header, string $value): string
    {
        $words = self::words($header);

        if (preg_match(self::TAX_SHAPE, $value)) {
            return self::lastFour($value);
        }

        if (preg_match(self::TAX_COLUMN, $words) && preg_match('/^[\s\-*xX#\d]+$/', $value)) {
            return self::lastFour($value, 4);
        }

        if (!preg_match(self::NUMBER_COLUMN, $words) || preg_match(self::MONEY_COLUMN, $words)) {
            return $value;
        }

        // An IBAN carries its bank's letters inside it; any other number
        // is digits, spaces, dashes and masking marks after at most two
        // letters.
        $shape = preg_match('/\biban\b/', $words) ? '/^[A-Za-z0-9\s\-]+$/' : '/^[A-Za-z]{0,2}[\s\-*xX#\d]+$/';

        return preg_match($shape, $value) ? self::lastFour($value, 8) : $value;
    }

    /**
     * A header's words however the file joined them: "Account Number",
     * "AccountNumber", "account_number" and "Acct #" all read as account
     * and number.
     */
    private static function words(string $header): string
    {
        return strtolower(trim((string) preg_replace('/[^A-Za-z]+/', ' ', (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $header))));
    }

    /** The value's last four digits after a mask, where it holds at least $least digits; else as written. */
    private static function lastFour(string $value, int $least = 4): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) >= $least ? '••••' . substr($digits, -4) : $value;
    }
}

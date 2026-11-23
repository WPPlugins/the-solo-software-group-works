<?php
// src/Tax/Form1099Row.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Utils\Money;

/**
 * One vendor's line of the 1099 list for a year (modules/taxes.md 4
 * and 5): what counts toward the form, what was paid by card and so
 * is the card company's to report, the year's threshold, whether the
 * vendor is at or over it, and what a 1099 still needs from them. The
 * row never holds a tax id, only whether one is on file. archived
 * marks a contractor who was archived and is listed because they were
 * paid in the year.
 */
final class Form1099Row
{
    public const MISSING_TAX_ID  = 'tax_id';
    public const MISSING_ADDRESS = 'address';

    /**
     * @param list<string> $missing
     */
    public function __construct(
        public readonly Vendor $vendor,
        public readonly Money $paid,
        public readonly Money $byCard,
        public readonly Money $threshold,
        public readonly bool $over,
        public readonly array $missing,
        public readonly bool $archived = false,
    ) {
    }

    public function isMissing(string $what): bool
    {
        return in_array($what, $this->missing, true);
    }
}

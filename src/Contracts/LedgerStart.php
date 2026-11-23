<?php
// src/Contracts/LedgerStart.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * The day the books start: Books provides it and the CRM consumes
 * it, the direction TaxRates, Billables and JobCosts run. A document
 * dated before that day reaches the books as an opening balance; one
 * dated on or after it is counted as a sale, or a credit, of its own
 * day. The move's Unpaid invoices card says how many of a file's
 * rows fall on each side before it writes any of them, since only
 * the person knows whether the old books already hold that income
 * (the Books repo's modules/setup.md 5, The CRM's cards).
 *
 * A document the CRM dates before that day asks one thing more:
 * whether the books can take its opening now. The opening is dated
 * the day before the start, and a locked day takes no new entry, so
 * Create Credit refuses a credit from before the start while that day
 * is locked, in the sentence the books give their own bill (the Books
 * repo's modules/setup.md 5, Credits from before the start date).
 *
 * A date and a sentence cross, and nothing behind them. With Books
 * absent nothing provides the contract: Apps::provider() answers
 * null, the card says nothing of a start date and a credit of any
 * past day is let through.
 */
interface LedgerStart
{
    /** The day the books start as 'Y-m-d', or null where none has been chosen yet. */
    public function startDate(): ?string;

    /**
     * Why a document dated $day cannot be added now, or null when it
     * can. Only a day before the start date is asked about: $what
     * names the documents in the sentence ("Credits from before Books
     * started can't be added while Sep 30, 2026 is locked. Move the
     * lock date first.").
     */
    public function openingRefusal(string $day, string $what): ?string;
}

<?php
// src/Ledger/PostsToLedger.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

/**
 * A Books document the posting engine posts (modules/expenses.md 5):
 * an expense, a bill, a bill payment, a vendor credit or a mileage
 * trip. The fingerprint is the fields section 3 lists for the
 * document, money as two-decimal strings and dates as Y-m-d, which
 * DocumentRevision hashes to the revision the postings table keys; a
 * changed fingerprint reverses and reposts, and a field outside it (a
 * memo, a receipt, an allocation) posts nothing. DocumentMapper reads
 * the document's own columns for the debit and credit table, so the
 * interface carries what the poster needs beside them and no more.
 */
interface PostsToLedger
{
    /** 'expense', 'bill', 'bill_payment', 'vendor_credit' or 'mileage_trip': a Posting::SOURCE_* value. */
    public function postingSourceType(): string;

    /** @return array<string, mixed> the fields that change what the ledger would post */
    public function postingFingerprint(): array;

    /** 'EXP-000031, Home Depot, lumber for Johnson deck': the entry's memo. */
    public function postingLabel(): string;

    /** The document's date, Y-m-d; a payment's paid_on. */
    public function postingDate(): string;

    /** EXP-000031, or null while the document has none. */
    public function postingReference(): ?string;

    /** Promoted, not trashed, not voided. */
    public function isPostable(): bool;
}

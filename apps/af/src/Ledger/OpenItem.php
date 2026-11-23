<?php
// src/Ledger/OpenItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * One row of an aging (modules/reports.md 5): a document with what is
 * still owed on it on a day, or the lines of one client or vendor
 * that name no document, which come back under one key so an aging's
 * total is the account's balance whatever was posted by hand. The
 * reference and the two dates are the copy the document's latest
 * posting row keeps, so an aging reads no CRM table. The balance is on
 * the account's own side: above zero is owed to the business on a
 * receivable and by it on a payable, below zero is money held beyond
 * what the document asked.
 */
final class OpenItem
{
    public function __construct(
        public readonly string $docType,
        public readonly int $docId,
        public readonly string $reference,
        public readonly ?string $documentDate,
        public readonly ?string $dueDate,
        public readonly int $partyId,
        public readonly Money $balance,
    ) {
    }

    /** False for the lines that name no document. */
    public function namesDocument(): bool
    {
        return $this->docType !== '' && $this->docId > 0;
    }

    /** Whole days past the due date on a day; 0 while not yet due and where no due date is known. */
    public function daysPastDue(string $asOf): int
    {
        if ($this->dueDate === null || $this->dueDate >= $asOf) {
            return 0;
        }

        return (int) (new \DateTimeImmutable($this->dueDate))->diff(new \DateTimeImmutable($asOf))->days;
    }
}

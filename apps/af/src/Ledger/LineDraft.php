<?php
// src/Ledger/LineDraft.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * One line of an EntryDraft: an account, a debit or a credit as Money,
 * the frozen description and the dimensions (modules/ledger.md 5).
 * Exactly one side is set; JournalService::post() refuses a line with
 * both or neither. The factories read as the posting table does:
 * LineDraft::debit($ar, $total, 'INV-000042', clientRef: 7). A tax
 * line carries the part it belongs to and, as taxBase, the amount the
 * tax was charged on, or returned on for a debit (modules/taxes.md 3).
 * A line on Accounts Receivable or Accounts Payable names the
 * document it belongs to through forDocument(), in the postings
 * table's vocabulary: an invoice's receivable names the invoice, a
 * payment's the invoice it paid, a bill payment's each bill it was
 * put on (modules/reports.md 3). A line with no document is a fact
 * the agings show, never an error.
 */
final class LineDraft
{
    public function __construct(
        public readonly int $accountId,
        public readonly ?Money $debit,
        public readonly ?Money $credit,
        public readonly ?string $description = null,
        public readonly ?int $clientRef = null,
        public readonly ?int $jobRef = null,
        public readonly ?int $itemRef = null,
        public readonly ?int $vendorId = null,
        public readonly ?int $taxComponentId = null,
        public readonly ?Money $taxBase = null,
        public readonly ?string $docType = null,
        public readonly ?int $docId = null,
    ) {
    }

    public static function debit(
        int $accountId,
        Money $amount,
        ?string $description = null,
        ?int $clientRef = null,
        ?int $jobRef = null,
        ?int $itemRef = null,
        ?int $vendorId = null,
        ?int $taxComponentId = null,
        ?Money $taxBase = null
    ): self {
        return new self($accountId, $amount, null, $description, $clientRef, $jobRef, $itemRef, $vendorId, $taxComponentId, $taxBase);
    }

    public static function credit(
        int $accountId,
        Money $amount,
        ?string $description = null,
        ?int $clientRef = null,
        ?int $jobRef = null,
        ?int $itemRef = null,
        ?int $vendorId = null,
        ?int $taxComponentId = null,
        ?Money $taxBase = null
    ): self {
        return new self($accountId, null, $amount, $description, $clientRef, $jobRef, $itemRef, $vendorId, $taxComponentId, $taxBase);
    }

    public function isDebit(): bool
    {
        return $this->debit !== null;
    }

    /** The side that is set; a line with neither answers null and is refused at post(). */
    public function amount(): ?Money
    {
        return $this->debit ?? $this->credit;
    }

    /** The same line with its sides swapped, which is how a reversal is built: it keeps its document, so a reversal cancels its entry per document as it does per account. */
    public function swapped(): self
    {
        return new self(
            $this->accountId,
            $this->credit,
            $this->debit,
            $this->description,
            $this->clientRef,
            $this->jobRef,
            $this->itemRef,
            $this->vendorId,
            $this->taxComponentId,
            $this->taxBase,
            $this->docType,
            $this->docId
        );
    }

    /**
     * The same line naming the document it belongs to: a
     * Posting::SOURCE_* type and the record's id. An id of nothing
     * leaves the line as it is, so a caller that could not resolve a
     * reference hands over what it has.
     */
    public function forDocument(string $docType, ?int $docId): self
    {
        if ($docType === '' || $docId === null || $docId <= 0) {
            return $this;
        }

        return new self(
            $this->accountId,
            $this->debit,
            $this->credit,
            $this->description,
            $this->clientRef,
            $this->jobRef,
            $this->itemRef,
            $this->vendorId,
            $this->taxComponentId,
            $this->taxBase,
            $docType,
            $docId
        );
    }

    public function namesDocument(): bool
    {
        return $this->docType !== null && $this->docId !== null;
    }
}

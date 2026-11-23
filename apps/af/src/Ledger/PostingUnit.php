<?php
// src/Ledger/PostingUnit.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

/**
 * One thing the poster does for one source document: the key of the
 * postings row it claims (source type, source id, revision), the draft
 * it posts or null for a void, which only reverses, and the copies the
 * row keeps for aging and display. A listener and the walk both arrive
 * here, built from the same snapshot, so the same state claims the same
 * row (POSTING.md 4). appendOnly marks a source with no identity of its
 * own, the payout, whose rows never reverse an earlier one. reverseOn
 * dates the reversal of the live entry, null for the engine's rule (the
 * entry's own date, moved past the lock date): a merge reverses an
 * opening receivable on the void's date (POSTING.md 3, InvoiceVoided),
 * and a credit from before the Books start date leaves the opening
 * balance sheet as it stood by reversing on the day it changed. first
 * is a unit this one follows, posted before it: such a credit's
 * opening where the ledger meets the credit only after it was used
 * (modules/setup.md 5, Credits from before the start date).
 */
final class PostingUnit
{
    public function __construct(
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly string $revision,
        public readonly ?EntryDraft $draft,
        public readonly string $label,
        public readonly ?string $documentDate = null,
        public readonly ?string $dueDate = null,
        public readonly ?string $reference = null,
        public readonly bool $appendOnly = false,
        public readonly ?string $reverseOn = null,
        public readonly ?PostingUnit $first = null,
    ) {
    }

    public function isVoid(): bool
    {
        return $this->draft === null;
    }

    /** The same unit under another key, for a state posted again (LedgerPoster::keyed()). */
    public function withRevision(string $revision): self
    {
        return new self(
            $this->sourceType,
            $this->sourceId,
            $revision,
            $this->draft,
            $this->label,
            $this->documentDate,
            $this->dueDate,
            $this->reference,
            $this->appendOnly,
            $this->reverseOn,
            $this->first,
        );
    }
}

<?php
// src/Ledger/EntryDraft.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Utils\Money;

/**
 * What JournalService::post() takes: the kind, the intended date, the
 * currency, a memo, the actor and the lines (modules/ledger.md 5). A
 * draft is never stored; it exists for the one call that writes it.
 * movable says the lock date rule may move the entry to the first
 * open day and keep the intended date in original_date, which is true
 * for the engine's postings and reversals and false for a manual
 * entry, which is refused instead.
 */
final class EntryDraft
{
    /** @var list<LineDraft> */
    public array $lines = [];

    public function __construct(
        public string $kind,
        public string $entryDate,
        public string $currency,
        public ?string $memo = null,
        public ?int $createdBy = null,
        public bool $movable = false,
        public ?int $reversesId = null,
        public ?string $exchangeRate = null,
    ) {
    }

    public function add(LineDraft $line): self
    {
        $this->lines[] = $line;

        return $this;
    }

    public function debits(): Money
    {
        $sum = Money::ofMinor(0, $this->currency);
        foreach ($this->lines as $line) {
            if ($line->debit !== null) {
                $sum = $sum->plus($line->debit);
            }
        }

        return $sum;
    }

    public function credits(): Money
    {
        $sum = Money::ofMinor(0, $this->currency);
        foreach ($this->lines as $line) {
            if ($line->credit !== null) {
                $sum = $sum->plus($line->credit);
            }
        }

        return $sum;
    }
}

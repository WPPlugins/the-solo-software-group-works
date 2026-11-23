<?php
// src/Model/Traits/PostableDocument.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;

/**
 * What the five documents that post share (modules/expenses.md 3 and
 * 5): the reference the postings table names them by, assigned once
 * from the repository's sequence; the date that dates the entry; the
 * state that may post, promoted and neither trashed nor voided; the
 * lock rule, by which a posted document dated on or before the lock
 * date is not edited, trashed or restored and the refusal names the
 * lock date and the two corrections; the reconciled rule, by which
 * a document whose entry a reconciled statement line names takes no
 * change the ledger would have to reverse that entry for; and the
 * date rules a manual entry follows (modules/ledger.md, Manual
 * dates), which the model holds through validate{DateField}(). The
 * using model names its date column and supplies the rest of
 * PostsToLedger.
 */
trait PostableDocument
{
    /** The column that dates the document and its entry: expense_date, bill_date, paid_on, credit_date, trip_date. */
    abstract protected static function documentDateField(): string;

    // -- PostsToLedger, the shared part

    public function postingDate(): string
    {
        return (string) ($this->{static::documentDateField()} ?? '');
    }

    /**
     * The date the document's entry carries, which the lock rule asks
     * about: the document's own, but for one whose entry is dated
     * elsewhere, which is a bill from before the Books start date.
     */
    public function entryDate(): string
    {
        return $this->postingDate();
    }

    public function postingReference(): ?string
    {
        $reference = trim((string) ($this->reference ?? ''));

        return $reference === '' ? null : $reference;
    }

    /** Promoted, not trashed, not voided. */
    public function isPostable(): bool
    {
        return !$this->isDraft() && !$this->isDeleted() && empty($this->attributes['voided_at']);
    }

    /** The reference, or the record's noun while it has none. */
    public function referenceLabel(): string
    {
        return $this->postingReference() ?? $this->modelLabel();
    }

    // -- The reference

    /**
     * A reference once, prefix plus six digits from the repository's
     * sequence over `reference`: a document's at promotion, a payment's
     * and a credit's at creation, so a purged draft burns no number.
     */
    protected function assignReference(string $prefix): void
    {
        if (!empty($this->reference)) {
            return;
        }

        $repo = static::repo();
        $next = $repo ? $repo->nextReferenceNumber($prefix) : 1;

        $this->reference = sprintf('%s-%06d', $prefix, $next);
    }

    // -- The lock rule

    /**
     * The lock sentence while the document is posted and dated on or
     * before the lock date, else null. Every edit, the trash and the
     * restore ask it first; nothing a person touches is moved to the
     * first open day (modules/expenses.md, Lock date).
     */
    public function lockRefusal(): ?string
    {
        if ($this->isDraft()) {
            return null;
        }

        $lock = (new PeriodService())->lockDate();
        $date = $this->entryDate();

        if ($lock === null || $date === '' || $date > $lock) {
            return null;
        }

        return $this->referenceLabel() . ' is dated on or before the lock date, ' . FormatUtils::date($lock)
            . '. Reverse it with a journal entry, or move the lock date.';
    }

    // -- The reconciled rule

    /**
     * The reconciled sentence while a reconciled statement line names
     * the entry that stands for the document, else null
     * (modules/banking.md 5): that entry is frozen until a Works
     * Manager reopens the reconciliation, and JournalService::reverse()
     * refuses it. The engine reverses the standing entry for every
     * new state of a document, so whatever would move the state asks
     * here first: an edit of a field the fingerprint reads, a line
     * added, changed or removed, the trash, a void, a payment put on
     * a bill. Until pass 5 of the security review nothing asked. The
     * row changed, the reversal was refused inside the engine, the
     * answer said done, and the hourly walk stopped at the document
     * on every run: a voided payment left its bill reading owed
     * while the journal and the bank said paid.
     */
    public function reconciledRefusal(): ?string
    {
        $reconciliationId = $this->reconciliationId();

        return $reconciliationId === null
            ? null
            : (new BankLineRepository())->reconciledSentence($reconciliationId, $this->referenceLabel());
    }

    /** The statement date the document is reconciled through, as a person reads it, for its page's note; null while it is not. */
    public function reconciledThrough(): ?string
    {
        $reconciliationId = $this->reconciliationId();

        return $reconciliationId === null ? null : (new BankLineRepository())->reconciledThrough($reconciliationId);
    }

    /**
     * The reconciliation that holds the document's standing entry: its
     * id, 0 where a reconciled line names the entry and the row cannot
     * say which, null while none does. A draft, a new row and a
     * document with nothing standing have no entry to ask about.
     */
    private function reconciliationId(): ?int
    {
        if ($this->isDraft() || (int) ($this->id ?? 0) <= 0) {
            return null;
        }

        $entryId = (new LedgerPoster())->standingEntryId($this->postingSourceType(), (int) $this->id);
        if ($entryId === null) {
            return null;
        }

        $bankLines = new BankLineRepository();

        return $bankLines->isReconciledEntry($entryId) ? (int) ($bankLines->reconciliationIdForEntry($entryId) ?? 0) : null;
    }

    // -- The date rules

    /**
     * PeriodService::documentDateRefusal() as a field error: a calendar
     * date on or after the Books start date, after the lock date and no
     * later than the end of the next fiscal year, in the manual entry's
     * sentences. A date after today is the editor's to confirm before
     * the save (books-dates.js), not the model's. A bill alone passes
     * $mayPrecedeStart.
     */
    protected function validateDocumentDate(string $field, mixed $value, bool $mayPrecedeStart = false): true|ValidationError
    {
        $refusal = (new PeriodService())->documentDateRefusal(trim((string) ($value ?? '')), $mayPrecedeStart);

        return $refusal === null ? true : ValidationError::validation($field, $refusal);
    }
}

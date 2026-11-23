<?php
// src/Model/JournalLine.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;

/**
 * One account, one side and the dimensions of a journal entry
 * (LEDGER.md 3.1). A line is written with its entry in one
 * transaction and never updated. It carries no currency of its own:
 * the entry's currency is handed to the Money accessors, so no
 * float ever carries a ledger amount. client_ref, job_ref and
 * item_ref hold CRM ids the Party and BillingSource contracts
 * resolve at render time. doc_type and doc_id name the document a
 * receivable or payable line belongs to (modules/reports.md 3).
 */
class JournalLine extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'debit'            => 'money',
            'credit'           => 'money',
            'description'      => 'plaintext',
            'vendor_id'        => 'fk',
            'tax_component_id' => 'fk',
            'tax_base'         => 'money',
            'doc_type'         => 'plaintext',
        ];
    }

    /** The table has no timestamps; setAutoFields() stamps two that are not written. */
    public static function persistExclude(): array
    {
        return ['created_at', 'updated_at'];
    }

    // -- Money accessors

    public function debit(string $currency): Money
    {
        return self::money($this->debit, $currency);
    }

    public function credit(string $currency): Money
    {
        return self::money($this->credit, $currency);
    }

    public function isDebit(): bool
    {
        return !self::money($this->debit, 'USD')->isZero();
    }

    /** The amount a tax line's tax was charged on, or returned on for a debit; null on every line that is not tax (modules/taxes.md 3). */
    public function taxBase(string $currency): ?Money
    {
        $value = trim((string) ($this->tax_base ?? ''));

        return $value === '' ? null : Money::fromDecimal($value, $currency);
    }

    /** The Posting::SOURCE_* type of the document the line belongs to; null when it names none. */
    public function docType(): ?string
    {
        $type = trim((string) ($this->doc_type ?? ''));

        return $type === '' || $this->docId() === null ? null : $type;
    }

    public function docId(): ?int
    {
        $id = (int) ($this->doc_id ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * The stored side as Money. A row arrives as a decimal string
     * and a draft line as the string Money wrote, so the string is
     * the only form parsed.
     */
    private static function money(mixed $value, string $currency): Money
    {
        $value = trim((string) ($value ?? ''));

        return Money::fromDecimal($value === '' ? '0' : $value, $currency);
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return JournalLine[]
     */
    public static function findByEntry(int $entryId): array
    {
        return static::repo()?->findByEntry($entryId) ?? [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return JournalLineRepository::class;
    }

    /**
     * A posted line is never edited or deleted; a correction is a reversal of its entry.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A journal line is never deleted. Reverse its entry instead.';
    }
}

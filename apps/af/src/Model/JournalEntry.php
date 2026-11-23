<?php
// src/Model/JournalEntry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\JournalEntryRepository;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A dated, balanced set of lines (LEDGER.md 3). Written once by
 * JournalService::post() and never changed: the repository refuses
 * update() and the deletes, and a correction is a reversal that
 * points back through reverses_id. The lines are read as Money in
 * the entry's currency; AbstractModel keeps the raw decimal strings
 * in the attributes and the accessors convert once.
 *
 * The Journal tab's columns read the display methods below. A page
 * seeds every row's total and source in one query each (seedTotals(),
 * seedSources()); a row drawn without a seed, as ListHandler draws a
 * later page, reads its own.
 */
class JournalEntry extends AbstractModel implements RowScoped
{
    use HasDateFilter;

    public const KIND_POSTING  = 'posting';
    public const KIND_REVERSAL = 'reversal';
    public const KIND_MANUAL   = 'manual';
    public const KIND_OPENING  = 'opening';
    public const KIND_CLOSING  = 'closing';

    public const KINDS = [
        self::KIND_POSTING,
        self::KIND_REVERSAL,
        self::KIND_MANUAL,
        self::KIND_OPENING,
        self::KIND_CLOSING,
    ];

    /** The entry types as the screens word them (NAVIGATION.md 5); the column reads Type. */
    public const KIND_LABELS = [
        self::KIND_POSTING  => 'Automatic',
        self::KIND_REVERSAL => 'Reversal',
        self::KIND_MANUAL   => 'Manual entry',
        self::KIND_OPENING  => 'Opening balance',
        self::KIND_CLOSING  => 'Year-end close',
    ];

    /** JE-000001: the CRM's reference pattern with the ledger's prefix. */
    public const REFERENCE_PREFIX = 'JE';
    public const REFERENCE_PAD    = 6;

    /** @var JournalLine[]|null */
    private ?array $lines = null;

    /** @var array<int, string> entry id => debit total as a decimal string, seeded per page */
    private static array $seededTotals = [];

    /** @var array<int, array{source_type: string, source_id: int, reference: string}|null> entry id => its posting row, seeded per page */
    private static array $seededSources = [];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'memo'        => 'plaintext',
            'currency'    => 'currency_code',
            'entry_date'  => 'date',
            'reverses_id' => 'fk',
            'created_by'  => 'fk',
        ];
    }

    /** The table has no updated_at; setAutoFields() stamps one that is not written. */
    public static function persistExclude(): array
    {
        return ['updated_at'];
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Lines

    /**
     * @return JournalLine[] in sort order
     */
    public function lines(): array
    {
        if ($this->lines === null) {
            $this->lines = $this->id ? JournalLine::findByEntry((int) $this->id) : [];
        }

        return $this->lines;
    }

    /** The sum of the debits, which the credits equal by construction. */
    public function total(): Money
    {
        $seeded = self::$seededTotals[(int) $this->id] ?? null;
        if ($seeded !== null) {
            return Money::fromDecimal($seeded === '' ? '0' : $seeded, (string) $this->currency);
        }

        $total = Money::ofMinor(0, (string) $this->currency);
        foreach ($this->lines() as $line) {
            $total = $total->plus($line->debit((string) $this->currency));
        }

        return $total;
    }

    // -- Row rules

    /**
     * A posted entry is never trashed or restored, so the manage
     * ability answers false for everyone and the header's trash and
     * the list's deletes stand down; a correction is a reversal.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return $ability !== 'manage';
    }

    // -- State

    public function isReversal(): bool
    {
        return $this->kind === self::KIND_REVERSAL;
    }

    /** True while a later entry cancels this one. */
    public function isReversed(): bool
    {
        return $this->id && static::repo()?->reversalOf((int) $this->id) !== null;
    }

    /** The entry's own page, which the short link /tssg/journal-entry/{id}/ opens (AfApp::goRecords()). */
    public function adminViewUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-journal-view&id=' . (int) $this->id) : '';
    }

    // -- Display

    public function kindLabel(): string
    {
        return self::KIND_LABELS[(string) $this->kind] ?? ucfirst((string) $this->kind);
    }

    /** The entry date, with the original date beside it when the lock date moved the entry (POSTING.md 5). */
    public function dateDisplay(): string
    {
        $text = FormatUtils::date((string) $this->entry_date);

        if (!empty($this->original_date)) {
            $text .= ' (originally ' . FormatUtils::date((string) $this->original_date) . ')';
        }

        return $text;
    }

    public function formattedTotal(): string
    {
        return FormatUtils::currency($this->total()->toDecimal(), (string) $this->currency);
    }

    /**
     * The document behind the entry as the posting row names it: the
     * reference the row keeps, else the source type and id; '' for a
     * manual, opening or closing entry no posting produced.
     */
    public function sourceReference(): string
    {
        $source = $this->source();
        if ($source === null) {
            return '';
        }

        return $source['reference'] !== ''
            ? $source['reference']
            : Posting::sourceLabelFor($source['source_type']) . ' ' . $source['source_id'];
    }

    /**
     * @return array{source_type: string, source_id: int, reference: string}|null
     */
    public function source(): ?array
    {
        $id = (int) $this->id;

        if (!array_key_exists($id, self::$seededSources)) {
            $row = $id > 0 ? (new PostingRepository())->findByJournalId($id) : null;

            self::$seededSources[$id] = $row instanceof Posting ? [
                'source_type' => (string) $row->source_type,
                'source_id'   => (int) $row->source_id,
                'reference'   => (string) ($row->reference ?? ''),
            ] : null;
        }

        return self::$seededSources[$id];
    }

    // -- Page seeds

    /** @param array<int, string> $totals entry id => debit total as a decimal string */
    public static function seedTotals(array $totals): void
    {
        foreach ($totals as $id => $total) {
            self::$seededTotals[(int) $id] = (string) $total;
        }
    }

    /**
     * Seed the page's posting rows; an id with no row is seeded null
     * so the row draws no source without asking again.
     *
     * @param array<int, array{source_type: string, source_id: int, reference: string}> $sources
     * @param list<int> $ids every id on the page
     */
    public static function seedSources(array $sources, array $ids = []): void
    {
        foreach ($ids as $id) {
            self::$seededSources[(int) $id] = null;
        }
        foreach ($sources as $id => $source) {
            self::$seededSources[(int) $id] = $source;
        }
    }

    // -- Model wrappers (cached repo access)

    public static function findByReference(string $reference): ?JournalEntry
    {
        return static::repo()?->findByReference($reference);
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'kind'             => self::KIND_LABELS,
            'entry_date_range' => self::getDateRangeOptions(),
            'source_type'      => Posting::SOURCE_LABELS + [JournalEntryRepository::SOURCE_MANUAL => 'Manual entry'],
            'account_id'       => self::accountOptions(),
            default            => [],
        };
    }

    /** @return array<int, string> live account id => name, for the Journal tab's account filter */
    private static function accountOptions(): array
    {
        $options = [];
        foreach ((new AccountRepository())->findLive() as $account) {
            $options[(int) $account->id] = (string) $account->name;
        }

        return $options;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->reference)) {
            $repo = static::repo();
            $next = $repo ? $repo->nextReferenceNumber(self::REFERENCE_PREFIX) : 1;

            $this->reference = sprintf('%s-%0' . self::REFERENCE_PAD . 'd', self::REFERENCE_PREFIX, $next);
        }
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return JournalEntryRepository::class;
    }
}

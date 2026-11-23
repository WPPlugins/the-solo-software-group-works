<?php
// src/Model/VendorCredit.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Traits\PostableDocument;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;

/**
 * A refund, return or goodwill credit a vendor grants, applied to one
 * bill (modules/expenses.md 3 and 5), the CRM credit note's mould with
 * a single applied_bill_id. Issued from a bill's actions by
 * BillService::credit() with its VC- reference at creation; never a
 * draft and never trashed, voided_at is its end. amount, credit_date,
 * account_id and vendor_id are frozen once posted, which the
 * repository holds; status, applied_bill_id, applied_at, voided_at and
 * reason move. The engine posts Accounts Payable under the vendor
 * against the category the credit reduces (DocumentMapper).
 *
 * One the move from another product holds with its vendor
 * (BillService::holdCredit(), modules/setup.md 5) is made available
 * with no bill, and may be dated before the Books start date: it is
 * then an opening credit (isOpening()), which posts against Opening
 * Balance Equity on the day before the start date.
 */
class VendorCredit extends AbstractModel implements PostsToLedger
{
    use PostableDocument;
    use ReadsMoney;

    public const REFERENCE_PREFIX = 'VC';

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_APPLIED   = 'applied';
    public const STATUS_VOIDED    = 'voided';

    public const STATUS_LABELS = [
        self::STATUS_AVAILABLE => 'Available',
        self::STATUS_APPLIED   => 'Applied',
        self::STATUS_VOIDED    => 'Voided',
    ];

    protected static function documentDateField(): string
    {
        return 'credit_date';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'vendor_id'       => 'fk',
            'credit_date'     => 'date',
            'amount'          => 'money',
            'reason'          => 'plaintext',
            'status'          => 'plaintext',
            'applied_bill_id' => 'fk',
            'created_by'      => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'status' => [
                'in'         => fn() => array_keys(self::STATUS_LABELS),
                'in_message' => 'A credit is available, applied or voided.',
            ],
        ];
    }

    /** Nothing autosaves on a credit: the modal issues it whole and a void ends it. */
    protected function editableFields(): array
    {
        return [];
    }

    /** The category the credit reduces is a plain column, never null. */
    protected function sanitizeAccountId(mixed $value): int
    {
        return max(0, (int) ($value ?? 0));
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Amounts and state

    public function currency(): string
    {
        return AfSettings::currency();
    }

    public function amount(): Money
    {
        return self::moneyOf($this->amount, $this->currency());
    }

    public static function statuses(): array
    {
        return self::STATUS_LABELS;
    }

    public function isVoided(): bool
    {
        return !empty($this->voided_at) || $this->status === self::STATUS_VOIDED;
    }

    public function isApplied(): bool
    {
        return $this->status === self::STATUS_APPLIED;
    }

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE && !$this->isVoided();
    }

    public function vendorName(): string
    {
        $vendor = $this->vendor_id ? Vendor::find((int) $this->vendor_id) : null;

        return $vendor instanceof Vendor ? $vendor->displayTitle() : '';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** A credit is voided, never trashed (modules/expenses.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return $this->referenceLabel() . ' is a vendor credit: void it instead of trashing it.';
    }

    // -- From before the Books start date

    /**
     * True for a credit dated before the Books start date
     * (modules/setup.md 5, A vendor credit held with its vendor): what
     * a vendor owed the business when the books began. Its return was
     * last year's, so it posts one opening entry, Accounts Payable
     * against Opening Balance Equity, dated the day before the start
     * date, and books nothing against its category. The category is
     * what a cash report reads the credit on, the day it settles a
     * bill. The start date does not move once Books is live and a
     * credit's date is frozen, so a credit never changes sides.
     */
    public function isOpening(): bool
    {
        $start = (new PeriodService())->booksStartDate();
        $date  = $this->postingDate();

        return $start !== null && $date !== '' && $date < $start;
    }

    /** An opening credit's entry is dated the day before the start date, so the lock is asked about that day. */
    public function entryDate(): string
    {
        return $this->isOpening()
            ? (string) (new PeriodService())->dayBeforeStart()
            : $this->postingDate();
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_VENDOR_CREDIT;
    }

    /**
     * The bill the credit is applied to joins the fingerprint, since
     * the payable line names it (modules/reports.md 3): a credit
     * applied after it was issued posts again. One still available
     * keeps the fingerprint it had before the lines were named.
     */
    public function postingFingerprint(): array
    {
        $fields = [
            'vendor_id'   => (int) $this->vendor_id,
            'credit_date' => $this->postingDate(),
            'amount'      => $this->amount()->toDecimal(),
            'account_id'  => (int) $this->account_id,
            'currency'    => $this->currency(),
        ];

        if ($this->isApplied() && (int) ($this->applied_bill_id ?? 0) > 0) {
            $fields['applied_bill_id'] = (int) $this->applied_bill_id;
        }

        return $fields;
    }

    /** 'VC-000002, Home Depot, returned lumber'. */
    public function postingLabel(): string
    {
        $reason = trim(strtok((string) ($this->reason ?? ''), "\n") ?: '');

        return implode(', ', array_filter([$this->referenceLabel(), $this->vendorName(), $reason], static fn(string $part): bool => $part !== ''));
    }

    // -- Auto fields

    /** The reference at creation: a credit is never a draft. */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id) {
            $this->assignReference(self::REFERENCE_PREFIX);
        }
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return VendorCreditRepository::class;
    }
}

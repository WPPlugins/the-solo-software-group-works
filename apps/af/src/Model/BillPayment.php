<?php
// src/Model/BillPayment.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Traits\PostableDocument;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;

/**
 * Money out to a vendor (modules/expenses.md 3 and 5): one payment
 * from one paying account, allocated oldest first across the vendor's
 * open bills and moved by the person, the remainder unapplied until a
 * bill's Apply takes it. Recorded whole by BillService::recordPayment()
 * with its BP- reference at creation; never a draft and never trashed,
 * voided_at is its end. amount, paid_on, paying_account_id, vendor_id
 * and method never change once posted, which the repository holds, so
 * the fingerprint moves only when a void reverses the entry. The
 * engine posts Accounts Payable under the vendor against the paying
 * account (DocumentMapper).
 */
class BillPayment extends AbstractModel implements PostsToLedger
{
    use PostableDocument;
    use ReadsMoney;

    public const REFERENCE_PREFIX = 'BP';

    public const METHOD_CHECK = 'check';
    public const METHOD_ACH   = 'ach';
    public const METHOD_CARD  = 'card';
    public const METHOD_CASH  = 'cash';
    public const METHOD_OTHER = 'other';

    public const METHOD_LABELS = [
        self::METHOD_CHECK => 'Check',
        self::METHOD_ACH   => 'ACH',
        self::METHOD_CARD  => 'Card',
        self::METHOD_CASH  => 'Cash',
        self::METHOD_OTHER => 'Other',
    ];

    protected static function documentDateField(): string
    {
        return 'paid_on';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'vendor_id'         => 'fk',
            'paid_on'           => 'date',
            'amount'            => 'money',
            'method'            => 'plaintext',
            'reference_note'    => 'text',
            'paying_account_id' => 'fk',
            'memo'              => 'plaintext',
            'recorded_by'       => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'reference_note' => ['max_length' => 100],
            'method'         => [
                'in'         => fn() => array_keys(self::METHOD_LABELS),
                'in_message' => 'A payment is by check, ACH, card, cash or other.',
            ],
        ];
    }

    /** Nothing autosaves on a payment: the modal records it whole and a void ends it. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Amounts

    public function currency(): string
    {
        return AfSettings::currency();
    }

    public function amount(): Money
    {
        return self::moneyOf($this->amount, $this->currency());
    }

    /** What the allocations have taken. */
    public function allocated(): Money
    {
        $sum = $this->id ? (new BillPaymentAllocationRepository())->sumForPayment((int) $this->id) : '0';

        return self::moneyOf($sum, $this->currency());
    }

    /** The remainder no bill has taken, kept for a later bill. */
    public function unapplied(): Money
    {
        return $this->amount()->minus($this->allocated());
    }

    /**
     * @return BillPaymentAllocation[]
     */
    public function allocations(): array
    {
        return $this->id ? BillPaymentAllocation::findByPayment((int) $this->id) : [];
    }

    // -- State

    public function isVoided(): bool
    {
        return !empty($this->voided_at);
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[(string) ($this->method ?? '')] ?? '';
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

    /** A payment is voided, never trashed (modules/expenses.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return $this->referenceLabel() . ' is a payment: void it instead of trashing it.';
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_BILL_PAYMENT;
    }

    /**
     * The allocations join the fingerprint, in the order they were
     * written, since each payable line names the bill or expense it
     * was put on (modules/reports.md 3): a payment applied to a bill
     * after it was recorded posts again, whole. A payment put on
     * nothing keeps the fingerprint it had before the lines were
     * named.
     */
    public function postingFingerprint(): array
    {
        $fields = [
            'vendor_id'         => (int) $this->vendor_id,
            'paid_on'           => $this->postingDate(),
            'amount'            => $this->amount()->toDecimal(),
            'paying_account_id' => (int) $this->paying_account_id,
            'currency'          => $this->currency(),
        ];

        $allocations = [];
        foreach ($this->allocations() as $allocation) {
            $expenseId     = (int) ($allocation->expense_id ?? 0);
            $allocations[] = [
                $expenseId > 0 ? Posting::SOURCE_EXPENSE : Posting::SOURCE_BILL,
                $expenseId > 0 ? $expenseId : (int) ($allocation->bill_id ?? 0),
                $allocation->amount()->toDecimal(),
            ];
        }
        if ($allocations !== []) {
            $fields['allocations'] = $allocations;
        }

        return $fields;
    }

    /** 'BP-000003, Home Depot, check 1042'. */
    public function postingLabel(): string
    {
        $how = trim(strtolower($this->methodLabel()) . ' ' . trim((string) ($this->reference_note ?? '')));

        return implode(', ', array_filter([$this->referenceLabel(), $this->vendorName(), $how], static fn(string $part): bool => $part !== ''));
    }

    // -- Auto fields

    /** The reference at creation: a payment is never a draft. */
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
        return BillPaymentRepository::class;
    }
}

<?php
// src/Events/Billing/CreditNoteApplied.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A credit note was applied to an invoice, or taken back off one:
 * the amount is signed, negative for an unapply.
 */
final class CreditNoteApplied extends AbstractDomainEvent
{
    public const NAME = 'credit_note_applied';

    public function __construct(
        public readonly CreditSnapshot $credit,
        public readonly string $invoiceReference,
        public readonly string $amount,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'credit_note';
    }

    public function sourceId(): int
    {
        return $this->credit->id;
    }

    protected function fingerprint(): array
    {
        return ['credit_note_id' => $this->credit->id, 'invoice_reference' => $this->invoiceReference, 'amount' => $this->amount];
    }

    protected function payload(): array
    {
        return ['invoice_reference' => $this->invoiceReference, 'amount' => $this->amount] + $this->credit->toArray();
    }
}

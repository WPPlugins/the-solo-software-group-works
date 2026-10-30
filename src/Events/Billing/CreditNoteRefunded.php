<?php
// src/Events/Billing/CreditNoteRefunded.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * A credit note was paid out. The payment row it wrote dispatches no
 * PaymentRefunded of its own, so the cash leaves the ledger once.
 */
final class CreditNoteRefunded extends AbstractDomainEvent
{
    public const NAME = 'credit_note_refunded';

    public function __construct(
        public readonly CreditSnapshot $credit,
        public readonly int $paymentId,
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
        return ['credit_note_id' => $this->credit->id, 'payment_id' => $this->paymentId, 'amount' => $this->amount];
    }

    protected function payload(): array
    {
        return ['payment_id' => $this->paymentId, 'amount' => $this->amount] + $this->credit->toArray();
    }
}
